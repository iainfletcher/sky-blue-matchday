"""Sky Blue Player Ratings: the panel in a (mock) Player Ratings thread, driven in Chromium via demo-ratings.html."""
from pathlib import Path
import os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
with sync_playwright() as p:
    kwargs={'args':['--no-sandbox']}
    if os.getenv('CHROMIUM_PATH'): kwargs['executable_path']=os.environ['CHROMIUM_PATH']
    browser=p.chromium.launch(**kwargs)
    page=browser.new_page(viewport={'width':1000,'height':900})
    errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto((root/'demo-ratings.html').as_uri())
    page.wait_for_selector('.sbt-ballot')
    panel=page.locator('[data-sbt-ratings]')
    assert panel.locator('details').evaluate('d=>d.open')  # open until you've rated
    assert '5 ballots counted · top: Brandon Thomas-Asante 9.0' in panel.locator('summary').inner_text()
    rush=page.locator('.sbt-rating',has_text='Rushworth')
    assert '7.0 / 10 · 5 ratings' in rush.inner_text()
    assert 'stats rating shown after you rate' in rush.inner_text()  # no anchoring before you rate
    assert '2 goals' in page.locator('.sbt-rating',has_text='Thomas-Asante').inner_text()
    assert "Sidiki Cherif (on 90+2')" in panel.inner_text() and 'Not rated yet' in page.locator('.sbt-rating',has_text='Cherif').inner_text()
    page.get_by_role('button',name='Post my ratings').click()
    assert 'Rate at least one player' in panel.inner_text()  # an empty ballot isn't posted
    page.locator('select[aria-label="Rating for Carl Rushworth"]').select_option('9')
    page.locator('select[aria-label="Rating for Matt Grimes"]').select_option('8')
    page.locator('.sbt-rating',has_text='Grimes').get_by_label('MOTM').check()
    page.locator('.sbt-ballot textarea').fill('Solid [b]win[/b]')
    with page.expect_console_message(lambda m:'Demo ballot' in m.text) as msg: page.get_by_role('button',name='Post my ratings').click()
    # Exactly the bot's layout (Ballot::format in PHP makes the same text; test_ballot.php parses it back).
    assert msg.value.text.endswith("Starting XI\nCarl Rushworth: 9/10\nMatt Grimes: 8/10\n\nMan of the match: Matt Grimes\n\nSolid (b)win(/b)"),msg.value.text
    page.wait_for_function("document.querySelector('[data-sbt-ratings] summary').innerText.includes('6 ballots')")
    assert "you've rated" in panel.locator('summary').inner_text()
    assert not panel.locator('details').evaluate('d=>d.open')  # folds away once you've rated
    panel.locator('summary').click()
    rush=page.locator('.sbt-rating',has_text='Rushworth')
    assert 'Stats rating 7.1' in rush.inner_text() and 'you: 9' in rush.inner_text()
    assert '7.3 / 10 · 6 ratings' in rush.inner_text()
    assert page.get_by_role('button',name='Post updated ratings').is_visible()
    assert page.locator('select[aria-label="Rating for Carl Rushworth"]').input_value()=='9'  # your ballot prefills the form
    assert '2 MOTM votes (incl. yours)' in page.locator('.sbt-rating',has_text='Grimes').inner_text()
    page.set_viewport_size({'width':390,'height':844})
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    # The JS ballot text must match PHP's Ballot::format for the same input.
    js=page.evaluate("""()=>SbtRatings.ballotText([{key:'Bobby Thomas',name:'Bobby Thomas',sub:false,on:null},{key:'Jack Rudoni',name:'Jack Rudoni',sub:false,on:null},{key:'Jack Grealish',name:'Jack Grealish',sub:true,on:"60'"}],{scores:{'Bobby Thomas':7,'Jack Grealish':6,'Jack Rudoni':9},motm:'Jack Rudoni',comment:'Great [b]game[/b]'})""")
    assert js=="Starting XI\nBobby Thomas: 7/10\nJack Rudoni: 9/10\n\nSubs\nJack Grealish (on 60'): 6/10\n\nMan of the match: Jack Rudoni\n\nGreat (b)game(/b)",js  # same string as test_ballot.php's format check
    assert not errors,errors
    browser.close()
print('PASS Chromium: ratings panel, ballot post, prefill, held-back stats rating, mobile, JS/PHP format parity')
