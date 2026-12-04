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
    rush=page.locator('.sbt-rating',has_text='Rushworth')
    assert 'stats rating shown after you rate' in rush.inner_text()  # no anchoring before you vote
    assert '2 goals' in page.locator('.sbt-rating',has_text='Thomas-Asante').inner_text()
    page.locator('select[aria-label="Rating for Rushworth"]').select_option('8')
    assert 'Stats rating 7.1' in rush.inner_text()
    assert '8.0 / 10' in page.locator('[data-role=details]').inner_text()
    page.locator('.sbt-rating').first.get_by_role('button',name='MOTM',exact=True).click()
    assert 'Your MOTM' in page.locator('[data-role=details]').inner_text()
    page.locator('[data-role=pause]').click()
    assert page.locator('[data-role=status]').inner_text()=='Paused'
    page.locator('[data-role=pause]').click()
    page.locator('textarea').fill('<script>alert(1)</script>')
    page.locator('button[type=submit]').click()
    assert 'Demo only' in page.locator('[data-role=reply-status]').inner_text()
    page.set_viewport_size({'width':390,'height':844})
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert not errors,errors
    browser.close()
print('PASS Chromium: delay, markers, replay, community voting, pause, demo reply and mobile')
