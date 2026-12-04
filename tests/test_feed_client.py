"""Drives the real fetch path of matchday.js against a fake forum that behaves like
XenForo 2.3 on Sky Blues Talk: verifies _xfToken + XHR headers, posts_hash unchanged
responses, in-place edits/reappearance/deletions, XF error surfacing, replay idle,
chat-only layout, and clean shutdown on 404."""
from pathlib import Path
from urllib.parse import urlparse, parse_qs
import hashlib, json, os, time
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
js = (root / 'upload/js/sbt/matchday/matchday.js').read_text()
page_html = f"""<!doctype html><html data-csrf="tok-123"><body>
<div class="sbt-md" data-sbt-matchday="1" data-view="chat" data-thread="5" data-feed="/sbt-matchday/feed?thread_id=5">
<span data-role="mode-pill"></span>
<select data-role="delay"><option value="0">Live</option><option value="30">30</option></select>
<button data-role="pause">Pause</button><button data-role="replay-toggle">Replay</button>
<div data-role="replay-controls" hidden><input type="range" data-role="replay-range"><span data-role="replay-label"></span></div>
<div data-role="mini-score"></div><div data-role="score"></div><div data-role="details"></div>
<div data-role="messages"></div><button data-role="jump-latest" hidden>New posts</button>
<span data-role="status"></span><span data-role="announce"></span>
<form class="sbt-compose" action="/threads/5/add-reply"><textarea name="message"></textarea><span data-role="reply-status"></span><button type="submit">Send</button></form>
</div><script>{js}</script></body></html>"""

now_base = int(time.time())
calls = []
state = {
    'mode': 'ok',
    'poll_ms': 400,
    'posts': [{'id': 10, 'author': 'Nick', 'time': now_base - 5, 'text': '@Dave get in'}],
}

def window_hash(posts):
    return hashlib.sha256(json.dumps(posts, separators=(',', ':')).encode()).hexdigest()

def feed(route):
    req = route.request
    q = parse_qs(urlparse(req.url).query)
    calls.append({
        'token': q.get('_xfToken', [''])[0],
        'xhr': req.headers.get('x-requested-with'),
        'type': q.get('_xfResponseType', [''])[0],
        'posts_hash': q.get('posts_hash', [''])[0],
        'replay': int(q.get('replay', ['0'])[0]),
    })
    if state['mode'] == 'closed':
        return route.fulfill(status=404, content_type='application/json', body='{"status":"error","errors":["Not found"]}')
    if q.get('_xfToken', [''])[0] != 'tok-123':
        return route.fulfill(status=400, content_type='application/json', body='{"status":"error","errors":["Security error occurred."]}')
    now = int(time.time())
    h = window_hash(state['posts'])
    unchanged = (calls[-1]['posts_hash'] == h and h != '')
    body = {
        'status': 'ok',
        'html': {},
        'matchday': {
            'threadId': 5,
            'fixtureId': 0,
            'delay': int(q['delay'][0]),
            'cutoff': now,
            'snapshot': None,
            'snapshotAt': 0,
            'snapshotUnchanged': False,
            'posts': [] if unchanged else state['posts'],
            'postsHash': h,
            'postsUnchanged': unchanged,
            'dataEnabled': False,
            'dataStatus': 'disabled',
            'canReply': True,
            'pollMs': state['poll_ms'],
            'replay': calls[-1]['replay'],
            'replayStart': now - 120,
            'replayEnd': now,
            'ratingsUrl': None,
        },
    }
    route.fulfill(status=200, content_type='application/json', body=json.dumps(body))

def reply_route(route):
    route.fulfill(
        status=400,
        content_type='application/json',
        body=json.dumps({'status': 'error', 'errors': ['You must wait 10 seconds before posting again.']}),
    )

