"""Drives the real fetch path of ratings.js against a fake forum that behaves like XenForo 2.3
(checked live on Sky Blues Talk): a _xfResponseType=json request without the current _xfToken gets
HTTP 400, GETs included. Runs with no match centre at all (no stats in the payload). Checks:
the summary GET sends the token and XHR headers, a rotated token is used for the post, the post is
an ordinary add-reply with the ballot as `message`, and the page then follows XenForo's redirect."""
from pathlib import Path
from urllib.parse import urlparse, parse_qs
import json, os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
js=(root/'upload/js/sbt/ratings/ratings.js').read_text()
page_html=f"""<!doctype html><html><head><script>window.XF={{config:{{csrf:'tok-1'}}}};</script></head><body>
<div class="block sbt-rt" data-sbt-ratings="1" data-summary="/sbt-ratings/summary?thread_id=600"><div data-role="body">Loading…</div></div>
<script>{js}</script></body></html>"""
names=['Carl Rushworth','Ethan Pinnock','Bobby Thomas','Stephen Mfuni','Milan van Ewijk','Jack Rudoni','Matt Grimes']
players=[{'key':n,'name':n,'sub':False,'on':None,'average':None,'count':0,'mine':None,'motm':0,'myMotm':False,'stats':None} for n in names]
token={'v':'tok-1'}; calls=[]; posts=[]
def summary(route):
    q=parse_qs(urlparse(route.request.url).query)
    calls.append({'token':q.get('_xfToken',[''])[0],'type':q.get('_xfResponseType',[''])[0],'xhr':route.request.headers.get('x-requested-with')})
    if q.get('_xfToken',[''])[0]!=token['v']: return route.fulfill(status=400,content_type='application/json',body='{"status":"error","errors":["Security error occurred."]}')
    route.fulfill(status=200,content_type='application/json',body=json.dumps({'status':'ok','ratings':{'threadId':600,'reportUrl':'/sbt-ratings/report','status':'open','players':players,
        'ballots':0,'canPost':True,'replyUrl':'/threads/600/add-reply','myPostUrl':None}}))
def reply(route):
    form=route.request.post_data or ''
    posts.append(form)
    if f'name="_xfToken"\r\n\r\n{token["v"]}\r\n' not in form: return route.fulfill(status=400,content_type='application/json',body='{"status":"error","errors":["Security error occurred."]}')
    route.fulfill(status=200,content_type='application/json',body='{"status":"ok","redirect":"http://forum.test/posts/99/"}')
with sync_playwright() as p:
    kw={'args':['--no-sandbox']}
    if os.getenv('CHROMIUM_PATH'): kw['executable_path']=os.environ['CHROMIUM_PATH']
    b=p.chromium.launch(**kw); pg=b.new_page(); errors=[]; pg.on('pageerror',lambda e:errors.append(str(e)))
    pg.route('http://forum.test/sbt-ratings/summary**',summary)
    pg.route('http://forum.test/threads/600/add-reply',reply)
    pg.route('http://forum.test/posts/99/',lambda r:r.fulfill(status=200,content_type='text/html',body='<p id="new-post">your post</p>'))
    pg.route('http://forum.test/thread',lambda r:r.fulfill(status=200,content_type='text/html',body=page_html))
    pg.goto('http://forum.test/thread')
    pg.wait_for_selector('.sbt-ballot',timeout=5000)
    assert calls[0]=={'token':'tok-1','type':'json','xhr':'XMLHttpRequest'},calls[0]
    # XF.KeepAlive replaces the token on long-open pages: the post must use the new one.
    token['v']='tok-2'; pg.evaluate("XF.config.csrf='tok-2'")
    pg.select_option('select[aria-label="Rating for Carl Rushworth"]','8')
    pg.locator('.sbt-rating',has_text='Grimes').get_by_label('MOTM').check()
    pg.get_by_role('button',name='Post my ratings').click()
    pg.wait_for_url('http://forum.test/posts/99/',timeout=5000)  # followed XenForo's redirect to the new post
    form=posts[-1]
    import re
    message=re.search(r'name="message"\r\n\r\n(.*?)\r\n--',form,re.S).group(1).replace('\r\n','\n')
    assert message=="Starting XI\nCarl Rushworth: 8/10\n\nMan of the match: Matt Grimes",repr(message)
    assert 'name="_xfResponseType"' in form
    # A stale token on load: the panel says so instead of failing silently.
    pg2=b.new_page(); pg2.route('http://forum.test/sbt-ratings/summary**',summary)
    pg2.route('http://forum.test/thread',lambda r:r.fulfill(status=200,content_type='text/html',body=page_html))  # page still says tok-1
    pg2.goto('http://forum.test/thread')
    pg2.wait_for_function("document.querySelector('[data-role=body]').innerText.includes('session has expired')",timeout=5000)
    assert not errors, errors
    b.close()
print('PASS ratings client: _xfToken on the summary GET, rotated token on the post, add-reply redirect followed, expired session reported')
