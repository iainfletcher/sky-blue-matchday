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
    assert 'Goal · Thomas-Asante' in messages.inner_text()
    assert 'Normal Goal' not in messages.inner_text()
    assert '88′' in messages.inner_text()  # late goal marker visible when live
    assert page.locator('[data-role=mode-pill]').inner_text().upper()=='LIVE'
    tabs=page.get_by_role('group',name='Team line-ups')
    assert tabs.get_by_role('button').count()==2
    cov=tabs.get_by_role('button',name='Coventry City')
    nor=tabs.get_by_role('button',name='Ipswich Town')
    assert cov.get_attribute('aria-pressed')=='true'
    assert page.locator('.sbt-pitch--away').count()==0
    nor.click()
    assert nor.get_attribute('aria-pressed')=='true'
    assert page.locator('.sbt-pitch--away').count()==1
    assert 'Walton' in page.locator('[data-role=details]').inner_text()
    cov.click()
    assert 'Rushworth' in page.locator('[data-role=details]').inner_text()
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
    # Delay nudge button steps delay cleanly
    page.locator('[data-delay-nudge="15"]').click()
    assert page.locator('[data-role=delay]').input_value()=='10'
    assert '10S DELAY' in page.locator('[data-role=mode-pill]').inner_text().upper()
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
    assert page.locator('[data-role=mode-pill]').inner_text().upper()=='REPLAY'
    page.locator('[data-role=replay-range]').evaluate("(e)=>{e.value=String(Number(e.min)+40);e.dispatchEvent(new Event('change'));}")
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('1 – 0')")
    assert 'GOOOOOOOAL' not in messages.inner_text()
    assert not page.locator('form.sbt-compose').is_visible()
    page.locator('[data-role=replay-toggle]').click()
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('2 – 0')")
    page.locator('#sbt-demo-final').click()
    page.wait_for_function("document.querySelector('[data-role=score]').innerText.includes('Full-time')")
    link=page.locator('[data-role=ratings-link]')
    page.wait_for_function("!document.querySelector('[data-role=ratings-link]').hidden")
    assert link.locator('a').get_attribute('href')=='demo-ratings.html'  # ratings live in the separate add-on, in the thread
    assert page.locator('[data-tab=ratings]').count()==0
    page.locator('#sbt-demo-final').click()
    page.wait_for_function("document.querySelector('[data-role=ratings-link]').hidden")  # no link before full-time
    page.locator('#sbt-demo-final').click()
    page.wait_for_function("!document.querySelector('[data-role=ratings-link]').hidden")
    page.locator('[data-role=pause]').click()
    assert page.locator('[data-role=status]').inner_text()=='Paused'
    assert page.locator('[data-role=mode-pill]').inner_text().upper()=='PAUSED'
    page.locator('[data-role=pause]').click()
    page.locator('form.sbt-compose textarea').fill('<script>alert(1)</script>')
    page.locator('button[type=submit]').click()
    assert 'Demo only' in page.locator('[data-role=reply-status]').inner_text()
    # Mobile view: defaults to Chat with sticky mini-score and switcher to Match
    page.set_viewport_size({'width':390,'height':844})
    assert page.locator('[data-role=mobile-bar]').is_visible()
    assert 'Coventry City' in page.locator('[data-role=mini-score]').inner_text()
    assert page.locator('.sbt-chat').is_visible()
    assert not page.locator('.sbt-info-panel').is_visible()
    page.locator('[data-mobile-view=match]').click()
    assert page.locator('.sbt-info-panel').is_visible()
    assert not page.locator('.sbt-chat').is_visible()
    page.locator('[data-mobile-view=chat]').click()
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert not errors,errors
    browser.close()
print('PASS Chromium: delay, nudge, away kit, markers, replay, ratings link at full-time, pause, demo reply and mobile')
