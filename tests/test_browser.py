from pathlib import Path
import os
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    kwargs={'args':['--no-sandbox']}
    if os.getenv('CHROMIUM_PATH'): kwargs['executable_path']=os.environ['CHROMIUM_PATH']
    browser=p.chromium.launch(**kwargs)
    page=browser.new_page(viewport={'width':1100,'height':900})
    errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.set_content((Path(__file__).resolve().parents[1]/'demo.html').read_text())
    score=page.locator('[data-role=score]');messages=page.locator('[data-role=messages]')
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('2 – 0')")
    assert 'GOOOOOOOAL' in messages.inner_text()
    assert 'Normal Goal' in messages.inner_text()
    assert '88′' in messages.inner_text()  # late goal marker visible when live
    tabs=page.get_by_role('group',name='Team line-ups')
    assert tabs.get_by_role('button').count()==2
    cov=tabs.get_by_role('button',name='Coventry City')
    nor=tabs.get_by_role('button',name='Ipswich Town')
    assert cov.get_attribute('aria-pressed')=='true'
    nor.click()
    assert nor.get_attribute('aria-pressed')=='true'
    assert 'Walton' in page.locator('[data-role=details]').inner_text()
    cov.click()
    assert 'Rushworth' in page.locator('[data-role=details]').inner_text()
    assert page.locator('#demo-report').get_by_role('table').count()==1
    # Players tab: provider per-player stats, sorted by rating, team toggle, sortable headings
    page.locator('[data-tab=players]').click()
    rows=page.locator('.sbt-ptable tbody tr')
    assert rows.first.locator('th').inner_text().startswith('Thomas-Asante'),rows.first.inner_text()
    assert '8.6' in rows.first.inner_text() and rows.count()==12  # 11 starters + Simms, unused subs left out
    page.get_by_role('button',name='Sort by API-Football match rating, updated during the match').click()
    assert rows.first.locator('th').inner_text().startswith('Simms')  # ascending now
    simms=[c.inner_text() for c in rows.first.locator('td').all()]
    assert simms[5]=='—' and simms[8]=='—',simms  # key passes and interceptions unknown: no data, not 0
    page.get_by_role('group',name='Team player stats').get_by_role('button',name='Ipswich Town').click()
    assert 'Walton' in page.locator('.sbt-ptable').inner_text()
    assert 'YC' in page.locator('.sbt-ptable tr',has_text='Fatawu').inner_text()
    page.get_by_role('group',name='Team player stats').get_by_role('button',name='Coventry City').click()
    page.locator('[data-tab=lineups]').click()
    page.locator('[data-role=delay]').select_option('30')
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('1 – 0')")
    assert 'GOOOOOOOAL' not in messages.inner_text()
    assert '88′' not in messages.inner_text()  # the late goal is still hidden by the delay
    page.locator('[data-role=delay]').select_option('90')
    page.wait_for_function("document.querySelector('[data-role=details]').innerText.includes('Simms')")
    assert 'Good sub' not in messages.inner_text()
    page.locator('[data-tab=events]').click()
    assert 'Yellow Card' in page.locator('[data-role=details]').inner_text()
    assert '88′' not in page.locator('[data-role=details]').inner_text()
    page.locator('[data-tab=stats]').click()
    stats=page.locator('[data-role=details]').inner_text()
    for label in ['Possession','Expected goals (xG)','Shots on target','Shots off target','Pass accuracy','Saves']: assert label in stats,label
    for raw in ['expected_goals','Shots on Goal','goals_prevented','Goals prevented','Red cards']: assert raw not in stats,raw  # renamed, or hidden when both sides are null
    assert stats.index('Possession')<stats.index('Expected goals')<stats.index('Shots on target')
    assert page.locator('.sbt-stat',has_text='Yellow cards').inner_text().split()[0]=='—'  # null is no data, not 0
    page.locator('[data-role=delay]').select_option('0')
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('2 – 0')")
    page.locator('[data-role=replay-toggle]').click()
    page.wait_for_function("document.querySelector('[data-role=replay-toggle]').textContent==='Return to live'")
    page.locator('[data-role=replay-range]').evaluate("(e)=>{e.value=String(Number(e.min)+40);e.dispatchEvent(new Event('change'));}")
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('1 – 0')")
    assert 'GOOOOOOOAL' not in messages.inner_text()
    assert not page.locator('form.sbt-compose').is_visible()
    page.locator('[data-role=replay-toggle]').click()
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('2 – 0')")
    page.locator('#sbt-demo-final').click()
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('Full-time')")
    page.locator('[data-tab=ratings]').click()
    page.wait_for_selector('.sbt-ballot')
    details=page.locator('[data-role=details]')
    assert '5 ballots counted from the Player Ratings thread' in details.inner_text()
    rush=page.locator('.sbt-rating',has_text='Rushworth')
    assert 'stats rating shown after you rate' in rush.inner_text()  # no anchoring before you rate
    assert '7.0 / 10 · 5 ratings' in rush.inner_text()
    assert '2 goals' in page.locator('.sbt-rating',has_text='Thomas-Asante').inner_text()
    assert "Ellis Simms (on 86')" in details.inner_text()
    page.locator('select[aria-label="Rating for Carl Rushworth"]').select_option('9')
    page.locator('select[aria-label="Rating for Matt Grimes"]').select_option('8')
    page.locator('.sbt-rating',has_text='Grimes').get_by_label('MOTM').check()
    page.locator('.sbt-ballot textarea').fill('Solid [b]win[/b]')
    page.wait_for_timeout(1200)  # a poll while drafting must not wipe the draft
    assert page.locator('select[aria-label="Rating for Carl Rushworth"]').input_value()=='9'
    with page.expect_console_message(lambda m:'Demo ballot' in m.text) as msg: page.get_by_role('button',name='Post my ratings').click()
    assert msg.value.text.endswith("Starting XI\nCarl Rushworth: 9/10\nMatt Grimes: 8/10\n\nMan of the match: Matt Grimes\n\nSolid (b)win(/b)")
    page.wait_for_function("document.querySelector('[data-role=details]').innerText.includes('6 ballots')")
    assert 'Stats rating 7.1' in rush.inner_text() and 'you: 9' in rush.inner_text()
    assert '7.3 / 10 · 6 ratings' in rush.inner_text()
    assert page.get_by_role('button',name='Post updated ratings').is_visible()  # your ballot prefills the form
    assert page.locator('select[aria-label="Rating for Carl Rushworth"]').input_value()=='9'
    assert '2 MOTM votes (incl. yours)' in page.locator('.sbt-rating',has_text='Grimes').inner_text()
    page.locator('[data-role=pause]').click()
    assert page.locator('[data-role=status]').inner_text()=='Paused'
    page.locator('[data-role=pause]').click()
    page.locator('form.sbt-compose textarea').fill('<script>alert(1)</script>')
    page.locator('button[type=submit]').click()
    assert 'Demo only' in page.locator('[data-role=reply-status]').inner_text()
    page.set_viewport_size({'width':390,'height':844})
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert not errors,errors
    browser.close()
print('PASS Chromium: delay, markers, replay, ratings ballot, pause, demo reply and mobile')
