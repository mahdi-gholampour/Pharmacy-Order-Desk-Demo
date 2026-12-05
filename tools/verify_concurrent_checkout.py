import concurrent.futures, http.cookiejar, os, re, signal, socket, sqlite3, subprocess, tempfile, threading, time
from pathlib import Path
from urllib.request import build_opener, HTTPCookieProcessor
from urllib.parse import urlencode

with tempfile.TemporaryDirectory() as work:
    db_path = str(Path(work) / 'shared.sqlite')
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        port = sock.getsockname()[1]
    url = f'http://127.0.0.1:{port}/'
    server = subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','demo-db'],start_new_session=True,env={**os.environ,'PHP_CLI_SERVER_WORKERS':'2','RETAIL_DEMO_DB':db_path},stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    def request(opener, data=None):
        with opener.open(url, data=urlencode(data).encode() if data else None, timeout=7) as response:
            assert response.status == 200
            return response.read().decode()
    def prepare(session, qty):
        page = request(session)
        csrf = re.search('name="csrf" value="([a-f0-9]+)"', page)[1]
        basket = request(session, {'csrf':csrf,'action':'add','id':1,'quantity':qty})
        assert 'Basket updated.' in basket
        key = re.search('name="checkout_key" value="([a-f0-9]+)"', basket)[1]
        return {'csrf':csrf,'action':'checkout','checkout_key':key}
    try:
        for _ in range(50):
            try:
                request(build_opener())
                break
            except OSError:
                time.sleep(0.1)
        else:
            raise RuntimeError('PHP did not start')
        jars = [http.cookiejar.CookieJar(), http.cookiejar.CookieJar()]
        sessions = [build_opener(HTTPCookieProcessor(jar)) for jar in jars]
        quantities = [10,3]
        fields = [prepare(s,q) for s,q in zip(sessions,quantities)]
        assert len({c.value for jar in jars for c in jar if c.name=='PHPSESSID'}) == 2
        gate = threading.Barrier(2)
        def checkout(pair):
            session, form = pair
            gate.wait(timeout=5)
            return request(session, form)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            pages = list(pool.map(checkout,zip(sessions,fields)))
        wins = [i for i,page in enumerate(pages) if 'Order #1 confirmed' in page]
        assert len(wins)==1, 'Expected exactly one successful order'
        winner = wins[0]
        loser = 1-winner
        assert 'Stock changed.' in pages[loser] and 'class="order"' not in pages[loser]
        assert 'class="order"' in pages[winner]
        assert 'Basket changed.' in request(sessions[winner],fields[winner])
        with sqlite3.connect(db_path) as db:
            assert db.execute('select stock from products where id=1').fetchone()==(12-quantities[winner],)
            assert db.execute('select count(*) from orders').fetchone()==(1,)
            assert db.execute('select quantity from order_lines').fetchall()==[(quantities[winner],)]
            assert db.execute('pragma integrity_check').fetchone()==('ok',)
        print('PASS: concurrent HTTP checkout from distinct sessions, one order, stock and order line consistent, replay does not duplicate, order histories isolated')
    finally:
        if server.poll() is None:
            os.killpg(server.pid,signal.SIGTERM)
            server.wait(timeout=5)
