(function () {
  'use strict';
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
  const minute = (m, e) => m == null ? '' : `${m}${e ? '+' + e : ''}′`;
  const show = (v) => v == null ? '—' : String(v);
  const clock = (t) => new Date(t*1000).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit',second:'2-digit'});
  const statuses = {NS:'Not started',TBD:'Kick-off TBC','1H':'First half',HT:'Half-time','2H':'Second half',ET:'Extra time',BT:'Break',P:'Penalties',FT:'Full-time',AET:'After extra time',PEN:'After penalties',PST:'Postponed',CANC:'Cancelled',SUSP:'Suspended',INT:'Interrupted',ABD:'Abandoned'};
  const prefs = 'sbt-matchday-delay';
  function urlWith(base, params) { const u = new URL(base, location.href); u.search += (u.search ? '&' : '?') + new URLSearchParams(params).toString(); return u; }
  function mount(root, demoProvider) {
    if(root.dataset.mounted) return; root.dataset.mounted='1';
    const get = r => root.querySelector(`[data-role="${r}"]`);
    const delay = get('delay'), pause = get('pause'), score = get('score'), details = get('details'), messages = get('messages'), status = get('status');
    try { const saved = localStorage.getItem(prefs); if ([...delay.options].some(o=>o.value===saved)) delay.value=saved; } catch(e) {}
    let generation=0, timer=null, abort=null, paused=false, state=null, tab='lineups', selectedTeam=null, lastPosts='', lastSnapshot=null, lastFixture=null;
    function blank() { state=null; lastPosts=''; lastSnapshot=null; messages.replaceChildren(); score.textContent='Waiting for delayed match data…'; details.textContent='Waiting for your selected delay…'; }
    function renderMatch() {
      if(!state) return;
      const {home,away}=state.teams;
      const line=el('div','sbt-scoreline'); line.append(el('span','',home.name),el('strong','',`${show(home.score)} – ${show(away.score)}`),el('span','',away.name));
      score.replaceChildren(line,el('div','sbt-match-clock',`${statuses[state.status] || state.status} ${minute(state.minute,state.extra)}`));
      details.replaceChildren();
      if(tab==='events') {
        if(!state.events.length) details.append(el('p','sbt-muted','No match events available.'));
        [...state.events].reverse().forEach(e=>{const item=el('div','sbt-event'), info=el('div'); info.append(el('strong','',`${e.type==='subst'?'Substitution':e.detail || e.type} · ${e.team}`),el('div','',e.type==='subst'?`${e.other || '?'} on · ${e.player || '?'} off`:[e.player,e.other].filter(Boolean).join(' · '))); item.append(el('strong','',minute(e.minute,e.extra)),info); details.append(item);});
      } else if(tab==='stats') {
        if(!Object.keys(state.stats).length) details.append(el('p','sbt-muted','No statistics available for this fixture yet.'));
        Object.entries(state.stats).forEach(([name,values])=>{const a=values[home.id],b=values[away.id], stat=el('div','sbt-stat'),label=el('div','sbt-stat-label');label.append(el('strong','',show(a)),el('span','',name),el('strong','',show(b)));stat.append(label); const x=parseFloat(a),y=parseFloat(b);if(Number.isFinite(x)&&Number.isFinite(y)&&x>=0&&y>=0&&x+y>0){const track=el('div','sbt-stat-track'),l=el('span'),r=el('span');l.style.flex=String(x);r.style.flex=String(y);track.append(l,r);stat.append(track);}details.append(stat);});
      } else {
        const pick=el('select','input sbt-team-pick');pick.setAttribute('aria-label','Select team line-up');[home,away].forEach(t=>{const o=el('option','',t.name);o.value=t.id;pick.append(o);});
        if(![home.id,away.id].includes(selectedTeam)) selectedTeam=home.name.toLowerCase().includes('coventry')?home.id:away.name.toLowerCase().includes('coventry')?away.id:home.id;
        pick.value=selectedTeam;pick.addEventListener('change',()=>{selectedTeam=Number(pick.value);renderMatch();});details.append(pick);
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
      posts.forEach(p=>{const row=el('article','sbt-post'),head=el('div','sbt-post-head');head.append(el('strong','',p.author),el('time','sbt-muted',clock(p.time)));row.append(head,el('div','sbt-post-text',p.text));messages.append(row);});
      if(!posts.length) messages.append(el('p','sbt-muted','No eligible posts yet.'));
      messages.scrollTop=follow?messages.scrollHeight:oldTop;
    }
    async function tick() {
      if(paused || document.hidden) return;
      const epoch=generation, requested=Number(delay.value); abort=new AbortController();
      try {
        let data;
        if(demoProvider) data=await demoProvider(requested);
        else {const res=await fetch(urlWith(root.dataset.feed,{delay:requested,_xfResponseType:'json'}),{credentials:'same-origin',cache:'no-store',signal:abort.signal});if(!res.ok)throw Error('feed');data=(await res.json()).matchday;}
        if(epoch!==generation || paused || !data || Number(data.delay)!==requested || Number(data.threadId)!==Number(root.dataset.thread)) return;
        if(lastFixture!==null && lastFixture!==data.fixtureId) blank();lastFixture=data.fixtureId;
        if(data.snapshot && data.snapshot.observedAt<=data.cutoff) { if(lastSnapshot!==data.snapshot.observedAt){state=data.snapshot.state;lastSnapshot=data.snapshot.observedAt;renderMatch();} }
        else {state=null;lastSnapshot=null;score.textContent='Waiting for delayed match data…';details.textContent='No eligible provider snapshot yet.';}
        renderPosts(data.posts.filter(p=>p.time<=data.cutoff));
        const age=data.snapshot?Math.max(0,data.cutoff-data.snapshot.observedAt):null;
        status.textContent=(requested?`${requested}s delayed`:'Live')+(age!==null&&age>180?' · match data may be stale':'')+' · '+clock(data.cutoff);
      } catch(e) { if(epoch===generation && !paused && e.name!=='AbortError')status.textContent='Connection lost · retrying'; }
      finally { if(epoch===generation&&!paused&&!document.hidden)timer=setTimeout(tick,5000); }
    }
    function restart(clear) {generation++;clearTimeout(timer);if(abort)abort.abort();if(clear)blank();if(!paused&&!document.hidden)tick();}
    delay.addEventListener('change',()=>{try{localStorage.setItem(prefs,delay.value);}catch(e){};status.textContent='Resynchronising…';restart(true);});
    pause.addEventListener('click',()=>{paused=!paused;pause.textContent=paused?'Resume':'Pause';pause.setAttribute('aria-pressed',String(paused));status.textContent=paused?'Paused':'Reconnecting…';restart(false);});
    document.addEventListener('visibilitychange',()=>restart(false));
    root.querySelectorAll('[data-tab]').forEach(button=>button.addEventListener('click',()=>{tab=button.dataset.tab;root.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));renderMatch();}));
    const form=root.querySelector('form.sbt-compose');
    if(form)form.addEventListener('submit',async e=>{e.preventDefault();const button=form.querySelector('button[type=submit]'),field=form.querySelector('textarea'),reply=get('reply-status');if(button.disabled||!field.value.trim())return;button.disabled=true;reply.textContent='Sending…';
      try{if(demoProvider){reply.textContent='Demo only — no post sent.';return;}const fd=new FormData(form);fd.set('_xfResponseType','json');const res=await fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual',headers:{'X-Requested-With':'XMLHttpRequest'},cache:'no-store'});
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
