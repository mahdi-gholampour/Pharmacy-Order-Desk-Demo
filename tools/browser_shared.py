"""Exercise actual shared stock and order isolation in Chromium."""
import base64
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys
import tempfile
import time
import urllib.request
from playwright.sync_api import sync_playwright, expect

ROOT=Path(__file__).resolve().parents[1]


def main():
    out=Path(sys.argv[1]).resolve()
    out.mkdir(parents=True,exist_ok=True)
    records=[]
    with tempfile.TemporaryDirectory() as work:
        with socket.socket() as sock:
            sock.bind(("127.0.0.1",0))
            port=sock.getsockname()[1]
        url=f"http://127.0.0.1:{port}/"
        proc=subprocess.Popen(["php","-S",f"127.0.0.1:{port}","-t","demo-db"],cwd=ROOT,
                              env={**os.environ,"RETAIL_DEMO_DB":str(Path(work)/"demo.sqlite3")},
                              stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        try:
            for _ in range(60):
                try:
                    urllib.request.urlopen(url,timeout=1).close()
                    break
                except OSError:
                    time.sleep(.1)
            else:
                raise RuntimeError("Server did not start")
            with sync_playwright() as p:
                browser=p.chromium.launch()
                a=browser.new_context(viewport={"width":1280,"height":900})
                b=browser.new_context(viewport={"width":390,"height":844},is_mobile=True)
                x=a.new_page();y=b.new_page()
                for page in (x,y):
                    page.goto(url)
                    expect(page.locator("[data-stock='1']")).to_have_text("12 available")
                def add(page,qty):
                    card=page.locator("[data-product='1']")
                    card.locator("input[name=quantity]").fill(str(qty))
                    card.get_by_role("button",name="Add to basket").click()
                    expect(page.get_by_role("status")).to_contain_text("Basket updated")
                def capture(page,name):
                    target=out/name
                    page.screenshot(path=str(target),full_page=True,type="jpeg",quality=82)
                    raw=target.read_bytes()
                    records.append({"file":name,"sha256":hashlib.sha256(raw).hexdigest()})
                    encoded=base64.b64encode(raw).decode("ascii")
                    for i in range(0,len(encoded),1000):
                        print("RETAIL_CAPTURE",name,encoded[i:i+1000])
                # Two sessions create baskets before either checks out.
                add(x,10);add(y,3)
                capture(x,"basket.jpg")
                x.get_by_role("button",name="Confirm demo order").click()
                expect(x.get_by_role("status")).to_contain_text("Order #1 confirmed")
                expect(x.locator("[data-stock='1']")).to_have_text("2 available")
                expect(x.locator(".order")).to_have_count(1)
                y.get_by_role("button",name="Confirm demo order").click()
                expect(y.get_by_role("status")).to_contain_text("Stock changed")
                expect(y.locator("[data-stock='1']")).to_have_text("2 available")
                expect(y.locator(".order")).to_have_count(0)
                capture(x,"order-confirmed.jpg")
                capture(y,"stock-conflict-mobile.jpg")
                for page in (x,y):
                    if page.evaluate("document.documentElement.scrollWidth>window.innerWidth"):
                        raise RuntimeError("Horizontal overflow")
                a.close();b.close();browser.close()
        finally:
            proc.terminate();proc.wait(timeout=5)
    (out/"browser-results.json").write_text(json.dumps({"shared_stock":True,"oversell_prevented":True,
        "session_order_isolation":True,"responsive":True,"captures":records},indent=2)+"\n")
    print("SHARED_BROWSER_RESULT",json.dumps(records))


if __name__=="__main__":
    main()
