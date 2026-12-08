/* 站内无刷新导航（pjax）
   - 点击站内链接不整页刷新，只换 <main> 并同步标题/导航
   - 前进后退用页面快照直接还原，滚动瞬间到位，不重新请求
   - 悬停/触摸预取，顶部一条进度线
*/
(function () {
  var can = !!(window.fetch && window.DOMParser && window.history && history.pushState);
  if (!can) return;
  var reduce = false;
  try { reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
  try { if ('scrollRestoration' in history) history.scrollRestoration = 'manual'; } catch (e) {}

  var pcache = {}, vcache = {}, vorder = [];
  var busy = false;
  var lastKey = location.pathname + location.search;

  function pageKey(u) { return u.pathname + u.search; }

  function isPage(u) {
    if (!u || u.origin !== location.origin) return false;
    var p = u.pathname || '/';
    if (/^\/(admin|assets|uploads|downloads|notify|pay|install)(\/|$)/i.test(p)) return false;
    if (/\.(css|js|mjs|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|otf|mp4|webm|zip|rar|7z|json|txt|xml|pdf)$/i.test(p)) return false;
    if (p === '/install.php') return false;
    return true;
  }

  /* ---------- 滚动：瞬间定位，绕开站点 css 的 smooth ---------- */
  function jumpTo(y) {
    var de = document.documentElement, prev = de.style.scrollBehavior;
    de.style.scrollBehavior = 'auto';
    void document.body.offsetHeight;
    window.scrollTo(0, y);
    requestAnimationFrame(function () { if (Math.abs(window.scrollY - y) > 4) window.scrollTo(0, y); });
    setTimeout(function () { de.style.scrollBehavior = prev; }, 220);
  }
  function jumpEl(el) {
    var de = document.documentElement;
    de.style.scrollBehavior = 'auto';
    void document.body.offsetHeight;
    el.scrollIntoView({ block: 'start' });
    var y = window.scrollY;
    requestAnimationFrame(function () { if (Math.abs(window.scrollY - y) > 4) window.scrollTo(0, y); });
    setTimeout(function () { de.style.scrollBehavior = ''; }, 220);
  }

  /* ---------- 进度线 ---------- */
  var bar = document.createElement('div');
  bar.id = 'pjbar';
  (document.body || document.documentElement).appendChild(bar);
  function barStart() {
    bar.style.transition = 'none'; bar.style.width = '0'; bar.style.opacity = '1';
    requestAnimationFrame(function () { bar.style.transition = 'width .5s cubic-bezier(.2,.8,.2,1)'; bar.style.width = '70%'; });
  }
  function barEnd() {
    bar.style.transition = 'width .18s linear, opacity .3s ease';
    bar.style.width = '100%';
    setTimeout(function () { bar.style.opacity = '0'; setTimeout(function () { bar.style.width = '0'; }, 320); }, 160);
  }

  /* ---------- 页面快照 ---------- */
  function stash(key) {
    var m = document.querySelector('main');
    if (!m || !key) return;
    var nav = document.querySelector('header.nav nav');
    var i = vorder.indexOf(key);
    if (i >= 0) vorder.splice(i, 1);
    vcache[key] = {
      node: m,
      title: document.title,
      nav: nav ? nav.innerHTML : '',
      y: Math.round(window.scrollY || 0)
    };
    vorder.push(key);
    while (vorder.length > 8) { var k = vorder.shift(); if (k !== key) delete vcache[k]; }
  }

  function applyChrome(doc) {
    var nn = doc.querySelector('header.nav nav');
    var on = document.querySelector('header.nav nav');
    if (nn && on) on.innerHTML = nn.innerHTML;
    document.title = doc.title || document.title;
    enhance();
    labelTables();
  }

  function enhance() {
    if (typeof window.__uiEnhance === 'function') { try { window.__uiEnhance(); } catch (e) {} }
  }

  /* 新页面里的内联脚本（套餐类型切换、二维码、支付轮询等）需要重新执行 */
  function runScripts(root) {
    var ss = root.querySelectorAll('script');
    for (var i = 0; i < ss.length; i++) {
      var old = ss[i];
      if (old.dataset.pjRan === '1') continue;
      var s = document.createElement('script');
      for (var j = 0; j < old.attributes.length; j++) s.setAttribute(old.attributes[j].name, old.attributes[j].value);
      s.text = old.textContent;
      old.parentNode.replaceChild(s, old);
    }
  }

  function labelTables() {
    var ts = document.querySelectorAll('main table');
    for (var i = 0; i < ts.length; i++) {
      if (ts[i].dataset.labels === '1') continue;
      ts[i].dataset.labels = '1';
      var rs = ts[i].querySelectorAll('tr'), head = null;
      for (var j = 0; j < rs.length; j++) { if (rs[j].querySelector('th')) { head = rs[j]; break; } }
      if (!head) continue;
      var ls = [], cs = head.children;
      for (var k = 0; k < cs.length; k++) ls.push(cs[k].textContent.trim());
      for (var m = 0; m < rs.length; m++) {
        if (rs[m] === head) continue;
        var tds = rs[m].children;
        for (var n = 0; n < tds.length; n++) { if (ls[n]) tds[n].setAttribute('data-label', ls[n]); }
      }
    }
  }

  function restoreCached(key) {
    var s = vcache[key];
    if (!s || !s.node) return false;
    var cur = document.querySelector('main');
    if (!cur) return false;
    stash(lastKey);
    s.node.classList.remove('pj-leave', 'pj-enter');
    s.node.style.animation = 'none';
    cur.parentNode.replaceChild(s.node, cur);
    document.title = s.title;
    var nav = document.querySelector('header.nav nav');
    if (nav && s.nav) nav.innerHTML = s.nav;
    jumpTo(s.y);
    setTimeout(function () { if (Math.abs(window.scrollY - s.y) > 4) jumpTo(s.y); }, 70);
    lastKey = key;
    return true;
  }

  /* ---------- 预取 ---------- */
  function prefetch(href) {
    var u; try { u = new URL(href, location.href); } catch (e) { return; }
    if (!isPage(u) || u.search || u.hash) return;
    var hit = pcache[u.href];
    if (hit && Date.now() - hit.t < 30000) return;
    pcache[u.href] = {
      t: Date.now(),
      p: fetch(u.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
        .then(function (r) { return r.ok ? r.text().then(function (t) { return { html: t, url: r.url || u.href }; }) : Promise.reject(0); })
        .catch(function () { return null; })
    };
  }
  document.addEventListener('mouseover', function (e) {
    var a = e.target.closest && e.target.closest('a');
    if (a) prefetch(a.href);
  }, { passive: true });
  document.addEventListener('touchstart', function (e) {
    var a = e.target.closest && e.target.closest('a');
    if (a) prefetch(a.href);
  }, { passive: true });

  /* ---------- 主流程 ---------- */
  function load(href, push, restoreY, noSave) {
    var u; try { u = new URL(href, location.href); } catch (e) { location.href = href; return; }
    if (busy) return;
    busy = true;
    setTimeout(function () { busy = false; }, 1500);
    if (!noSave) stash(lastKey);
    barStart();

    var hit = pcache[u.href];
    var pre = (hit && Date.now() - hit.t < 30000) ? hit.p : null;
    function live() {
      return fetch(u.href, { credentials: 'same-origin', headers: { 'X-Pjax': '1', 'Accept': 'text/html' } })
        .then(function (r) { if (!r.ok) throw new Error('http'); return r.text().then(function (t) { return { html: t, url: r.url || u.href }; }); });
    }
    var req = pre ? pre.then(function (v) { return v || live(); }) : live();

    req.then(function (res) {
      var html = res && typeof res === 'object' ? res.html : res;
      var finalUrl = (res && res.url) ? res.url : u.href;
      if (!html) throw new Error('empty');
      if (finalUrl !== u.href) { try { u = new URL(finalUrl); } catch (e0) {} }
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var nm = doc.querySelector('main');
      if (!nm) throw new Error('no main');
      if (push) { try { history.pushState({ y: 0 }, '', u.href); } catch (e) {} }
      lastKey = pageKey(u);
      barEnd();

      var old = document.querySelector('main');
      if (!reduce && old) old.classList.add('pj-leave');

      setTimeout(function () {
        var cur = document.querySelector('main');
        var node = document.importNode(nm, true);
        cur.parentNode.replaceChild(node, cur);
        runScripts(node);
        applyChrome(doc);
        var af = node.querySelector('[autofocus]');
        if (af) { try { af.focus({ preventScroll: true }); } catch (e3) { try { af.focus(); } catch (e4) {} } }
        if (typeof restoreY === 'number') jumpTo(restoreY);
        else if (u.hash) {
          var t = document.getElementById(u.hash.slice(1));
          if (t) jumpEl(t); else jumpTo(0);
        } else jumpTo(0);

        if (!reduce) {
          node.classList.add('pj-enter');
          var settle = function () { node.classList.remove('pj-enter'); node.style.animation = 'none'; };
          node.addEventListener('animationend', settle, { once: true });
          setTimeout(settle, 700);
        }
        busy = false;
      }, reduce ? 0 : 150);
    }).catch(function () { busy = false; barEnd(); location.href = u.href; });
  }
  window.__pjax = load;

  /* ---------- 点击拦截 ---------- */
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a');
    if (!a) return;
    if (a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-no-pjax')) return;
    var href = a.getAttribute('href') || '';
    if (!href || href.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(href)) return;
    var u; try { u = new URL(a.href, location.href); } catch (err) { return; }
    if (!isPage(u)) return;

    if (u.pathname === location.pathname && u.hash) {
      e.preventDefault();
      var t = document.getElementById(u.hash.slice(1));
      if (t) {
        t.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
        try { history.replaceState(null, '', u.hash); } catch (e2) {}
      }
      return;
    }
    if (u.href === location.href) { e.preventDefault(); jumpTo(0); return; }
    e.preventDefault();
    load(u.href, true);
  });

  /* ---------- GET 表单 ---------- */
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.tagName || f.tagName.toLowerCase() !== 'form') return;
    if ((f.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
    var act = f.getAttribute('action') || location.pathname;
    var u; try { u = new URL(act, location.href); } catch (err) { return; }
    if (!isPage(u)) return;
    e.preventDefault();
    var qs = new URLSearchParams();
    new FormData(f).forEach(function (v, k) { if (typeof v === 'string') qs.append(k, v); });
    u.search = qs.toString();
    load(u.href, true);
  });

  /* ---------- 前进/后退 ---------- */
  addEventListener('popstate', function () {
    if (!isPage(new URL(location.href))) return;
    var key = location.pathname + location.search;
    if (key === lastKey) return;
    try { sessionStorage.setItem('pjY:' + lastKey, String(Math.round(window.scrollY || 0))); } catch (e) {}
    if (restoreCached(key)) return;
    var y = null;
    try { var v = sessionStorage.getItem('pjY:' + key); if (v !== null) y = parseFloat(v); } catch (e) {}
    load(location.href, false, y === null ? 0 : y, true);
  });

  /* ---------- 整页返回（如从支付页退回） ---------- */
  addEventListener('pagehide', function () {
    try { sessionStorage.setItem('pjY:' + (location.pathname + location.search), String(Math.round(window.scrollY || 0))); } catch (e) {}
  });
  (function restoreOnBack() {
    try {
      var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
      if (!nav || nav.type !== 'back_forward') return;
      var v = sessionStorage.getItem('pjY:' + (location.pathname + location.search));
      if (v === null) return;
      var y = parseFloat(v);
      if (!(y > 0)) return;
      jumpTo(y);
      setTimeout(function () { if (Math.abs(window.scrollY - y) > 4) jumpTo(y); }, 160);
    } catch (e) {}
  })();

  addEventListener('pageshow', function (ev) {
    if (!ev || !ev.persisted) return;
    try {
      var v = sessionStorage.getItem('pjY:' + (location.pathname + location.search));
      if (v !== null && parseFloat(v) > 0) jumpTo(parseFloat(v));
    } catch (e) {}
  });

  labelTables();
  enhance();
})();
