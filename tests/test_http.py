"""Standard-library localhost HTTP checks for the session-backed PHP demo."""
import http.cookiejar
import pathlib
import re
import socket
import subprocess
import time
import urllib.parse
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parents[1]
with socket.socket() as sock:
    sock.bind(("127.0.0.1", 0))
    port = sock.getsockname()[1]
url = f"http://127.0.0.1:{port}/"
server = subprocess.Popen(
    ["php", "-S", f"127.0.0.1:{port}", "-t", "demo"],
    cwd=ROOT, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
)


def client():
    return urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
    )


a, b = client(), client()
count = 0


def check(ok, label):
    global count
    if not ok:
        raise AssertionError(label)
    count += 1
    print("PASS", label)


def get(c, path=""):
    with c.open(url + path, timeout=3) as response:
        return response.read().decode(), response.headers


def post(c, **fields):
    data = urllib.parse.urlencode(fields).encode()
    request = urllib.request.Request(url, data=data, method="POST")
    with c.open(request, timeout=3) as response:
        return response.read().decode()


try:
    for _ in range(50):
        try:
            html, headers = get(a)
            break
        except OSError:
            time.sleep(0.05)
    else:
        raise RuntimeError("Server did not start")
    check("Product catalog" in html and "Your cart is empty." in html,
          "GET catalog and empty cart")
    check(headers.get("X-Content-Type-Options") == "nosniff"
          and "httponly" in headers.get("Set-Cookie", "").lower()
          and "frame-ancestors" in headers.get("Content-Security-Policy", ""),
          "response and session cookie headers")
    token = re.search(r'name="csrf" value="([0-9a-f]{64})"', html).group(1)
    check("color-scheme" in get(a, "style.css")[0], "CSS served")
    html = post(a, csrf="bad", action="add", id=1, quantity=2)
    check("Invalid request token." in html and "Your cart is empty." in html,
          "invalid CSRF rejected")
    html = post(a, csrf=token, action="add", id=1, quantity=2, price=1)
    check("Item added." in html and "$25.80" in html,
          "add item and server-side total")
    html = post(a, csrf=token, action="add", id=1, quantity=20)
    check("Quantity exceeds available stock." in html and "$25.80" in html,
          "oversized quantity rejected")
    check("Your cart is empty." in get(b)[0], "independent browser session")
    html = post(a, csrf=token, action="checkout")
    check("Demo order placed." in html and "Order #1" in html
          and "Your cart is empty." in html and "10 in stock" in html,
          "checkout, order history and stock update")
    html = post(a, csrf=token, action="checkout")
    check("Your cart is empty." in html and "Order #2" not in html,
          "duplicate empty checkout rejected")
    check("Order #1" in get(a)[0] and "Order #1" not in get(b)[0],
          "order persistence and isolation")
    print(f"PASS: {count} local HTTP checks")
finally:
    server.terminate()
    server.wait(timeout=5)
