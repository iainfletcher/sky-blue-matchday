/* Sky Blue Player Ratings: the panel at the top of a Player Ratings thread.
   Reads the ballots the add-on parsed from this thread (sbt-ratings/summary) and posts yours as an
   ordinary reply in the bot's own layout through XenForo's threads/add-reply. */
(function () {
  'use strict';
  const csrf = () => (window.XF && XF.config && XF.config.csrf) || document.documentElement.getAttribute('data-csrf') || '';
  const xhrHeaders = {'X-Requested-With':'XMLHttpRequest','Accept':'application/json'};
  const el = (tag, cls, text) => { const e=document.createElement(tag); if(cls) e.className=cls; if(text!=null) e.textContent=text; return e; };
  const plural = (n, word) => `${n} ${word}${n===1?'':'s'}`;
  const link = (text, url) => { const a=el('a','',text); a.href=url; return a; };

  /** The ballot as the bot lays it out; mirrors Ballot::format in PHP (tests check both). */
  function ballotText(players, d) {
    const start=[], subs=[];
    for (const p of players) {
      const n=d.scores[p.key];
      if (!Number.isInteger(n) || n<1 || n>10) continue;
      (p.sub?subs:start).push(`${p.name}${p.sub&&p.on?` (on ${p.on})`:''}: ${n}/10`);
    }
    const parts=[];
    if (start.length) parts.push('Starting XI\n'+start.join('\n'));
    if (subs.length) parts.push('Subs\n'+subs.join('\n'));
    const m=players.find(p=>p.key===d.motm); if (m) parts.push('Man of the match: '+m.name);
    const c=d.comment.replace(/\[/g,'(').replace(/\]/g,')').trim(); if (c) parts.push(c);   // no BB code smuggled in
    return parts.join('\n\n');
  }

  function mount(root, demo) {
    if (root.dataset.mounted) return; root.dataset.mounted='1';
    const body=root.querySelector('[data-role="body"]');
    let data=null, draft=null;

    async function load() {
      try {
        if (demo) data=await demo.summary();
        else {
          // XenForo 2.3 rejects any _xfResponseType=json request without _xfToken (HTTP 400), GETs included.
          // The token is read fresh each time: XF.KeepAlive replaces it on long-open pages.
          const u=new URL(root.dataset.summary, location.href); u.search+=(u.search?'&':'?')+new URLSearchParams({_xfResponseType:'json',_xfToken:csrf()});
          const res=await fetch(u,{credentials:'same-origin',cache:'no-store',headers:xhrHeaders});
          if (res.status===400) { body.textContent='Your session has expired. Refresh the page to see the ratings.'; return; }
          if (!res.ok) throw Error('summary');
          data=(await res.json()).ratings;
        }
        render();
      } catch (e) { body.textContent='The ratings could not be loaded. Ballots posted in this thread still count.'; }
    }

    function render() {
      body.replaceChildren();
      const r=data;
      if (!r || r.status!=='open') { body.append(el('p','sbt-muted','This thread isn\'t in the usual ratings format, so the add-on can\'t read it. Post your ratings as a normal reply.')); return; }
      if (!draft) { draft={scores:{},motm:null,comment:''};
        // Start from the ballot you already posted, so posting again only changes what you change.
        for (const p of r.players) { if (p.mine!=null) draft.scores[p.key]=p.mine; if (p.myMotm) draft.motm=p.key; } }
      const rated=r.players.some(p=>p.mine!=null)||r.players.some(p=>p.myMotm);
      const details=el('details','sbt-rt-details'); details.open=!rated;
      const top=r.players.filter(p=>p.average!=null).sort((a,b)=>b.average-a.average||b.count-a.count)[0];
      const summary=el('summary','',plural(r.ballots,'ballot')+' counted'+(top?` · top: ${top.name} ${top.average.toFixed(1)}`:'')+(rated?' · you\'ve rated':''));
      details.append(summary);
      const head=el('p','sbt-muted','Averages of the ratings posted in this thread, typed or sent from here. A member\'s latest score for each player counts; whole numbers only. ');
      head.append(link('Season report',r.reportUrl));
      details.append(head);
      for (const p of r.players) {
        const row=el('div','sbt-rating'), info=el('div');
        info.append(el('strong','',p.name+(p.sub&&p.on?` (on ${p.on})`:'')),
          el('div','sbt-muted',p.average==null?'Not rated yet':p.average.toFixed(1)+' / 10 · '+plural(p.count,'rating')+(p.mine!=null?` · you: ${p.mine}`:'')));
        if (p.motm) info.append(el('div','sbt-muted',plural(p.motm,'MOTM vote')+(p.myMotm?' (incl. yours)':'')));
        const st=p.stats;
        if (st) { const bits=st.minutes!=null?[`${st.minutes}′`]:[]; if (st.goals) bits.push(plural(st.goals,'goal')); if (st.assists) bits.push(plural(st.assists,'assist'));
          // A nudge, not blind voting: the provider's rating is held back until you've posted a ballot.
          if (st.rating!=null) bits.push(r.canPost&&!rated?'stats rating shown after you rate':'Stats rating '+st.rating.toFixed(1));
          if (bits.length) info.append(el('div','sbt-muted sbt-rating-stats',bits.join(' · '))); }
        row.append(info);
        if (r.canPost) {
          const select=el('select','input'); select.setAttribute('aria-label','Rating for '+p.name);
          const none=el('option','','–'); none.value=''; select.append(none);
          for (let i=1;i<=10;i++) { const o=el('option','',String(i)); o.value=i; select.append(o); }
          select.value=draft.scores[p.key]==null?'':String(draft.scores[p.key]);
          select.addEventListener('change',()=>{ if (select.value) draft.scores[p.key]=Number(select.value); else delete draft.scores[p.key]; });
          const motm=el('label','sbt-motm'), radio=el('input'); radio.type='radio'; radio.name='sbt-motm-'+r.threadId; radio.checked=draft.motm===p.key;
          radio.addEventListener('change',()=>{ if (radio.checked) draft.motm=p.key; }); motm.append(radio,' MOTM');
          row.append(select,motm);
        }
        details.append(row);
      }
      if (r.canPost) {
        const box=el('div','sbt-ballot'), comment=el('textarea','input'); comment.rows=2; comment.maxLength=1000; comment.placeholder='Comment (optional)'; comment.value=draft.comment; comment.setAttribute('aria-label','Comment with your ratings');
        comment.addEventListener('input',()=>{ draft.comment=comment.value; });
        const send=el('button','button button--primary',rated?'Post updated ratings':'Post my ratings'); send.type='button';
        const note=el('div','sbt-muted'); note.setAttribute('aria-live','polite');
        if (r.myPostUrl) { note.append('Your ballot is ',link('this post',r.myPostUrl),'. Posting again adds a new reply, and its scores replace the old ones.'); }
        else note.textContent='Posts a reply to this thread under your name, laid out like the list above. Skip players you didn\'t see.';
        send.addEventListener('click',()=>post(send,note));
        box.append(comment,send,note); details.append(box);
      }
      body.append(details);
    }

    async function post(button, note) {
      const r=data; if (!r || !r.canPost || !draft) return;
      if (!Object.keys(draft.scores).length && !draft.motm) { note.textContent='Rate at least one player or pick a man of the match.'; return; }
      const text=ballotText(r.players,draft);
      button.disabled=true; note.textContent='Posting…';
      try {
        if (demo) { await demo.post(text,draft); draft=null; await load(); return; }
        const fd=new FormData(); fd.set('message',text); fd.set('_xfResponseType','json'); fd.set('_xfToken',csrf());
        const res=await fetch(r.replyUrl,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual',headers:xhrHeaders,cache:'no-store'});
        if (res.type==='opaqueredirect') { note.textContent='Submission redirected; check the thread before retrying.'; return; }
        const json=await res.json();
        if (res.ok && (json.status==='ok'||json.redirect) && !json.errors) { note.textContent='Posted.'; location.href=json.redirect||location.href; }
        else note.textContent='Not posted: '+((json.errors&&Object.values(json.errors).join(' '))||'the forum refused it')+'. You can reply in the thread instead.';
      } catch (e) { note.textContent='Post status unknown. Check the thread before retrying.'; }
      finally { button.disabled=false; }
    }

    load();
  }
  window.SbtRatings={mount, ballotText};
  function init(){ document.querySelectorAll('[data-sbt-ratings="1"]').forEach(r=>mount(r)); }
  if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',init); else init();
})();