with sync_playwright() as p:
    kw = {'args': ['--no-sandbox']}
    if os.getenv('CHROMIUM_PATH'):
        kw['executable_path'] = os.environ['CHROMIUM_PATH']
    b = p.chromium.launch(**kw)
    pg = b.new_page()
    errors = []
    pg.on('pageerror', lambda e: errors.append(str(e)))
    pg.route('http://forum.test/sbt-matchday/feed**', feed)
    pg.route('http://forum.test/threads/5/add-reply', reply_route)
    pg.route('http://forum.test/centre', lambda r: r.fulfill(status=200, content_type='text/html', body=page_html))
    pg.goto('http://forum.test/centre')

    # 1. Initial load: token, XHR headers, chat-only mode.
    pg.wait_for_function("document.querySelector('[data-role=messages]').innerText.includes('@Dave get in')", timeout=5000)
    first = calls[0]
    assert first['token'] == 'tok-123' and first['xhr'] == 'XMLHttpRequest' and first['type'] == 'json', first
    assert 'Chat-only' in pg.inner_text('[data-role=score]')
    assert pg.locator('.sbt-md.sbt-md--chat-only').count() == 1

    # 2. Next poll sends posts_hash and keeps existing DOM node intact when postsUnchanged=true.
    pg.evaluate("document.querySelector('[data-post-key=\"10\"]').dataset.kept = 'yes'")
    pg.wait_for_function("true")
    pg.wait_for_timeout(700)
    assert any(c['posts_hash'] == window_hash(state['posts']) for c in calls[1:]), calls
    assert pg.evaluate("document.querySelector('[data-post-key=\"10\"]').dataset.kept") == 'yes'

    # 3. Edit at delay=0 updates text in place on the existing DOM node.
    state['posts'] = [{'id': 10, 'author': 'Nick', 'time': now_base - 5, 'text': '@Dave get in (edited)'}]
    pg.wait_for_function("document.querySelector('[data-role=messages]').innerText.includes('(edited)')", timeout=5000)
    assert pg.evaluate("document.querySelector('[data-post-key=\"10\"]').dataset.kept") == 'yes'

    # 4. Delayed reappearance / unignore inserts older post (id=5) in chronological order before id=10.
    state['posts'] = [
        {'id': 5, 'author': 'Sue', 'time': now_base - 20, 'text': 'Earlier post restored'},
        {'id': 10, 'author': 'Nick', 'time': now_base - 5, 'text': '@Dave get in (edited)'},
    ]
    pg.wait_for_function("document.querySelector('[data-role=messages]').innerText.includes('Earlier post restored')", timeout=5000)
    keys = pg.evaluate("[...document.querySelectorAll('[data-post-key]')].map(n => n.dataset.postKey)")
    assert keys == ['5', '10'], keys

    # 5. Deletion removes post immediately.
    state['posts'] = [{'id': 10, 'author': 'Nick', 'time': now_base - 5, 'text': '@Dave get in (edited)'}]
    pg.wait_for_function("!document.querySelector('[data-role=messages]').innerText.includes('Earlier post restored')", timeout=5000)

    # 6. XF reply error text is surfaced to the user.
    pg.fill('form.sbt-compose textarea', 'Come on City!')
    pg.click('form.sbt-compose button[type=submit]')
    pg.wait_for_function("document.querySelector('[data-role=reply-status]').innerText.includes('wait 10 seconds')", timeout=5000)

    # 7. Replay mode fetches once and does not keep polling in the background.
    pg.click('[data-role=replay-toggle]')
    pg.wait_for_timeout(300)
    replay_count = len(calls)
    pg.wait_for_timeout(1200)
    assert len(calls) == replay_count, f'replay kept polling: {len(calls) - replay_count} extra calls'
    pg.click('[data-role=replay-toggle]')

    # 8. XF.KeepAlive refreshes XF.config.csrf: next request uses the fresh token.
    pg.evaluate("window.XF={config:{csrf:'tok-123'}}; document.documentElement.setAttribute('data-csrf','stale')")
    pg.select_option('[data-role=delay]', '30')
    pg.wait_for_timeout(300)
    assert calls[-1]['token'] == 'tok-123', calls[-1]

    # 9. HTTP 404 stops polling and disables controls.
    state['mode'] = 'closed'
    pg.select_option('[data-role=delay]', '0')
    pg.wait_for_function("document.querySelector('[data-role=status]').innerText.includes('closed')", timeout=5000)
    n = len(calls)
    pg.wait_for_timeout(1200)
    assert len(calls) == n, f'kept polling after 404: {len(calls) - n} more calls'
    assert pg.locator('[data-role=pause]').is_disabled()
    assert not errors, errors
    b.close()

print('PASS feed client: posts_hash unchanged/edit/reappear/delete, XF errors, replay idle, CSRF refresh, and 404 stop')
