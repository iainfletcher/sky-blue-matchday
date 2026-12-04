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
  // Players tab columns: [field, header, tooltip, optional formatter]. Counts come from the provider's per-player stats.
  const playerCols = [['minutes','Min','Minutes played'],['rating','Rtg','API-Football match rating, updated during the match',p=>p.rating==null?'—':p.rating.toFixed(1)],['goals','G','Goals'],['assists','A','Assists'],['shots','Sh','Shots (on target)',p=>pair(p.shots,p.shotsOn,' ')],['keyPasses','KP','Key passes'],['passes','Pas','Passes (accurate)',p=>pair(p.passes,p.passesAccurate,' ')],['tackles','Tkl','Tackles'],['interceptions','Int','Interceptions'],['duelsWon','Duel','Duels won / contested',p=>pair(p.duelsWon,p.duels,'/')],['dribblesWon','Drb','Dribbles completed / attempted',p=>pair(p.dribblesWon,p.dribbles,'/')],['foulsCommitted','Fls','Fouls committed'],['saves','Sv','Saves']];
  const clock = (t) => new Date(t*1000).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit',second:'2-digit'});
  const statuses = {NS:'Not started',TBD:'Kick-off TBC','1H':'First half',HT:'Half-time','2H':'Second half',ET:'Extra time',BT:'Break',P:'Penalties',FT:'Full-time',AET:'After extra time',PEN:'After penalties',PST:'Postponed',CANC:'Cancelled',SUSP:'Suspended',INT:'Interrupted',ABD:'Abandoned'};
  const terminalStatuses = new Set(['FT','AET','PEN']);
  const posRank = {G:1,D:2,M:3,F:4};
  const prefs = 'sbt-matchday-delay';
  // XF 2.3 rejects any _xfResponseType=json request without a valid _xfToken,
  // GET included ("Security error occurred", HTTP 400). XF.KeepAlive refreshes
  // XF.config.csrf on long-open pages, so read it fresh for every request.
  const csrf = () => (window.XF && XF.config && XF.config.csrf) || document.documentElement.getAttribute('data-csrf') || '';
  const xhrHeaders = {'X-Requested-With':'XMLHttpRequest','Accept':'application/json'};
  function xfPost(form, extra) { const fd=new FormData(form); Object.entries(extra||{}).forEach(([k,v])=>fd.set(k,String(v))); fd.set('_xfResponseType','json'); const t=csrf(); if(t) fd.set('_xfToken',t); return fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual',headers:xhrHeaders,cache:'no-store'}); }
  function urlWith(base, params) { const u = new URL(base, location.href); u.search += (u.search ? '&' : '?') + new URLSearchParams(params).toString(); return u; }
  function eventLabel(e) {
    const type = String(e.type || '').toLowerCase();
    if (type === 'subst') return 'Substitution';
    const d = String(e.detail || '').trim();
    if (type === 'goal' && (!d || d.toLowerCase() === 'normal goal')) return 'Goal';
    return d || e.type || 'Event';
  }
  function eventSummary(e) {
    const type = String(e.type || '').toLowerCase();
    if (type === 'subst') return `${e.other || '?'} on · ${e.player || '?'} off`;
    return [e.player, e.other].filter(Boolean).join(' · ');
  }
  function markerKind(e) {
    const type = String(e.type || '').toLowerCase();
    if (type === 'goal') return 'goal';
    if (type === 'card') return String(e.detail || '').toLowerCase().includes('red') ? 'red' : 'card';
    if (type === 'subst') return 'subst';
    if (type === 'var') return 'var';
    return '';
  }
  function xfErrorText(errors) {
    if (!errors) return '';
    if (Array.isArray(errors)) return errors.map(x => typeof x === 'string' ? x : (x && x.message ? String(x.message) : '')).filter(Boolean).join(' ');
    if (typeof errors === 'object') return Object.values(errors).map(v => String(v)).filter(Boolean).join(' ');
    return String(errors);
  }
  function groupPitchRows(players) {
    const hasGrid = players.some(p => p.grid && /^\d+:\d+$/.test(String(p.grid).trim()));
    if (hasGrid) {
      const rows = new Map();
      players.forEach(p => {
        const parts = String(p.grid || '').split(':');
        const row = Number(parts[0]) || 99;
        const col = Number(parts[1]) || 99;
        if (!rows.has(row)) rows.set(row, []);
        rows.get(row).push({p, col});
      });
      return [...rows.entries()].sort((a, b) => b[0] - a[0]).map(([, list]) => list.sort((a, b) => a.col - b.col).map(x => x.p));
    }
    const hasPos = players.some(p => posRank[String(p.pos || '').toUpperCase()]);
    if (hasPos) {
      const rows = new Map();
      players.forEach(p => {
        const rank = posRank[String(p.pos || '').toUpperCase()] || 5;
        if (!rows.has(rank)) rows.set(rank, []);
        rows.get(rank).push(p);
      });
      return [...rows.entries()].sort((a, b) => b[0] - a[0]).map(([, list]) => list);
    }
    const rows = [];
    for (let i = 0; i < players.length; i += 4) rows.push(players.slice(i, i + 4));
    return rows;
  }

  function mount(root, demoProvider) {
    if(root.dataset.mounted) return; root.dataset.mounted='1';
    const get = r => root.querySelector(`[data-role="${r}"]`);
    const delay = get('delay'), pause = get('pause'), score = get('score'), details = get('details'), messages = get('messages'), status = get('status');
    const modePill = get('mode-pill'), miniScore = get('mini-score'), jumpLatest = get('jump-latest'), announce = get('announce');
    try { const saved = localStorage.getItem(prefs); if ([...delay.options].some(o=>o.value===saved)) delay.value=saved; } catch(e) {}
    let generation=0, timer=null, wakeTimer=null, failures=0, csrfRetried=false, stopped=false, abort=null, paused=false, state=null, tab='lineups', selectedTeam=null;
    let lastPostsHash='', cachedPosts=[], lastSnapshot=null, lastSnapshotObj=null, lastFixture=null, replay=0, replayStart=0, replayEnd=0, pollMs=5000, playerSort={key:'rating',dir:-1}, lastAnnounce='';
    const replayToggle=get('replay-toggle'), replayRange=get('replay-range'), replayControls=get('replay-controls'), replayLabel=get('replay-label');
    const composer=root.querySelector('form.sbt-compose'), ratingsLink=get('ratings-link');
    const postNodes=new Map();

    function say(text) {
      if (!announce || !text || text === lastAnnounce) return;
      lastAnnounce = text;
      announce.textContent = text;
    }
    function syncModePill() {
      if (!modePill) return;
      const d = Number(delay.value);
      let label = 'Live', cls = 'sbt-mode-pill sbt-mode-pill--live';
      if (replay) { label = 'Replay'; cls = 'sbt-mode-pill sbt-mode-pill--replay'; }
      else if (paused) { label = 'Paused'; cls = 'sbt-mode-pill sbt-mode-pill--paused'; }
      else if (d > 0) { label = `${d}s delay`; cls = 'sbt-mode-pill sbt-mode-pill--delayed'; }
      modePill.textContent = label;
      modePill.className = cls;
    }
    function setMiniScore(text) {
      if (miniScore) miniScore.textContent = text;
    }
    function setChatOnly(on) {
      root.classList.toggle('sbt-md--chat-only', !!on);
    }
    function syncNudgeButtons() {
      const idx = delay.selectedIndex;
      root.querySelectorAll('[data-delay-nudge]').forEach(btn => {
        const dir = Number(btn.dataset.delayNudge);
        btn.disabled = stopped || (dir < 0 ? idx <= 0 : idx >= delay.options.length - 1);
      });
    }
    function blank() {
      if(ratingsLink) ratingsLink.hidden=true;
      if(jumpLatest) jumpLatest.hidden=true;
      state=null; lastPostsHash=''; cachedPosts=[]; lastSnapshot=null; lastSnapshotObj=null;
      postNodes.clear();
      messages.replaceChildren();
      score.textContent='Waiting for delayed match data…';
      details.textContent='Waiting for your selected delay…';
      setMiniScore('Waiting for match data…');
      syncModePill();
      syncNudgeButtons();
    }
    function renderMatch() {
      if(!state) return;
      const {home,away}=state.teams;
      const clockText = `${statuses[state.status] || state.status} ${minute(state.minute,state.extra)}`.trim();
      const line=el('div','sbt-scoreline'); line.append(el('span','',home.name),el('strong','',`${show(home.score)} – ${show(away.score)}`),el('span','',away.name));
      score.replaceChildren(line,el('div','sbt-match-clock',clockText));
      setMiniScore(`${home.name} ${show(home.score)}–${show(away.score)} ${away.name} · ${minute(state.minute,state.extra) || statuses[state.status] || state.status}`);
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
      } else if(tab==='events') {
        if(!state.events.length) details.append(el('p','sbt-muted','No match events available.'));
        [...state.events].reverse().forEach(e=>{const item=el('div','sbt-event'), info=el('div'); info.append(el('strong','',`${eventLabel(e)} · ${e.team}`),el('div','',eventSummary(e))); item.append(el('strong','',minute(e.minute,e.extra)),info); details.append(item);});
      } else if(tab==='stats') {
        if(!statRows(state.stats,home.id,away.id).length) details.append(el('p','sbt-muted','No statistics available for this fixture yet.'));
        statRows(state.stats,home.id,away.id).forEach(([name,values])=>{const a=values[home.id],b=values[away.id], stat=el('div','sbt-stat'),label=el('div','sbt-stat-label');label.append(el('strong','',show(a)),el('span','',name),el('strong','',show(b)));stat.append(label); const x=parseFloat(a),y=parseFloat(b);if(Number.isFinite(x)&&Number.isFinite(y)&&x>=0&&y>=0&&x+y>0){const track=el('div','sbt-stat-track'),l=el('span'),r=el('span');l.style.flex=String(x);r.style.flex=String(y);track.append(l,r);stat.append(track);}details.append(stat);});
      } else {
        teamTabs('Team line-ups');
        const l=state.lineups[selectedTeam];if(!l){details.append(el('p','sbt-muted','Line-up not available yet.'));return;}
        details.append(el('div','sbt-muted',`Starting formation ${l.formation || 'unknown'} · ${l.active.length} listed on pitch${l.uncertain?' · incomplete substitution data':''}`));
        const pitch=el('div', selectedTeam===away.id ? 'sbt-pitch sbt-pitch--away' : 'sbt-pitch');
        groupPitchRows(l.active).forEach(players=>{
          const r=el('div','sbt-pitch-row');
          players.forEach(p=>{
            const cell=el('div','sbt-player'),shirt=el('div','sbt-shirt',show(p.number)),name=el('div','',p.name);
            if(p.yellow)name.append(el('span','sbt-card','YC'));
            if(p.sub)name.append(el('span','sbt-player-sub',' ↑'));
            cell.append(shirt,name);r.append(cell);
          });
          pitch.append(r);
        });
        details.append(pitch);
        [['Remaining bench',l.bench],['Substituted off',l.off],['Dismissed',l.dismissed]].forEach(([title,players])=>{if(players.length){details.append(el('strong','',title),el('p','sbt-muted',players.map(p=>p.name).join(' · ')));}});
      }
    }

    function buildPostNode(p) {
      const cls = p.marker ? ('sbt-post sbt-marker' + (p.kind ? ' sbt-marker--' + p.kind : '')) : 'sbt-post';
      const row = el('article', cls);
      row.dataset.postKey = String(p.id);
      const head = el('div', 'sbt-post-head');
      head.append(el('strong', '', p.author), el('time', 'sbt-muted', clock(p.time)));
      row.append(head, el('div', 'sbt-post-text', p.text));
      return row;
    }
    function updatePostNode(node, p) {
      const cls = p.marker ? ('sbt-post sbt-marker' + (p.kind ? ' sbt-marker--' + p.kind : '')) : 'sbt-post';
      if (node.className !== cls) node.className = cls;
      const authorEl = node.querySelector('.sbt-post-head strong');
      const timeEl = node.querySelector('.sbt-post-head time');
      const textEl = node.querySelector('.sbt-post-text');
      const formattedTime = clock(p.time);
      if (authorEl && authorEl.textContent !== p.author) authorEl.textContent = p.author;
      if (timeEl && timeEl.textContent !== formattedTime) timeEl.textContent = formattedTime;
      if (textEl && textEl.textContent !== p.text) textEl.textContent = p.text;
    }
    function isNearBottom() {
      return messages.scrollHeight - messages.scrollTop - messages.clientHeight < 60;
    }
    function renderPosts(posts) {
      const hadPosts = postNodes.size > 0;
      const follow = !hadPosts || isNearBottom();
      const prevHeight = messages.scrollHeight;
      const prevTop = messages.scrollTop;

      if (!posts.length) {
        postNodes.clear();
        messages.replaceChildren(el('p', 'sbt-muted', 'No eligible posts yet.'));
        if (jumpLatest) jumpLatest.hidden = true;
        return;
      }

      // Remove empty-state placeholder if present.
      const placeholder = messages.querySelector(':scope > p.sbt-muted');
      if (placeholder) placeholder.remove();

      const nextKeys = new Set(posts.map(p => String(p.id)));
      let addedCount = 0;
      for (const [k, node] of postNodes.entries()) {
        if (!nextKeys.has(k)) {
          node.remove();
          postNodes.delete(k);
        }
      }

      // Reconcile order in-place so existing DOM nodes & text selections survive unchanged.
      let cursor = messages.firstElementChild;
      for (const p of posts) {
        const key = String(p.id);
        let node = postNodes.get(key);
        if (node) {
          updatePostNode(node, p);
        } else {
          node = buildPostNode(p);
          postNodes.set(key, node);
          if (hadPosts) addedCount++;
        }
        if (node === cursor) {
          cursor = cursor.nextElementSibling;
        } else {
          messages.insertBefore(node, cursor);
        }
      }

      if (follow) {
        messages.scrollTop = messages.scrollHeight;
        if (jumpLatest) jumpLatest.hidden = true;
      } else {
        // Anchor viewport when items are removed/inserted above, otherwise preserve scrollTop.
        const delta = messages.scrollHeight - prevHeight;
        messages.scrollTop = prevTop < 40 && delta < 0 ? Math.max(0, prevTop + delta) : prevTop;
        if (addedCount > 0 && jumpLatest) jumpLatest.hidden = false;
      }
    }

    function mergeEvents(data, activePosts, activeSnapshot) {
      const posts = activePosts.filter(p => p.time <= data.cutoff);
      const floor = posts.length >= 40 ? posts[0].time : 0;
      const markers = (activeSnapshot?.state?.events || []).filter(e => ['goal','card','subst','var'].includes(String(e.type).toLowerCase())).map((e, i) => ({
        id: 'event-' + i,
        marker: true,
        kind: markerKind(e),
        author: 'Match event · ' + minute(e.minute, e.extra),
        time: e.observedAt ?? activeSnapshot.observedAt,
        text: `${eventLabel(e)} · ${eventSummary(e)} · ${e.team}`
      })).filter(e => e.time <= data.cutoff && e.time >= floor);
      return posts.concat(markers).sort((a, b) => a.time - b.time);
    }

    function updateReplay(data) {
      if (!data.snapshotUnchanged || (replayStart === 0 && replayEnd === 0)) {
        replayStart = Number(data.replayStart ?? data.cutoff);
        replayEnd = Number(data.replayEnd ?? data.cutoff);
      } else if (!replay) {
        // Unchanged non-terminal snapshots still allow chat replay up to the current cutoff.
        replayEnd = Number(data.replayEnd ?? data.cutoff);
      }
      if(replay){replay=Number(data.replay)||Math.min(replay,replayEnd);replayRange.min=String(replayStart);replayRange.max=String(replayEnd);replayRange.value=String(replay);replayLabel.textContent=new Date(replay*1000).toLocaleString();}
      replayToggle.disabled = stopped || replayEnd <= replayStart;
      replayControls.hidden = !replay;
      if(composer) composer.hidden = !!replay;
      replayToggle.textContent = replay ? 'Return to live' : 'Replay';
      replayToggle.setAttribute('aria-pressed', String(!!replay));
    }

    function syncReplyAvailability(data) {
      if (!composer || data.canReply !== false) return;
      const field = composer.querySelector('textarea');
      const button = composer.querySelector('button[type=submit]');
      const reply = get('reply-status');
      if (field) field.disabled = true;
      if (button) button.disabled = true;
      if (reply && !reply.textContent) reply.textContent = 'Replies are closed for this thread.';
    }

    function stopPolling(msg) {
      stopped = true;
      blank();
      if(composer) composer.hidden=true;
      clearTimeout(timer);
      clearTimeout(wakeTimer);
      status.textContent = msg;
      say(msg);
      if (pause) pause.disabled = true;
      if (delay) delay.disabled = true;
      if (replayToggle) replayToggle.disabled = true;
      syncNudgeButtons();
    }

    async function tick() {
      if(paused || stopped || document.hidden) return;
      const epoch=generation, requested=Number(delay.value); abort=new AbortController();
      let scheduleOverrideMs = null;
      try {
        let data;
        if(demoProvider) data=await demoProvider(requested,replay);
        else {
          const isTerminal = !!(state && terminalStatuses.has(state.status));
          const params = {delay:requested, replay, _xfResponseType:'json', _xfToken:csrf()};
          if (!replay && lastSnapshot && !isTerminal) {
            params.snap_at = lastSnapshot;
            params.snap_fixture = lastFixture;
          }
          if (!replay && lastPostsHash) params.posts_hash = lastPostsHash;
          const res=await fetch(urlWith(root.dataset.feed, params),{credentials:'same-origin',cache:'no-store',headers:xhrHeaders,signal:abort.signal});
          // 403/404: the centre was switched off or this thread no longer qualifies. Stop instead of polling for ever.
          if(res.status===403||res.status===404){if(epoch===generation)stopPolling('Match centre closed · open the normal thread');return;}
          // 400 is usually an expired CSRF token after sleep: retry once after a short beat so XF.KeepAlive can refresh it.
          if(res.status===400){
            if(epoch===generation){
              if(!csrfRetried){csrfRetried=true;scheduleOverrideMs=1500;status.textContent='Refreshing session…';return;}
              stopPolling('Session expired · refresh the page');
            }
            return;
          }
          if(!res.ok)throw Error('feed');data=(await res.json()).matchday;
        }
        failures=0; csrfRetried=false;
        if(epoch!==generation || paused || stopped || !data || Number(data.delay)!==requested || Number(data.threadId)!==Number(root.dataset.thread)) return;
        if(lastFixture!==null && lastFixture!==data.fixtureId) {
          // Chat belongs to the thread, not the fixture; retain its authorized window.
          state=null; lastSnapshot=null; lastSnapshotObj=null;
          replayStart=0; replayEnd=0;
          if(ratingsLink){ratingsLink.hidden=true;ratingsLink.querySelector('a').removeAttribute('href');}
        }
        lastFixture=data.fixtureId;
        if(Number(data.pollMs) > 0) pollMs = Number(data.pollMs);
        updateReplay(data);
        syncReplyAvailability(data);

        const chatOnly = data.dataEnabled === false;
        setChatOnly(chatOnly);
        if (data.snapshotUnchanged && lastSnapshotObj) {
          // Snapshot unchanged on server: keep existing state without re-rendering.
        } else if (data.snapshot && data.snapshot.observedAt <= data.cutoff) {
          lastSnapshotObj = data.snapshot;
          if (lastSnapshot !== data.snapshot.observedAt) {
            state = data.snapshot.state;
            lastSnapshot = data.snapshot.observedAt;
            renderMatch();
          }
        } else {
          state = null; lastSnapshot = null; lastSnapshotObj = null;
          const unmatched = data.dataStatus === 'unmatched';
          score.textContent = chatOnly ? (unmatched ? 'Waiting for fixture match…' : 'Chat-only mode') : 'Waiting for delayed match data…';
          details.textContent = chatOnly ? (unmatched ? 'Live discussion is open while the match fixture is matched.' : 'Live discussion is available without a football data subscription.') : 'No eligible provider snapshot yet.';
          setMiniScore(chatOnly ? 'Live chat' : 'Waiting for match data…');
        }

        // After full-time at your delay, link to the forum's Player Ratings thread.
        const over = !lastSnapshotObj || terminalStatuses.has(lastSnapshotObj.state.status);
        if (ratingsLink) {
          ratingsLink.hidden = !(data.ratingsUrl && !replay && over);
          if (!ratingsLink.hidden) ratingsLink.querySelector('a').href = data.ratingsUrl;
          else ratingsLink.querySelector('a').removeAttribute('href');
        }

        if (!data.postsUnchanged || !lastPostsHash || data.postsHash !== lastPostsHash) {
          cachedPosts = Array.isArray(data.posts) ? data.posts : [];
        }
        if (typeof data.postsHash === 'string') {
          lastPostsHash = data.postsHash;
        }
        renderPosts(mergeEvents(data, cachedPosts, lastSnapshotObj));

        const age = lastSnapshotObj ? Math.max(0, data.cutoff - lastSnapshotObj.observedAt) : null;
        status.textContent = (replay ? 'Replay · ' : '') + (requested ? `${requested}s delayed` : 'Live') + (age !== null && age > 180 ? ' · match data may be stale' : '') + ' · ' + clock(data.cutoff);
        syncModePill();
        syncNudgeButtons();
      } catch(e) {
        if(epoch===generation && !paused && !stopped && e.name!=='AbortError'){
          failures++;
          status.textContent='Connection lost · retrying';
          say('Connection lost, retrying.');
        }
      }
      // In replay mode, the viewed instant is fixed until the user scrubs or exits replay — no idle polling.
      finally {
        if(epoch===generation && !paused && !stopped && !document.hidden && (!replay || scheduleOverrideMs !== null)) {
          let waitMs = scheduleOverrideMs !== null ? scheduleOverrideMs : Math.min(60000, pollMs * 2 ** Math.min(failures, 4));
          if (scheduleOverrideMs === null && failures === 0) {
            // +/-15% jitter avoids synchronized viewer spikes on busy matchdays.
            waitMs = Math.round(waitMs * (0.85 + Math.random() * 0.3));
          }
          timer = setTimeout(tick, waitMs);
        }
      }
    }

    function restart(clear) {
      if(stopped) return;
      generation++;
      clearTimeout(timer);
      clearTimeout(wakeTimer);
      if(abort) abort.abort();
      if(clear) blank();
      syncModePill();
      syncNudgeButtons();
      if(!paused && !document.hidden) tick();
    }

    if (jumpLatest) {
      jumpLatest.addEventListener('click', () => {
        messages.scrollTop = messages.scrollHeight;
        jumpLatest.hidden = true;
      });
    }
    messages.addEventListener('scroll', () => {
      if (jumpLatest && isNearBottom()) jumpLatest.hidden = true;
    }, {passive: true});

    root.querySelectorAll('[data-mobile-view]').forEach(btn => {
      btn.addEventListener('click', () => {
        const view = btn.dataset.mobileView;
        root.dataset.view = view;
        root.querySelectorAll('[data-mobile-view]').forEach(b => b.setAttribute('aria-pressed', String(b === btn)));
      });
    });

    root.querySelectorAll('[data-delay-nudge]').forEach(btn => {
      btn.addEventListener('click', () => {
        if (stopped) return;
        const dir = Number(btn.dataset.delayNudge) > 0 ? 1 : -1;
        const nextIdx = Math.max(0, Math.min(delay.options.length - 1, delay.selectedIndex + dir));
        if (nextIdx === delay.selectedIndex) return;
        delay.selectedIndex = nextIdx;
        delay.dispatchEvent(new Event('change'));
      });
    });

    replayToggle.addEventListener('click',()=>{
      if(stopped) return;
      replay=replay?0:replayEnd;
      replayControls.hidden=!replay;
      if(composer)composer.hidden=!!replay;
      say(replay?'Entered replay mode.':'Returned to live view.');
      restart(true);
    });
    replayRange.addEventListener('input',()=>{
      if(stopped) return;
      replayLabel.textContent=new Date(Number(replayRange.value)*1000).toLocaleString();
    });
    replayRange.addEventListener('change',()=>{
      if(stopped) return;
      replay=Number(replayRange.value);
      restart(true);
    });
    delay.addEventListener('change',()=>{
      if(stopped) return;
      replay=0;
      try{localStorage.setItem(prefs,delay.value);}catch(e){}
      status.textContent='Resynchronising…';
      say(Number(delay.value) ? `Delay set to ${delay.value} seconds.` : 'Switched to live mode.');
      restart(true);
    });
    pause.addEventListener('click',()=>{
      if(stopped) return;
      paused=!paused;
      pause.textContent=paused?'Resume':'Pause';
      pause.setAttribute('aria-pressed',String(paused));
      status.textContent=paused?'Paused':'Reconnecting…';
      say(paused?'Feed paused.':'Feed resumed.');
      restart(false);
    });
    document.addEventListener('visibilitychange',()=>{
      if(stopped) return;
      clearTimeout(wakeTimer);
      if(document.hidden){clearTimeout(timer);if(abort)abort.abort();return;}
      // Give XF.KeepAlive a brief window to refresh CSRF after background sleep.
      wakeTimer=setTimeout(()=>restart(false),400);
    });
    root.querySelectorAll('[data-tab]').forEach(button=>button.addEventListener('click',()=>{tab=button.dataset.tab;root.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));renderMatch();}));

    const form=root.querySelector('form.sbt-compose');
    if(form) {
      const textarea = form.querySelector('textarea');
      if (textarea) {
        textarea.addEventListener('keydown', e => {
          if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
            e.preventDefault();
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.dispatchEvent(new Event('submit', {cancelable: true}));
          }
        });
      }
      form.addEventListener('submit',async e=>{e.preventDefault();const button=form.querySelector('button[type=submit]'),field=form.querySelector('textarea'),reply=get('reply-status');if(replay||stopped||button.disabled||!field.value.trim())return;button.disabled=true;reply.textContent='Sending…';
        try{if(demoProvider){reply.textContent='Demo only — no post sent.';return;}const res=await xfPost(form);
          if(res.type==='opaqueredirect'){reply.textContent='Submission redirected; check the thread before retrying.';return;}
          const json=await res.json();
          if(res.ok&&(json.status==='ok'||json.redirect)&&!json.errors){field.value='';reply.textContent='Submitted. It will appear after your delay if approved.';if(!paused)restart(false);}
          else{const msg=xfErrorText(json.errors);reply.textContent=msg||'Reply not confirmed. Use the normal thread if a CAPTCHA or validation step is required.';}
        }catch(e){reply.textContent='Reply status unknown. Check the thread before retrying.';}finally{button.disabled=false;}
      });
    }
    restart(true);
  }
  window.SbtMatchday={mount};
  function init(){document.querySelectorAll('[data-sbt-matchday="1"]').forEach(r=>mount(r));}
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
