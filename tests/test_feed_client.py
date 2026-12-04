"""Drives the real fetch path of matchday.js against a fake forum that behaves like
XenForo 2.3 on Sky Blues Talk (checked live): a _xfResponseType=json request without
_xfToken gets HTTP 400. Also checks the client stops polling when the centre closes."""
from pathlib import Path
from urllib.parse import urlparse, parse_qs
import json, os, time
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
js=(root/'upload/js/sbt/matchday/matchday.js').read_text()
page_html=f"""<!doctype html><html data-csrf="tok-123"><body>
<div class="sbt-md" data-sbt-matchday="1" data-thread="5" data-feed="/sbt-matchday/feed?thread_id=5">
<select data-role="delay"><option value="0">Live</option><option value="30">30</option></select>
<button data-role="pause">Pause</button><button data-role="replay-toggle">Replay</button>
<div data-role="replay-controls" hidden><input type="range" data-role="replay-range"><span data-role="replay-label"></span></div>
<div data-role="score"></div><div data-role="details"></div><div data-role="messages"></div><span data-role="status"></span>
</div><script>{js}</script></body></html>"""
calls=[]; mode={'v':'ok'}
def feed(route):
    req=route.request; q=parse_qs(urlparse(req.url).query)
    calls.append({'token':q.get('_xfToken',[''])[0],'xhr':req.headers.get('x-requested-with'),'type':q.get('_xfResponseType',[''])[0]})
    if mode['v']=='closed': return route.fulfill(status=404,content_type='application/json',body='{"status":"error","errors":["Not found"]}')
    if q.get('_xfToken',[''])[0]!='tok-123': return route.fulfill(status=400,content_type='application/json',body='{"status":"error","errors":["Security error occurred."]}')
    now=int(time.time())
    body={'status':'ok','html':{},'matchday':{'threadId':5,'fixtureId':0,'delay':int(q['delay'][0]),'cutoff':now,'snapshot':None,
          'posts':[{'id':1,'author':'Nick','time':now-5,'text':'@Dave get in','url':'/posts/1/'}],'dataEnabled':False,'replay':0,'replayStart':now,'replayEnd':now,'votes':None}}
    route.fulfill(status=200,content_type='application/json',body=json.dumps(body))
with sync_playwright() as p:
    kw={'args':['--no-sandbox']}
    if os.getenv('CHROMIUM_PATH'): kw['executable_path']=os.environ['CHROMIUM_PATH']
    b=p.chromium.launch(**kw); pg=b.new_page(); errors=[]; pg.on('pageerror',lambda e:errors.append(str(e)))
    pg.route('http://forum.test/sbt-matchday/feed**',feed)
    pg.route('http://forum.test/centre',lambda r:r.fulfill(status=200,content_type='text/html',body=page_html))
    pg.goto('http://forum.test/centre')
    pg.wait_for_function("document.querySelector('[data-role=messages]').innerText.includes('@Dave get in')",timeout=5000)
    first=calls[0]
    assert first['token']=='tok-123' and first['xhr']=='XMLHttpRequest' and first['type']=='json', first
    assert 'Chat-only' in pg.inner_text('[data-role=score]')
    # XF.KeepAlive replaces XF.config.csrf on long-open pages: the next request must use the new token.
    pg.evaluate("window.XF={config:{csrf:'tok-123'}}; document.documentElement.setAttribute('data-csrf','stale')")
    pg.select_option('[data-role=delay]','30'); pg.wait_for_timeout(300)
    assert calls[-1]['token']=='tok-123', calls[-1]
    mode['v']='closed'; pg.select_option('[data-role=delay]','0')
    pg.wait_for_function("document.querySelector('[data-role=status]').innerText.includes('closed')",timeout=5000)
    n=len(calls); pg.wait_for_timeout(6000)
    assert len(calls)==n, f'kept polling after 404: {len(calls)-n} more calls'
    assert not errors, errors
    b.close()
print('PASS feed client: sends _xfToken + XHR headers, uses refreshed token, stops on 404')
