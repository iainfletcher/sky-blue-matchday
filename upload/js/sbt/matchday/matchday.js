(function () {
  'use strict';
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
  const minute = (m, e) => m == null ? '' : `${m}${e ? '+' + e : ''}′`;
  const show = (v) => v == null ? '—' : String(v);
  // API-Football statistic types -> display names, in display order. Unknown types keep the provider's name and go last.
  const statNames = [['Ball Possession','Possession'],['expected_goals','Expected goals (xG)'],['Total Shots','Shots'],['Shots on Goal','Shots on target'],['Shots off Goal','Shots off target'],['Blocked Shots','Blocked shots'],['Shots insidebox','Shots inside the box'],['Shots outsidebox','Shots outside the box'],['Corner Kicks','Corners'],['Offsides','Offsides'],['Fouls','Fouls'],['Yellow Cards','Yellow cards'],['Red Cards','Red cards'],['Goalkeeper Saves','Saves'],['Total passes','Passes'],['Passes accurate','Accurate passes'],['Passes %','Pass accuracy'],['goals_prevented','Goals prevented']];
  const statOrder = new Map(statNames.map(([k],i)=>[k.toLowerCase(),i]));
  const statLabel = new Map(statNames.map(([k,v])=>[k.toLowerCase(),v]));
  const statRows = (stats,a,b) => Object.entries(stats).filter(([,v])=>v[a]!=null||v[b]!=null).sort(([x],[y])=>(statOrder.get(x.toLowerCase())??99)-(statOrder.get(y.toLowerCase())??99)).map(([k,v])=>[statLabel.get(k.toLowerCase())||k.replace(/_/g,' ').replace(/^./,c=>c.toUpperCase()),v]); // null or missing shows as — (no data), never as 0
  const pair = (a, b, sep) => a==null&&b==null ? '—' : sep===' ' ? `${show(a)} (${show(b)})` : `${show(a)}${sep}${show(b)}`;
  const plural = (n, word) => `${n} ${word}${n===1?'':'s'}`;
  // Players tab columns: [field, header, tooltip, optional formatter]. Counts come from the provider's per-player stats.
  const playerCols = [['minutes','Min','Minutes played'],['rating','Rtg','API-Football match rating, updated during the match',p=>p.rating==null?'—':p.rating.toFixed(1)],['goals','G','Goals'],['assists','A','Assists'],['shots','Sh','Shots (on target)',p=>pair(p.shots,p.shotsOn,' ')],['keyPasses','KP','Key passes'],['passes','Pas','Passes (accurate)',p=>pair(p.passes,p.passesAccurate,' ')],['tackles','Tkl','Tackles'],['interceptions','Int','Interceptions'],['duelsWon','Duel','Duels won / contested',p=>pair(p.duelsWon,p.duels,'/')],['dribblesWon','Drb','Dribbles completed / attempted',p=>pair(p.dribblesWon,p.dribbles,'/')],['foulsCommitted','Fls','Fouls committed'],['saves','Sv','Saves']];
  const clock = (t) => new Date(t*1000).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit',second:'2-digit'});
  const statuses = {NS:'Not started',TBD:'Kick-off TBC','1H':'First half',HT:'Half-time','2H':'Second half',ET:'Extra time',BT:'Break',P:'Penalties',FT:'Full-time',AET:'After extra time',PEN:'After penalties',PST:'Postponed',CANC:'Cancelled',SUSP:'Suspended',INT:'Interrupted',ABD:'Abandoned'};
  const prefs = 'sbt-matchday-delay';
  // XF 2.3 rejects any _xfResponseType=json request without a valid _xfToken,
  // GET included ("Security error occurred", HTTP 400). XF.KeepAlive refreshes
  // XF.config.csrf on long-open pages, so read it fresh for every request.
  const csrf = () => (window.XF && XF.config && XF.config.csrf) || document.documentElement.getAttribute('data-csrf') || '';
  const xhrHeaders = {'X-Requested-With':'XMLHttpRequest','Accept':'application/json'};
  function xfPost(form, extra) { const fd=new FormData(form); Object.entries(extra||{}).forEach(([k,v])=>fd.set(k,String(v))); fd.set('_xfResponseType','json'); const t=csrf(); if(t) fd.set('_xfToken',t); return fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual',headers:xhrHeaders,cache:'no-store'}); }
  function urlWith(base, params) { const u = new URL(base, location.href); u.search += (u.search ? '&' : '?') + new URLSearchParams(params).toString(); return u; }
  function mount(root, demoProvider) {
    if(root.dataset.mounted) return; root.dataset.mounted='1';
    const get = r => root.querySelector(`[data-role="${r}"]`);
    const delay = get('delay'), pause = get('pause'), score = get('score'), details = get('details'), messages = get('messages'), status = get('status');
    try { const saved = localStorage.getItem(prefs); if ([...delay.options].some(o=>o.value===saved)) delay.value=saved; } catch(e) {}
    let generation=0, timer=null, failures=0, stopped=false, abort=null, paused=false, state=null, tab='lineups', selectedTeam=null, lastPosts='', lastSnapshot=null, lastFixture=null, replay=0, replayStart=0, replayEnd=0, ratings=null, draft=null, dataEnabled=true, playerSort={key:'rating',dir:-1};
    const replayToggle=get('replay-toggle'), replayRange=get('replay-range'), replayControls=get('replay-controls'), replayLabel=get('replay-label');
    const composer=root.querySelector('form.sbt-compose');
    function blank() { ratings=null; draft=null; state=null; lastPosts=''; lastSnapshot=null; messages.replaceChildren(); score.textContent='Waiting for delayed match data…'; details.textContent='Waiting for your selected delay…'; }
    function renderMatch() {
      if(!state) return;
      const {home,away}=state.teams;
      const line=el('div','sbt-scoreline'); line.append(el('span','',home.name),el('strong','',`${show(home.score)} – ${show(away.score)}`),el('span','',away.name));
      score.replaceChildren(line,el('div','sbt-match-clock',`${statuses[state.status] || state.status} ${minute(state.minute,state.extra)}`));
      details.replaceChildren();
      const teamTabs=(label)=>{
        if(![home.id,away.id].includes(selectedTeam)) selectedTeam=home.name.toLowerCase().includes('coventry')?home.id:away.name.toLowerCase().includes('coventry')?away.id:home.id;
        const teams=el('div','sbt-team-tabs');teams.setAttribute('role','group');teams.setAttribute('aria-label',label);
        [home,away].forEach(t=>{
          const button=el('button','',t.name);button.type='button';button.dataset.team=String(t.id);
          button.setAttribute('aria-pressed',String(t.id===selectedTeam));
          button.addEventListener('click',()=>{selectedTeam=t.id;renderMatch();details.querySelector('[data-team="'+t.id+'"]')?.focus();});
          teams.append(button);
        });
        details.append(teams);
      };
      const statsById=new Map(Object.values(state.players||{}).flat().map(p=>[p.id,p]));
      if(tab==='players') {
        teamTabs('Team player stats');
        const list=(state.players||{})[String(selectedTeam)]||[];
        if(!list.length){details.append(el('p','sbt-muted','Player stats are not available for this team yet.'));return;}
        const {key,dir}=playerSort;
        const sorted=[...list].sort((a,b)=>{const x=a[key],y=b[key];if(x==null&&y==null)return 0;if(x==null)return 1;if(y==null)return -1;return (x<y?-1:x>y?1:0)*dir||a.name.localeCompare(b.name);});
        const wrap=el('div','sbt-ptable'),table=el('table'),head=el('tr'),body=el('tbody');
        const th=el('th','','Player');th.scope='col';head.append(th);
        playerCols.forEach(([field,label,title])=>{const h=el('th');h.scope='col';if(field===key)h.setAttribute('aria-sort',dir<0?'descending':'ascending');const b=el('button','',label+(field===key?(dir<0?' ▾':' ▴'):''));b.type='button';b.title=title;b.setAttribute('aria-label','Sort by '+title);b.addEventListener('click',()=>{playerSort={key:field,dir:field===key?-dir:-1};renderMatch();details.querySelector('.sbt-ptable [aria-sort] button')?.focus();});h.append(b);head.append(h);});
        sorted.forEach(p=>{const tr=el('tr'),name=el('th','',p.name);name.scope='row';if(p.sub)name.append(el('span','sbt-player-sub',' ↑'));if(p.red)name.append(el('span','sbt-card sbt-card--red','RC'));else if(p.yellow)name.append(el('span','sbt-card','YC'));tr.append(name);
          playerCols.forEach(([field,,,fmt])=>{const td=el('td','',fmt?fmt(p):show(p[field]));if(field==='rating'&&p.rating!=null)td.className='sbt-prating';tr.append(td);});body.append(tr);});
        const thead=el('thead');thead.append(head);table.append(thead,body);wrap.append(table);details.append(wrap);
        details.append(el('p','sbt-muted','Rtg is API-Football\'s own rating and changes during the match. ↑ came off the bench. — means no data. Tap a column to sort; hover or long-press a heading for its meaning.'));
      } else if(tab==='ratings') { renderRatings(statsById);
      } else if(tab==='events') {
        if(!state.events.length) details.append(el('p','sbt-muted','No match events available.'));
        [...state.events].reverse().forEach(e=>{const item=el('div','sbt-event'), info=el('div'); info.append(el('strong','',`${e.type==='subst'?'Substitution':e.detail || e.type} · ${e.team}`),el('div','',e.type==='subst'?`${e.other || '?'} on · ${e.player || '?'} off`:[e.player,e.other].filter(Boolean).join(' · '))); item.append(el('strong','',minute(e.minute,e.extra)),info); details.append(item);});
      } else if(tab==='stats') {
        if(!statRows(state.stats,home.id,away.id).length) details.append(el('p','sbt-muted','No statistics available for this fixture yet.'));
        statRows(state.stats,home.id,away.id).forEach(([name,values])=>{const a=values[home.id],b=values[away.id], stat=el('div','sbt-stat'),label=el('div','sbt-stat-label');label.append(el('strong','',show(a)),el('span','',name),el('strong','',show(b)));stat.append(label); const x=parseFloat(a),y=parseFloat(b);if(Number.isFinite(x)&&Number.isFinite(y)&&x>=0&&y>=0&&x+y>0){const track=el('div','sbt-stat-track'),l=el('span'),r=el('span');l.style.flex=String(x);r.style.flex=String(y);track.append(l,r);stat.append(track);}details.append(stat);});
      } else {
        teamTabs('Team line-ups');
        const l=state.lineups[selectedTeam];if(!l){details.append(el('p','sbt-muted','Line-up not available yet.'));return;}
        details.append(el('div','sbt-muted',`Starting formation ${l.formation || 'unknown'} · ${l.active.length} listed on pitch${l.uncertain?' · incomplete substitution data':''}`));
        const rows=new Map();l.active.forEach(p=>{const parts=String(p.grid||'').split(':');const row=Number(parts[0])||99;const col=Number(parts[1])||99;if(!rows.has(row)) rows.set(row,[]);rows.get(row).push({p,col});});
        const pitch=el('div','sbt-pitch');[...rows.entries()].sort((a,b)=>b[0]-a[0]).forEach(([row,players])=>{const r=el('div','sbt-pitch-row');players.sort((a,b)=>a.col-b.col).forEach(({p})=>{const cell=el('div','sbt-player'),shirt=el('div','sbt-shirt',show(p.number)),name=el('div','',p.name);if(p.yellow)name.append(el('span','sbt-card','YC'));if(p.sub)name.append(el('span','sbt-player-sub',' ↑'));cell.append(shirt,name);r.append(cell);});pitch.append(r);});details.append(pitch);
        [['Remaining bench',l.bench],['Substituted off',l.off],['Dismissed',l.dismissed]].forEach(([title,players])=>{if(players.length){details.append(el('strong','',title),el('p','sbt-muted',players.map(p=>p.name).join(' · ')));}});
      }
    }
    function renderPosts(posts) {
      const signature=JSON.stringify(posts); if(signature===lastPosts)return;lastPosts=signature;
      const follow=messages.scrollHeight-messages.scrollTop-messages.clientHeight<60 || !messages.childElementCount;
      const oldTop=messages.scrollTop;messages.replaceChildren();
      posts.forEach(p=>{const row=el('article',p.marker?'sbt-post sbt-marker':'sbt-post'),head=el('div','sbt-post-head');head.append(el('strong','',p.author),el('time','sbt-muted',clock(p.time)));row.append(head,el('div','sbt-post-text',p.text));messages.append(row);});
      if(!posts.length) messages.append(el('p','sbt-muted','No eligible posts yet.'));
      messages.scrollTop=follow?messages.scrollHeight:oldTop;
    }
    // Ratings live in the forum's Player Ratings thread (docs/RATINGS_PLAN.md). The centre reads the ballots
    // the add-on parsed from it, and posts yours there as an ordinary reply in the bot's own layout.
    // No provider snapshot: ratings come from the forum, not the data provider, so they still work (chat-only mode too).
    function renderNoData() {
      if(tab==='ratings'&&ratings&&ratings.status!=='off'){details.replaceChildren();renderRatings(new Map());}
      else details.textContent=dataEnabled===false?'Live discussion is available without a football data subscription.':'No eligible provider snapshot yet.';
    }
    function renderRatings(statsById) {
      const r=ratings;
      if(replay || !r || r.status==='off'){details.append(el('p','sbt-muted','Community ratings open after full-time and the maximum broadcast delay.'));return;}
      if(r.status==='waiting'){details.append(el('p','sbt-muted','Waiting for the Player Ratings thread. It is usually posted a few minutes after full-time.'));return;}
      const link=(text,url)=>{const a=el('a','',text);a.href=url;return a;};
      if(r.status==='unrecognised'){const p=el('p','sbt-muted','The Player Ratings thread is not in the usual format, so the centre can\'t read it. ');p.append(link('Rate in the thread',r.threadUrl));details.append(p);return;}
      if(!draft || draft.thread!==r.threadId){draft={thread:r.threadId,scores:{},motm:null,comment:''};
        // Start from the ballot you already posted, so posting again only changes what you change.
        for(const p of r.players){if(p.mine!=null)draft.scores[p.key]=p.mine;if(p.myMotm)draft.motm=p.key;}}
      const head=el('p','sbt-muted',plural(r.ballots,'ballot')+' counted from the ');head.append(link('Player Ratings thread',r.threadUrl),'. A member\'s latest score for each player counts; whole numbers only.');
      details.append(head);
      const rated=r.players.some(p=>p.mine!=null);
      for(const p of r.players){
        const row=el('div','sbt-rating'),info=el('div');
        info.append(el('strong','',p.name+(p.sub&&p.on?` (on ${p.on})`:'')),el('div','sbt-muted',p.average==null?'Not rated yet':p.average.toFixed(1)+' / 10 · '+plural(p.count,'rating')+(p.mine!=null?` · you: ${p.mine}`:'')));
        if(p.motm)info.append(el('div','sbt-muted',plural(p.motm,'MOTM vote')+(p.myMotm?' (incl. yours)':'')));
        const ps=p.pid!=null?statsById.get(p.pid):null;
        if(ps){const bits=ps.minutes!=null?[`${ps.minutes}′`]:[];if(ps.goals)bits.push(plural(ps.goals,'goal'));if(ps.assists)bits.push(plural(ps.assists,'assist'));
          // A nudge, not blind voting: the provider rating is held back here until you rate, but it is visible in the Players tab.
          if(ps.rating!=null)bits.push(r.canPost&&!rated?'stats rating shown after you rate':'Stats rating '+ps.rating.toFixed(1));
          if(bits.length)info.append(el('div','sbt-muted sbt-rating-stats',bits.join(' · ')));}
        row.append(info);
        if(r.canPost){
          const select=el('select','input');select.setAttribute('aria-label','Rating for '+p.name);
          const none=el('option','','–');none.value='';select.append(none);
          for(let i=1;i<=10;i++){const o=el('option','',String(i));o.value=i;select.append(o);}
          select.value=draft.scores[p.key]==null?'':String(draft.scores[p.key]);
          select.addEventListener('change',()=>{if(select.value)draft.scores[p.key]=Number(select.value);else delete draft.scores[p.key];});
          const motm=el('label','sbt-motm'),radio=el('input');radio.type='radio';radio.name='sbt-motm-'+r.threadId;radio.checked=draft.motm===p.key;
          radio.addEventListener('change',()=>{if(radio.checked)draft.motm=p.key;});motm.append(radio,' MOTM');
          row.append(select,motm);
        }
        details.append(row);
      }
      if(!r.canPost){const p=el('p','sbt-muted','');p.append(link('Open the Player Ratings thread',r.threadUrl),' to read or post ratings.');details.append(p);return;}
      const box=el('div','sbt-ballot'),comment=el('textarea','input');comment.rows=2;comment.maxLength=1000;comment.placeholder='Comment (optional)';comment.value=draft.comment;comment.setAttribute('aria-label','Comment with your ratings');
      comment.addEventListener('input',()=>{draft.comment=comment.value;});
      const send=el('button','button button--primary',rated?'Post updated ratings':'Post my ratings');send.type='button';
      const note=el('div','sbt-muted');note.setAttribute('aria-live','polite');
      if(r.myPostUrl){note.append('Your ballot is ');note.append(link('this post',r.myPostUrl));note.append('. Posting again adds a new reply, and its scores replace the old ones.');}
      else note.textContent='Posts a reply to the Player Ratings thread under your name. Skip players you didn\'t see.';
      send.addEventListener('click',()=>postBallot(send,note));
      box.append(comment,send,note);details.append(box);
    }
    function ballotText(players,d) {
      const start=[],subs=[];
      for(const p of players){const n=d.scores[p.key];if(!Number.isInteger(n)||n<1||n>10)continue;const line=`${p.name}${p.sub&&p.on?` (on ${p.on})`:''}: ${n}/10`;(p.sub?subs:start).push(line);}
      const parts=[];if(start.length)parts.push('Starting XI\n'+start.join('\n'));if(subs.length)parts.push('Subs\n'+subs.join('\n'));
      const m=players.find(p=>p.key===d.motm);if(m)parts.push('Man of the match: '+m.name);
      const c=d.comment.replace(/\[/g,'(').replace(/\]/g,')').trim();if(c)parts.push(c);   // no BB code smuggled in (mirrors Ballot::format)
      return parts.join('\n\n');
    }
    async function postBallot(button,note) {
      const r=ratings;if(replay||!r||!r.canPost||!draft)return;
      const text=ballotText(r.players,draft);
      if(!Object.keys(draft.scores).length&&!draft.motm){note.textContent='Rate at least one player or pick a man of the match.';return;}
      button.disabled=true;note.textContent='Posting…';
      try{
        if(demoProvider){await demoProvider.post(text,draft);draft=null;note.textContent='Posted (demo).';restart(false);return;}
        const fd=new FormData();fd.set('message',text);fd.set('_xfResponseType','json');fd.set('_xfToken',csrf());
        const res=await fetch(r.replyUrl,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual',headers:xhrHeaders,cache:'no-store'});
        if(res.type==='opaqueredirect'){note.textContent='Submission redirected; check the thread before retrying.';return;}
        const json=await res.json();
        if(res.ok&&(json.status==='ok'||json.redirect)&&!json.errors){draft=null;note.textContent='Posted to the Player Ratings thread.';if(!paused)restart(false);}
        else note.textContent='Not posted: '+((json.errors&&Object.values(json.errors).join(' '))||'the forum refused it')+'. You can post in the thread instead.';
      }catch(e){note.textContent='Post status unknown. Check the thread before retrying.';}
      finally{button.disabled=false;}
    }

    function mergeEvents(data) {
      const posts=data.posts.filter(p=>p.time<=data.cutoff);
      const floor=posts.length>=40?posts[0].time:0;
      const markers=(data.snapshot?.state.events||[]).filter(e=>['goal','card','subst','var'].includes(String(e.type).toLowerCase())).map((e,i)=>({
        id:'event-'+i,marker:true,author:'Match event · '+minute(e.minute,e.extra),
        time:e.observedAt??data.snapshot.observedAt,
        text:(e.type==='subst'?e.other+' on · '+e.player+' off':(e.detail||e.type)+' · '+e.player)+' · '+e.team
      })).filter(e=>e.time<=data.cutoff && e.time>=floor);
      return posts.concat(markers).sort((a,b)=>a.time-b.time);
    }

    function updateReplay(data) {
      replayStart=Number(data.replayStart??data.cutoff);replayEnd=Number(data.replayEnd??data.cutoff);
      if(replay){replay=Number(data.replay)||Math.min(replay,replayEnd);replayRange.min=String(replayStart);replayRange.max=String(replayEnd);replayRange.value=String(replay);replayLabel.textContent=new Date(replay*1000).toLocaleString();}
      replayToggle.disabled=replayEnd<=replayStart;
      replayControls.hidden=!replay;
      if(composer)composer.hidden=!!replay;
      replayToggle.textContent=replay?'Return to live':'Replay';replayToggle.setAttribute('aria-pressed',String(!!replay));
    }

    async function tick() {
      if(paused || document.hidden) return;
      const epoch=generation, requested=Number(delay.value); abort=new AbortController();
      try {
        let data;
        if(demoProvider) data=await demoProvider(requested,replay);
        else {
          const res=await fetch(urlWith(root.dataset.feed,{delay:requested,replay,ratings:tab==='ratings'?1:0,_xfResponseType:'json',_xfToken:csrf()}),{credentials:'same-origin',cache:'no-store',headers:xhrHeaders,signal:abort.signal});
          // 403/404: the centre was switched off or this thread no longer qualifies. Stop instead of polling for ever.
          if(res.status===403||res.status===404){if(epoch===generation){stopped=true;status.textContent='Match centre closed · open the normal thread';}return;}
          // 400 here is almost always an expired security token (e.g. after a long sleep); only a reload fixes it.
          if(res.status===400){if(epoch===generation){stopped=true;status.textContent='Session expired · refresh the page';}return;}
          if(!res.ok)throw Error('feed');data=(await res.json()).matchday;
        }
        failures=0;
        if(epoch!==generation || paused || !data || Number(data.delay)!==requested || Number(data.threadId)!==Number(root.dataset.thread)) return;
        if(lastFixture!==null && lastFixture!==data.fixtureId) blank();lastFixture=data.fixtureId;
        updateReplay(data);
        const ratingsChanged=JSON.stringify(ratings)!==JSON.stringify(data.ratings??null);
        ratings=data.ratings??null;
        // Don't redraw the ballot under someone who is choosing a score or typing a comment.
        const busy=tab==='ratings'&&details.contains(document.activeElement)&&['SELECT','TEXTAREA','INPUT'].includes(document.activeElement.tagName);
        if(data.snapshot && data.snapshot.observedAt<=data.cutoff) {
          if(lastSnapshot!==data.snapshot.observedAt || (tab==='ratings'&&ratingsChanged&&!busy)){state=data.snapshot.state;lastSnapshot=data.snapshot.observedAt;renderMatch();} }
        else {state=null;lastSnapshot=null;score.textContent=data.dataEnabled===false?'Chat-only mode':'Waiting for delayed match data…';dataEnabled=data.dataEnabled;if(ratingsChanged&&!busy||tab!=='ratings')renderNoData();}
        renderPosts(mergeEvents(data));
        const age=data.snapshot?Math.max(0,data.cutoff-data.snapshot.observedAt):null;
        status.textContent=(replay?'Replay · ': '')+(requested?`${requested}s delayed`:'Live')+(age!==null&&age>180?' · match data may be stale':'')+' · '+clock(data.cutoff);
      } catch(e) { if(epoch===generation && !paused && e.name!=='AbortError'){failures++;status.textContent='Connection lost · retrying';} }
      // Back off 5s, 10s, 20s … up to 60s while the server is failing, so an outage isn't made worse.
      finally { if(epoch===generation&&!paused&&!stopped&&!document.hidden)timer=setTimeout(tick,Math.min(60000,5000*2**Math.min(failures,4))); }
    }
    function restart(clear) {if(stopped)return;generation++;clearTimeout(timer);if(abort)abort.abort();if(clear)blank();if(!paused&&!document.hidden)tick();}
    replayToggle.addEventListener('click',()=>{replay=replay?0:replayEnd;replayControls.hidden=!replay;if(composer)composer.hidden=!!replay;restart(true);});
    replayRange.addEventListener('input',()=>{replayLabel.textContent=new Date(Number(replayRange.value)*1000).toLocaleString();});
    replayRange.addEventListener('change',()=>{replay=Number(replayRange.value);restart(true);});
    delay.addEventListener('change',()=>{replay=0;try{localStorage.setItem(prefs,delay.value);}catch(e){};status.textContent='Resynchronising…';restart(true);});
    pause.addEventListener('click',()=>{paused=!paused;pause.textContent=paused?'Resume':'Pause';pause.setAttribute('aria-pressed',String(paused));status.textContent=paused?'Paused':'Reconnecting…';restart(false);});
    document.addEventListener('visibilitychange',()=>restart(false));
    root.querySelectorAll('[data-tab]').forEach(button=>button.addEventListener('click',()=>{tab=button.dataset.tab;root.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));if(state)renderMatch();else renderNoData();if(tab==='ratings'&&!paused&&!replay)restart(false);}));
    const form=root.querySelector('form.sbt-compose');
    if(form)form.addEventListener('submit',async e=>{e.preventDefault();const button=form.querySelector('button[type=submit]'),field=form.querySelector('textarea'),reply=get('reply-status');if(replay||button.disabled||!field.value.trim())return;button.disabled=true;reply.textContent='Sending…';
      try{if(demoProvider){reply.textContent='Demo only — no post sent.';return;}const res=await xfPost(form);
        if(res.type==='opaqueredirect'){reply.textContent='Submission redirected; check the thread before retrying.';return;}
        const json=await res.json();if(res.ok&&(json.status==='ok'||json.redirect)&&!json.errors){field.value='';reply.textContent='Submitted. It will appear after your delay if approved.';if(!paused)restart(false);}else{reply.textContent='Reply not confirmed. Use the normal thread if a CAPTCHA or validation step is required.';}
      }catch(e){reply.textContent='Reply status unknown. Check the thread before retrying.';}finally{button.disabled=false;}
    });
    restart(true);
  }
  window.SbtMatchday={mount};
  function init(){document.querySelectorAll('[data-sbt-matchday="1"]').forEach(r=>mount(r));}
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
