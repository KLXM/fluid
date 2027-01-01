/*
 * klxm/fluid – editing directly on the website.
 *
 * Loaded only for logged-in backend users (Toolbar::inject). The UI lives in the Shadow DOM (#blocks-ui) so the
 * website's CSS doesn't affect it. In edit mode the server marks blocks with
 * [data-block][data-type][data-label] (sections, or blocks in layout columns with data-col), text fields with [data-edit="path"].
 */
(async () => {
  'use strict';

  // AddOns (cfg.scripts, e.g. fluid_demo) can delay the start, e.g. until the page has been replaced
  await Promise.all(window.fluidEditorWait || []);
  const cfgEl = document.getElementById('blocks-editor-config');
  if (!cfgEl) return;
  const cfg = JSON.parse(cfgEl.textContent);
  // Texts of the interface in the editor's language (lang files of fluid, keys fluid_js_*): t('key', arg0, arg1 …)
  const t = (key, ...args) => String(cfg.t?.[key] ?? key).replace(/\{(\d+)\}/g, (_, i) => String(args[+i] ?? ''));
  // TipTap speaks the editor's language too, not the page's
  const lang = String(cfg.locale || 'de').slice(0, 2);   // for dates and numbers too
  document.documentElement.dataset.rexTiptapLang = lang;
  // Action permissions of the core (roles → options); allowed if not specified
  const may = (k) => cfg.can?.[k] !== false;
  const unamp = (u) => String(u).replace(/&amp;/g, '&');
  const main = document.querySelector('main') || document.body;

  // ------------------------------------------------------------------ Page transitions with View Transitions (design „Seitenwechsel“)
  // There is no transition into or out of edit mode (?fluid_edit=1): the page in edit mode doesn't opt in
  // („ViewTransition opt-in disabled“) – the browser would abort the transition and report it as an error for each
  // promise (ready, finished, updateCallbackDone). So: skip it and catch the promises.
  addEventListener('pageswap', (e) => {
    const tr = e.viewTransition;
    if (!tr) return;
    [tr.ready, tr.finished, tr.updateCallbackDone].forEach((p) => p?.catch(() => {}));
    let to = null;
    try { to = new URL(e.activation?.entry?.url || '', location.href); } catch { /* no target */ }
    if (!to || to.searchParams.has('fluid_edit') || new URLSearchParams(location.search).has('fluid_edit')) tr.skipTransition();
  });

  // ------------------------------------------------------------------ Server

  // Writing actions: „cms:before-save“ first (e.g. presence: someone else has saved in the meantime → confirm)
  const WRITES = new Set(['save', 'module_save', 'module_add', 'add', 'move', 'reorder', 'col_move', 'paste', 'duplicate', 'status', 'delete', 'publish', 'discard', 'page_save', 'lang_copy', 'version_restore', 'undo', 'redo']);
  async function beforeSave(action) {
    const waits = [];
    document.dispatchEvent(new CustomEvent('cms:before-save', { detail: { action, waitUntil: (p) => waits.push(p) } }));
    if ((await Promise.all(waits)).some((ok) => ok === false)) throw new Error(t('cancelled'));
  }

  // Rules of InlineStyle from API responses (the page has them in its head only for the first request): with the page's nonce
  const cssNonce = document.querySelector('style[nonce], script[nonce]')?.nonce || '';
  function addCss(css) {
    const st = document.createElement('style');
    if (cssNonce) st.nonce = cssNonce;
    st.textContent = css;
    document.head.append(st);
  }

  async function api(action, data = {}) {
    if (WRITES.has(action)) await beforeSave(action);
    const fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) {
      for (const [k, v] of Object.entries(data)) {
        if (v && typeof v === 'object') for (const [k2, v2] of Object.entries(v)) fd.append(`${k}[${k2}]`, v2);
        else fd.append(k, v);
      }
    }
    fd.append('_csrf_token', cfg.csrf);
    if (cfg.entry) fd.append('eintrag', cfg.entry);   // Detail view of a record (Api)
    if (cfg.route) fd.append('route', cfg.route);     // Entry of a routing source (page settings)
    // AddOns can add fields (e.g. fluid_demo: remembered changes) and learn about success (fluid:api-done)
    document.dispatchEvent(new CustomEvent('fluid:api-request', { detail: { action, fd } }));
    let res;
    try {
      res = await fetch(unamp(cfg.api).replace('__action__', action), { method: 'POST', body: fd, credentials: 'same-origin' });
    } catch {
      throw new Error(t('no_connection'));
    }
    const json = await res.json().catch(() => ({ ok: false, error: t('invalid_response', res.status) }));
    if (!json.ok) throw new Error(json.error || t('unknown_error'));
    if (json.css) addCss(json.css);
    document.dispatchEvent(new CustomEvent('fluid:api-done', { detail: { action, fd, json } }));
    // Server requests a reload (e.g. first block of a record)
    if (json.refresh) { dirty?.clear(); location.reload(); return new Promise(() => {}); }
    if (json.state) setState(json.state);
    return json;
  }
  // for addons: actions registered with #[AsFluidApi] (docs/erweiterungs-api.md → Editor-API)
  (window.fluid ||= {}).api = api;

  // ------------------------------------------------------------------ UI (Shadow DOM)

  const host = document.createElement('div');
  host.id = 'blocks-ui';
  const root = host.attachShadow({ mode: 'open' });
  // No style attributes in the generated markup (Content Security Policy): the script sets color swatches (data-sw) and
  // indentation in the page tree (data-d) via CSSOM – the CSP allows that
  const cssom = (scope) => {
    scope.querySelectorAll?.('[data-sw]').forEach((el) => { el.style.background = el.dataset.sw; });
    scope.querySelectorAll?.('[data-d]').forEach((el) => { el.style.setProperty('--d', el.dataset.d); });
  };
  new MutationObserver((list) => list.forEach((m) => m.addedNodes.forEach((n) => { if (n.nodeType === 1) { cssom(n); if (n.matches('[data-sw], [data-d]')) cssom(n.parentNode); } })))
    .observe(root, { childList: true, subtree: true });
  const h = (html) => {
    const t = document.createElement('template');
    t.innerHTML = html.trim();
    return t.content.firstElementChild;
  };
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Translated text, escaped for HTML: et('key', …) = esc(t('key', …))
  const et = (key, ...args) => esc(t(key, ...args));
  // Same with HTML fragments as arguments (trusted markup, e.g. '<b>…</b>'): the text is escaped, the fragments are inserted as they are
  const eth = (key, ...html) => esc(t(key, ...html.map((_, i) => '\u0001' + i + '\u0002'))).replace(/\u0001(\d+)\u0002/g, (_, i) => html[+i]);

  root.append(h(`<link rel="stylesheet" href="${esc(unamp(cfg.css))}">`));
  // text editor TipTap (klxm/tiptap) also inside this shadow root: its styles here, its fields upgraded by tiptapUp()
  if (cfg.tiptapCss) root.append(h(`<link rel="stylesheet" href="${esc(unamp(cfg.tiptapCss))}">`));
  const bar = h(`
    <header class="bar" role="toolbar" aria-label="${et('edit')}">
      ${cfg.guest ? '<span class="brand">R</span>' : `<a class="brand" href="${esc(unamp(cfg.backendUrl))}" title="${et('open_backend')}">R</a>`}
      <div class="title">
        <span class="kind">${et('page')}</span>
        <strong class="name">${esc(cfg.article.name)}</strong>
        <button type="button" class="chip" data-chip aria-live="polite"></button>
        ${cfg.presence ? `<span class="cms-presence" role="status"${cfg.presence.here} hidden></span>` : ''}
        ${cfg.notice ? `<span class="gnote" role="note"><span class="gnote__tag">${esc(cfg.notice.tag || '')}</span><span class="gnote__text">${esc(cfg.notice.text || '')}</span>${(cfg.notice.buttons || []).map((b) => `<button type="button" class="gnote__btn" data-notice-event="${esc(b.event)}"${b.hidden ? ' hidden' : ''}>${esc(b.label)}</button>`).join('')}</span>` : ''}
      </div>
      <nav class="modes" aria-label="${et('mode')}">
        <a href="${esc(unamp(cfg.viewUrl))}" data-mode="view"${cfg.editing ? '' : ' aria-current="page"'}>${et('view')}</a>
        <a href="${esc(unamp(cfg.editUrl))}" data-mode="edit"${cfg.editing ? ' aria-current="page"' : ''}>${et('edit')}</a>
      </nav>
      ${cfg.languages ? `
      <nav class="modes modes--lang" aria-label="${et('language')}">
        ${cfg.languages.map((l) => `<a href="${esc(unamp(l.href))}" hreflang="${esc(l.code)}"${l.current ? ' aria-current="page"' : ''} title="${esc(l.name)}${l.online ? '' : ' (offline)'}${l.empty ? ' – ' + et('lang_empty') : ''}" class="${l.online ? '' : 'is-off'}${l.empty ? ' is-empty' : ''}">${esc(l.code.toUpperCase())}</a>`).join('')}
      </nav>` : ''}
      ${!cfg.editing && cfg.state.workVersion && !cfg.guest ? `
      <nav class="modes modes--version" aria-label="${et('view_version')}">
        <a href="${esc(unamp(cfg.viewUrl))}"${cfg.viewingDraft ? '' : ' aria-current="page"'} title="${et('live_hint')}">${et('live')}</a>
        <a href="${esc(unamp(cfg.draftUrl))}"${cfg.viewingDraft ? ' aria-current="page"' : ''} title="${et('draft_hint')}">${et('draft')}</a>
      </nav>` : ''}
      <div class="actions">
        ${cfg.editing ? `
        ${cfg.guest ? '' : `<button type="button" class="btn btn--icon" data-undo aria-disabled="true" title="${et('undo')}" aria-label="${et('undo')}"><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" focusable="false"><path d="M7.5 5 3.5 9l4 4M4 9h7.5a4.5 4.5 0 0 1 0 9H9" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
        <button type="button" class="btn btn--icon" data-redo aria-disabled="true" title="${et('redo')}" aria-label="${et('redo')}"><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" focusable="false"><path d="m12.5 5 4 4-4 4M16 9H8.5a4.5 4.5 0 0 0 0 9H11" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>`}
        <button type="button" class="btn" data-save aria-disabled="true">${et('save')}</button>
        <button type="button" class="btn btn--primary" data-publish><span class="lg">${et('publish')}</span><span class="sm" aria-hidden="true">${et('publish_short')}</span></button>` : ''}
        ${cfg.design ? `<button type="button" class="btn" data-design-open aria-expanded="false">${et('design')}</button>` : ''}
        <div class="more">
          <button type="button" class="btn btn--icon" data-more aria-haspopup="menu" aria-expanded="false" title="${et('more')}">⋯</button>
          <div class="menu" role="menu" hidden>
            ${cfg.editing && !cfg.guest ? `<button type="button" role="menuitem" class="menu-undo" data-menu-undo="undo">${et('undo')} <span class="menu-hint" data-menu-undo-hint="undo"></span></button><button type="button" role="menuitem" class="menu-undo" data-menu-undo="redo">${et('redo')} <span class="menu-hint" data-menu-undo-hint="redo"></span></button><hr class="menu-sep menu-undo" role="separator">` : ''}
            ${cfg.editing && cfg.state.workVersion && !cfg.guest ? `<button type="button" role="menuitem" class="menu-danger" data-discard>${et('discard_draft_menu')}</button><hr class="menu-sep" role="separator">` : ''}
            ${cfg.design ? `<button type="button" role="menuitem" class="menu-sm" data-design-menu>${et('design_menu')}</button>` : ''}
            ${cfg.guest ? '' : `<button type="button" role="menuitem" data-tree-open>${et('pages_menu')}</button>`}
            ${cfg.inbox ? `<button type="button" role="menuitem" data-inbox-open>${et('inbox_menu')}${cfg.inbox.new ? ` <span class="badge">${cfg.inbox.new}</span>` : ''}</button>` : ''}
            ${cfg.guest ? '' : `<button type="button" role="menuitem" data-history-open>${et('history_menu')}</button>`}
            ${cfg.glossary ? `<button type="button" role="menuitem" data-gloss-open>${et('glossary_menu')} <span class="menu-hint">Alt+G</span></button>` : ''}
            ${cfg.seo ? `<button type="button" role="menuitem" data-seo-open>${et('seo_menu')}</button>` : ''}
            ${cfg.editing ? `<button type="button" role="menuitem" data-compact>${et('compact')}</button>` : ''}
            ${may(cfg.article.menu ? 'editCategory' : 'editArticle') ? `<button type="button" role="menuitem" data-page-settings>${et('page_settings_menu')}</button>` : ''}
            ${cfg.site ? `<button type="button" role="menuitem" data-site-open>${et('site_menu')}</button>` : ''}
            ${cfg.domains ? `<hr class="menu-sep" role="separator"><span class="menu-label">${et('switch_domain')}</span>${cfg.domains.map((d) => `<a role="menuitem" href="${esc(unamp(d.url))}" title="${esc(d.host)} – ${d.loggedIn ? et('domain_logged_in') : et('domain_login')}">${esc(d.label)} <span class="menu-hint">${d.loggedIn ? '●' : '○'} ${esc(d.host)}</span></a>`).join('')}<hr class="menu-sep" role="separator">` : ''}
            ${may('addArticle') || may('addCategory') ? `<button type="button" role="menuitem" data-page-add>${et('new_page_menu')}</button>` : ''}
            ${may('addArticle') ? `<button type="button" role="menuitem" data-template-save>${et('save_as_template_menu')}</button>` : ''}
            ${may('addArticle') ? `<button type="button" role="menuitem" data-templates-open>${et('templates_menu')}</button>` : ''}
            ${cfg.guest ? '' : `<a role="menuitem" href="${esc(unamp(cfg.backendUrl))}">${et('open_backend')}</a>`}
            <a role="menuitem" href="${esc(unamp(cfg.viewUrl))}" target="_blank" rel="noopener">${et('live_new_tab')}</a>
            ${(cfg.notice?.buttons || []).map((b) => `<button type="button" role="menuitem" data-notice-event="${esc(b.event)}">${esc(b.label)} …</button>`).join('')}
            ${cfg.logout ? `<hr class="menu-sep" role="separator"><button type="button" role="menuitem" data-logout>${et('logout')} <span class="menu-hint">${esc(cfg.user)}</span></button>` : ''}
          </div>
        </div>
      </div>
    </header>`);
  const blockbar = h(`
    <div class="bb" hidden>
      <button type="button" class="bb__parent" data-bb-parent hidden title="${et('bb_parent_hint')}">${et('bb_parent')} ›</button>
      <span class="bb__kind" data-bb-kind hidden title="${et('module_pill_hint')}" aria-label="${et('module')}">${et('module_pill')}</span><span class="bb__label" data-bb-label draggable="true" title="${et('drag_move')}"></span>
      <span class="bb__lock" data-bb-lock hidden><svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path fill="currentColor" d="M5 7V5a3 3 0 0 1 6 0v2h.5A1.5 1.5 0 0 1 13 8.5v5a1.5 1.5 0 0 1-1.5 1.5h-7A1.5 1.5 0 0 1 3 13.5v-5A1.5 1.5 0 0 1 4.5 7H5Zm1.5 0h3V5a1.5 1.5 0 0 0-3 0v2Z"/></svg><span data-bb-lock-text>${et('locked')}</span></span>
      <button type="button" data-bb-edit class="bb__main">${et('edit')}</button>
      <button type="button" data-bb-up title="${et('move_up')}" aria-label="${et('move_up')}">↑</button>
      <button type="button" data-bb-down title="${et('move_down')}" aria-label="${et('move_down')}">↓</button>
      <button type="button" data-bb-status title="${et('online')}/${et('offline')}"></button>
      <button type="button" data-bb-more title="${et('more_actions')}" aria-label="${et('more_actions')}" aria-haspopup="menu" aria-expanded="false">⋯</button>
      <button type="button" data-bb-delete title="${et('delete')}" aria-label="${et('delete')}" class="bb__danger">✕</button>
      <div class="bb__menu" role="menu" hidden>
        <button type="button" role="menuitem" data-bb-op="duplicate">${et('duplicate')}</button>
        <button type="button" role="menuitem" data-bb-op="copy">${et('copy')}</button>
        <button type="button" role="menuitem" data-bb-op="cut">${et('cut')}</button>
        <button type="button" role="menuitem" data-bb-op="paste">${et('paste_below')}</button>
        <button type="button" role="menuitem" data-bb-op="left" data-col-only>← ${et('to_left_col')}</button>
        <button type="button" role="menuitem" data-bb-op="right" data-col-only>→ ${et('to_right_col')}</button>
        <button type="button" role="menuitem" data-bb-op="collapse">${et('collapse')}</button>
      </div>
    </div>`);
  const addbtn = h(`<button type="button" class="addbtn" hidden title="${et('insert_block')}" aria-label="${et('insert_block')}">+</button>`);
  const panel = h(`
    <aside class="panel" hidden aria-labelledby="blocks-panel-title">
      <header class="panel__head"><h2 id="blocks-panel-title" data-panel-title>${et('block')}</h2><button type="button" class="btn btn--icon" data-panel-close aria-label="${et('close')}">✕</button></header>
      <div class="panel__vis" data-panel-vis hidden>
        <label class="vis-switch"><input type="checkbox" role="switch" data-panel-visible><span class="vis-switch__track" aria-hidden="true"></span><span>${et('visible_on_site')}</span></label>
        <p class="panel__vis-note" data-panel-vis-note hidden>${et('hidden_note')}</p>
      </div>
      <form class="panel__body" data-panel-form novalidate></form>
      <iframe class="panel__frame" data-panel-frame hidden title="${et('edit_module')}"></iframe>
      <footer class="panel__foot"><button type="button" class="btn" data-panel-cancel>${et('cancel')}</button><button type="button" class="btn btn--primary" data-panel-apply>${et('apply')}</button></footer>
    </aside>`);
  const picker = h(`
    <div class="picker" hidden role="dialog" aria-modal="true" aria-label="${et('insert_block')}">
      <div class="picker__box">
        <header class="picker__head"><input type="search" placeholder="${et('search_block_ph')}" data-picker-q aria-label="${et('search_block')}"><button type="button" class="btn btn--icon" data-picker-close aria-label="${et('close')}">✕</button></header>
        <div class="picker__list" role="listbox" data-picker-list></div>
      </div>
    </div>`);
  const dialog = h(`
    <div class="dlg" hidden role="alertdialog" aria-modal="true" aria-labelledby="blocks-dlg-t">
      <div class="dlg__box"><h2 id="blocks-dlg-t" data-dlg-title></h2><p data-dlg-body></p>
      <div class="dlg__actions"><button type="button" class="btn dlg__alt" data-dlg-alt hidden></button><button type="button" class="btn" data-dlg-cancel>${et('cancel')}</button><button type="button" class="btn btn--primary" data-dlg-ok>${et('ok')}</button></div></div>
    </div>`);
  const toast = h('<div class="toast" role="status" aria-live="polite" hidden></div>');
  const dpanel = h(`
    <aside class="panel dpanel" hidden aria-labelledby="fluid-design-title">
      <header class="panel__head"><h2 id="fluid-design-title">${et('design')}</h2><button type="button" class="btn btn--icon" data-design-close aria-label="${et('close')}">✕</button></header>
      <div class="panel__body" data-design-body></div>
      <footer class="panel__foot">
        <button type="button" class="btn" data-design-reset title="${et('design_reset_hint')}">${et('design_reset')}</button>
        <span class="dpanel__space"></span>
        <button type="button" class="btn" data-design-cancel>${et('cancel')}</button>
        <button type="button" class="btn btn--primary" data-design-save>${et('save')}</button>
      </footer>
    </aside>`);
  const ppanel = h(`
    <aside class="panel ppanel" hidden aria-labelledby="fluid-page-title">
      <header class="panel__head"><h2 id="fluid-page-title">${et('page_settings')}</h2><button type="button" class="btn btn--icon" data-page-close aria-label="${et('close')}">✕</button></header>
      <form class="panel__body" data-page-form novalidate></form>
      <footer class="panel__foot"><span class="dpanel__space"></span><button type="button" class="btn" data-page-cancel>${et('cancel')}</button><button type="button" class="btn btn--primary" data-page-save>${et('save')}</button></footer>
    </aside>`);
  const spanel = h(`
    <aside class="panel spanel" hidden aria-labelledby="fluid-site-title">
      <header class="panel__head"><h2 id="fluid-site-title">${et('site')}</h2><button type="button" class="btn btn--icon" data-site-close aria-label="${et('close')}">✕</button></header>
      <nav class="spanel__tabs" role="tablist" aria-label="${et('sections')}" data-site-tabs></nav>
      <div class="panel__body" data-site-body></div>
    </aside>`);
  const tpanel = h(`
    <aside class="panel tpanel" hidden aria-labelledby="fluid-tree-title">
      <header class="panel__head"><h2 id="fluid-tree-title">${et('pages')}</h2><button type="button" class="btn btn--icon" data-tree-close aria-label="${et('close')}">✕</button></header>
      <div class="panel__body"><p class="tree__intro"${may('moveArticle') || may('moveCategory') ? '' : ' hidden'}>${et('tree_intro')} ${eth('tree_intro_order', `<b>${et('tree_intro_menus')}</b>`)}</p><ul class="tree" role="tree" data-tree${cfg.presence ? cfg.presence.list : ''}></ul></div>
      <footer class="panel__foot"><button type="button" class="btn" data-tree-new="0">+ ${et('new_page_top')}</button></footer>
    </aside>`);
  const tdlg = h(`
    <div class="dlg" hidden role="dialog" aria-modal="true" aria-labelledby="fluid-tpl-t">
      <form class="dlg__box newpage" data-tpl-form novalidate>
        <h2 id="fluid-tpl-t">${et('save_as_template')}</h2>
        <p class="newpage__hint">${et('tpl_save_hint')}</p>
        <label class="newpage__field"><span>${et('tpl_name')}</span><input type="text" name="name" required maxlength="191" autocomplete="off"></label>
        <div class="dlg__actions"><button type="button" class="btn" data-tpl-cancel>${et('cancel')}</button><button type="submit" class="btn btn--primary">${et('save')}</button></div>
      </form>
    </div>`);
  // Manage templates: rename, edit, delete
  const mdlg = h(`
    <div class="dlg" hidden role="dialog" aria-modal="true" aria-labelledby="fluid-tpls-t">
      <div class="dlg__box newpage tpls">
        <h2 id="fluid-tpls-t">${et('templates')}</h2>
        <p class="newpage__hint">${et('tpls_hint')}</p>
        <div data-tpls-body></div>
        <div class="dlg__actions"><button type="button" class="btn" data-tpls-close>${et('close')}</button></div>
      </div>
    </div>`);
  const hpanel = h(`
    <aside class="panel hpanel" hidden aria-labelledby="fluid-hist-title">
      <header class="panel__head"><h2 id="fluid-hist-title">${et('history')}</h2><button type="button" class="btn btn--icon" data-history-close aria-label="${et('close')}">✕</button></header>
      <nav class="spanel__tabs" role="tablist" aria-label="${et('sections')}">
        <button type="button" role="tab" data-history-tab="versions" aria-selected="true">${et('history_versions')}</button>
        <button type="button" role="tab" data-history-tab="drafts" aria-selected="false">${et('drafts')}</button>
        <button type="button" role="tab" data-history-tab="activity" aria-selected="false">${et('activity')}</button>
      </nav>
      <div class="panel__body" data-history-body></div>
    </aside>`);
  const ipanel = h(`
    <aside class="panel ipanel" hidden aria-labelledby="fluid-inbox-title">
      <header class="panel__head"><h2 id="fluid-inbox-title">${et('inbox')}</h2><button type="button" class="btn btn--icon" data-inbox-close aria-label="${et('close')}">✕</button></header>
      <nav class="spanel__tabs" role="tablist" aria-label="${et('filter')}">
        <button type="button" role="tab" data-inbox-filter="new" aria-selected="true">${et('inbox_new')}</button>
        <button type="button" role="tab" data-inbox-filter="done" aria-selected="false">${et('inbox_done')}</button>
        <button type="button" role="tab" data-inbox-filter="all" aria-selected="false">${et('inbox_all')}</button>
      </nav>
      <div class="panel__body" data-inbox-body></div>
    </aside>`);
  // „SEO & KI“ (klxm/routes Advice): hints for this page and the whole website
  const qpanel = h(`
    <aside class="panel qpanel" hidden aria-labelledby="fluid-seo-title">
      <header class="panel__head"><h2 id="fluid-seo-title">${et('seo')}</h2><button type="button" class="btn btn--icon" data-seo-close aria-label="${et('close')}">✕</button></header>
      <nav class="spanel__tabs" role="tablist" aria-label="${et('scope')}">
        <button type="button" role="tab" data-seo-mode="page" aria-selected="true">${et('this_page')}</button>
        <button type="button" role="tab" data-seo-mode="site" aria-selected="false">${et('whole_site')}</button>
      </nav>
      <div class="panel__body" data-seo-body></div>
    </aside>`);
  // Quick glossary (klxm/glossary, Klxm\Glossary\Glossary): search terms, create a term from selected text, „Gibt es schon?“
  const gpanel = h(`
    <aside class="panel gpanel" hidden aria-labelledby="fluid-gloss-title">
      <header class="panel__head"><h2 id="fluid-gloss-title">${et('glossary')}</h2><button type="button" class="btn btn--icon" data-gloss-close aria-label="${et('close')}">✕</button></header>
      <nav class="spanel__tabs" role="tablist" aria-label="${et('glossary')}">
        <button type="button" role="tab" id="fluid-gloss-tab-search" aria-controls="fluid-gloss-search" aria-selected="true" data-gloss-tab="search">${et('search')}</button>
        <button type="button" role="tab" id="fluid-gloss-tab-new" aria-controls="fluid-gloss-new" aria-selected="false" tabindex="-1" data-gloss-tab="new">${et('gloss_new_term')}</button>
      </nav>
      <div class="panel__body">
        <div role="tabpanel" id="fluid-gloss-search" aria-labelledby="fluid-gloss-tab-search" data-gloss-pane="search">
          <label class="newpage__field"><span>${et('gloss_search')}</span><input type="search" data-gloss-q autocomplete="off" spellcheck="false"></label>
          <p class="site-intro" role="status" data-gloss-status></p>
          <ul class="site-list" role="list" data-gloss-list></ul>
          <p class="site-intro" data-gloss-manage hidden></p>
        </div>
        <form role="tabpanel" id="fluid-gloss-new" aria-labelledby="fluid-gloss-tab-new" data-gloss-pane="new" data-gloss-form hidden novalidate>
          <label class="newpage__field"><span>${et('gloss_term')}</span><input type="text" name="term" required maxlength="120" autocomplete="off" data-gloss-term></label>
          <div class="gloss-dupe" data-gloss-dupe aria-live="polite"></div>
          <label class="newpage__field"><span>${et('gloss_short')}</span><textarea name="short" rows="3" required data-gloss-short></textarea><small data-gloss-count aria-live="polite"></small></label>
          <label class="newpage__field"><span>${et('gloss_variants')}</span><input type="text" name="variants" maxlength="400" autocomplete="off"><small>${et('gloss_variants_hint')}</small></label>
          <label class="newpage__check"><input type="checkbox" name="all_languages" value="1"> ${et('all_languages')}</label>
          <p class="site-intro">${et('gloss_detail_hint')}</p>
          <div class="dlg__actions"><button type="submit" class="btn btn--primary">${et('gloss_create')}</button></div>
        </form>
      </div>
    </aside>`);

  const newdlg = h(`
    <div class="dlg" hidden role="dialog" aria-modal="true" aria-labelledby="fluid-new-t">
      <form class="dlg__box newpage" data-new-form novalidate>
        <h2 id="fluid-new-t">${et('new_page')}</h2>
        <label class="newpage__field"><span>${et('title')}</span><input type="text" name="name" required maxlength="191" autocomplete="off"></label>
        <fieldset class="newpage__field"><legend>${et('kind')}</legend>
          <label${may('addCategory') ? '' : ' hidden'}><input type="radio" name="kind" value="menu"${may('addCategory') ? ' checked' : ' disabled'}> ${et('kind_menu')} <small>${et('kind_menu_hint')}</small></label>
          <label${may('addArticle') ? '' : ' hidden'}><input type="radio" name="kind" value="page"${may('addCategory') ? '' : ' checked'}${may('addArticle') ? '' : ' disabled'}> ${et('kind_page')} <small>${et('kind_page_hint')}</small></label>
        </fieldset>
        <label class="newpage__field"><span>${et('content')}</span><select name="from" data-new-from><option value="">${et('empty_page')}</option><option value="copy">${et('copy_of_page')}</option></select></label>
        <fieldset class="newpage__field" data-new-where><legend>${et('location')}</legend>
          <label><input type="radio" name="where" value="here" checked> ${cfg.article.category ? et('under_x', cfg.article.category) : et('here')}</label>
          <label><input type="radio" name="where" value="root"> ${et('top_level')}</label>
        </fieldset>
        <p class="newpage__hint">${et('new_page_offline_hint')}</p>
        <div class="dlg__actions"><button type="button" class="btn" data-new-cancel>${et('cancel')}</button><button type="submit" class="btn btn--primary">${et('create_and_edit')}</button></div>
      </form>
    </div>`);
  // Layer for menus and dialogs in the UI
  const layer = h('<div class="layer"></div>');
  root.append(bar, blockbar, addbtn, panel, dpanel, ppanel, spanel, tpanel, hpanel, ipanel, qpanel, gpanel, picker, dialog, newdlg, tdlg, mdlg, toast, layer);
  // Only one sidebar at a time (they share the same place and z-index – a second one could open behind the first).
  // Viewers without input (pages, history, inbox, SEO) are closed automatically, editing panels must be closed first.
  const VIEWERS = new Map([[tpanel, '[data-tree-close]'], [hpanel, '[data-history-close]'], [ipanel, '[data-inbox-close]'], [qpanel, '[data-seo-close]']]);
  function claim(self) {
    for (const x of [panel, dpanel, ppanel, spanel, tpanel, hpanel, ipanel, qpanel, gpanel]) {
      if (!x || x === self || x.hidden) continue;
      if (VIEWERS.has(x)) { x.querySelector(VIEWERS.get(x))?.click(); continue; }
      say(t(x === panel ? 'panel_close_block_first' : 'panel_close_first'), true);
      return false;
    }
    return true;
  }
  document.body.append(host);
  document.documentElement.classList.add('blocks-has-bar');
  // without permission: hide buttons (the API checks anyway)
  const noperm = (sel) => root.querySelectorAll(sel).forEach((el) => el.setAttribute('data-noperm', ''));
  if (!may('publish')) noperm('[data-publish]');
  if (!may('moveSlice')) {
    noperm('[data-bb-up], [data-bb-down], [data-bb-op="left"], [data-bb-op="right"]');
    root.querySelector('[data-bb-label]')?.setAttribute('draggable', 'false');
  }
  if (!may('publishSlice')) noperm('[data-bb-status]');
  if (cfg.editing) document.documentElement.classList.add('blocks-editing');

  const $ = (sel, ctx = root) => ctx.querySelector(sel);

  function say(text, error = false) {
    toast.textContent = text;
    toast.classList.toggle('is-error', error);
    toast.hidden = false;
    clearTimeout(say.t);
    say.t = setTimeout(() => (toast.hidden = true), error ? 6000 : 2500);
  }

  /** Confirmation: true (OK), false (cancel, Esc) or 'alt' (third option, e.g. „Verwerfen“) */
  function ask({ title, body = '', ok = t('ok'), cancel = t('cancel'), danger = false, alt = '' }) {
    return new Promise((resolve) => {
      $('[data-dlg-title]').textContent = title;
      $('[data-dlg-body]').textContent = body;
      const okBtn = $('[data-dlg-ok]');
      okBtn.textContent = ok;
      okBtn.classList.toggle('btn--danger', danger);
      // cancel: false = a single button only (notice to acknowledge, e.g. the edit was applied)
      const cancelBtn = $('[data-dlg-cancel]');
      cancelBtn.textContent = cancel || '';
      cancelBtn.hidden = false === cancel;
      const altBtn = $('[data-dlg-alt]');
      altBtn.textContent = alt;
      altBtn.hidden = !alt;
      const back = root.activeElement || document.activeElement;
      dialog.hidden = false;
      (false === cancel ? okBtn : cancelBtn).focus();
      const done = (v) => {
        dialog.hidden = true;
        dialog.removeEventListener('click', onClick);
        dialog.removeEventListener('keydown', onKey);
        back?.focus?.();
        resolve(v);
      };
      const onClick = (e) => {
        if (e.target.closest('[data-dlg-ok]')) done(true);
        else if (e.target.closest('[data-dlg-alt]')) done('alt');
        else if (e.target.closest('[data-dlg-cancel]') || e.target === dialog) done(false);
      };
      const onKey = (e) => e.key === 'Escape' && (e.stopPropagation(), done(false));
      dialog.addEventListener('click', onClick);
      dialog.addEventListener('keydown', onKey);
    });
  }

  // Confirmation for other modules (e.g. presence: assets/editor/presence.js)
  // api: also for sidebar forms (form.js, e.g. managing list templates)
  window.FluidEditor = { ...(window.FluidEditor || {}), ask, api, discard: () => dirty.clear() };

  // ------------------------------------------------------------------ Status

  let state = cfg.state;
  let busy = 0;
  const dirty = new Map(); // Block ID → { path: value } (text directly on the page)
  let openPage = null;   // page settings (initPage), also for [data-fluid-page] of templates

  function setState(s) {
    state = s;
    render();
  }

  function render() {
    const chip = $('[data-chip]');
    let label = t('state_published');
    let cls = 'ok';
    if (busy) [label, cls] = [t('state_saving'), 'busy'];
    else if (dirty.size) [label, cls] = [t('state_unsaved'), 'warn'];
    else if (state.draft) [label, cls] = [may('publish') ? t('state_draft') : t('state_draft_review'), 'draft'];
    if (cfg.viewingDraft) [label, cls] = [state.draft ? t('state_viewing_draft') : t('state_viewing_draft_live'), 'draft'];
    if (!cfg.article.online) label += ' · ' + t('state_page_offline');
    chip.textContent = label;
    chip.dataset.state = cls;
    const save = $('[data-save]');
    if (save) save.setAttribute('aria-disabled', String(!dirty.size || busy > 0));
    const pub = $('[data-publish]');
    if (pub) pub.setAttribute('aria-disabled', String(!(state.draft || dirty.size) || busy > 0));
    // Undo/redo of element actions: label of the next step from the server (state.history)
    for (const dir of ['undo', 'redo']) {
      const btn = $(`[data-${dir}]`);
      if (!btn) continue;
      const step = state.history?.[dir];
      btn.setAttribute('aria-disabled', String(!step || busy > 0));
      btn.title = step ? t(dir + '_hint', step) : t(dir + '_empty');
      // same in menu ⋯ (narrow screens)
      const item = $(`[data-menu-undo="${dir}"]`);
      if (item) {
        item.disabled = !step || busy > 0;
        item.querySelector('[data-menu-undo-hint]').textContent = step || '';
      }
    }
  }

  $('[data-chip]').addEventListener('click', () => {
    say(state.workVersion
      ? t('chip_work_version')
      : t('chip_no_work_version'));
  });

  // Menu ⋯ – on narrow screens „Design“ is in the menu
  $('[data-design-menu]')?.addEventListener('click', () => { $('.menu').hidden = true; $('[data-design-open]')?.click(); });
  const moreBtn = $('[data-more]');
  const menu = $('.menu');
  moreBtn.addEventListener('click', () => {
    menu.hidden = !menu.hidden;
    moreBtn.setAttribute('aria-expanded', String(!menu.hidden));
  });
  document.addEventListener('click', (e) => {
    if (!e.composedPath().includes(moreBtn.parentElement)) {
      menu.hidden = true;
      moreBtn.setAttribute('aria-expanded', 'false');
    }
  });

  // Notice bar of AddOns (cfg.notice): buttons fire their event on document; messages via „fluid:notice“
  // – also in view mode, so before the return for !cfg.editing
  // (also in menu ⋯ – on narrow screens the title area of the bar is hidden)
  root.querySelectorAll('[data-notice-event]').forEach((b) => b.addEventListener('click', () => {
    menu.hidden = true;
    moreBtn.setAttribute('aria-expanded', 'false');
    document.dispatchEvent(new CustomEvent(b.dataset.noticeEvent, { detail: { button: b } }));
  }));
  // detail: text (notice) or {text, error} – e.g. messages of the forms (form.js)
  document.addEventListener('fluid:notice', (e) => {
    const d = e.detail;
    if (d && typeof d === 'object') say(String(d.text || ''), !!d.error); else say(String(d || ''), true);
  });

  // Log out (Api::logout): resolve unsaved changes first, then load the page as a visitor
  $('[data-logout]')?.addEventListener('click', async () => {
    menu.hidden = true;
    moreBtn.setAttribute('aria-expanded', 'false');
    if (dirty.size) {
      const r = await ask({ title: t('unsaved_changes'), body: t('logout_save_ask'), ok: t('save'), cancel: t('cancel'), alt: t('discard') });
      if (r === 'alt') dirty.clear();
      else if (r !== true || !(await saveAll())) return;
    }
    try {
      await api('logout');
      dirty.clear();
      location.href = unamp(cfg.viewUrl);
    } catch (err) {
      say(err.message, true);
    }
  });

  // Leaving edit mode: resolve unsaved changes first, then an unpublished draft
  // (otherwise „Ansehen“ shows the live version and the changes seem lost)
  $('.modes').addEventListener('click', async (e) => {
    const a = e.target.closest('a[data-mode="view"]');
    if (!a || !cfg.editing || (!dirty.size && !state.draft)) return;
    e.preventDefault();
    if (dirty.size) {
      const r = await ask({ title: t('unsaved_changes'), body: t('leave_save_ask'), ok: t('save'), cancel: t('keep_editing'), alt: t('discard') });
      if (r === 'alt') dirty.clear();
      else if (r !== true || !(await saveAll())) return;
    }
    if (!state.draft) {
      location.href = a.href;
      return;
    }
    if (!may('publish')) {
      const r = await ask({ title: t('draft_saved'), body: t('draft_saved_review'), ok: t('view_draft'), cancel: t('keep_editing'), alt: t('view_live') });
      if (r === true) location.href = unamp(cfg.draftUrl);
      else if (r === 'alt') location.href = a.href;
      return;
    }
    const r = await ask({ title: t('not_published_yet'), body: t('not_published_body'), ok: t('publish'), cancel: t('keep_editing'), alt: t('view_draft') });
    if (r === 'alt') {
      location.href = unamp(cfg.draftUrl);
    } else if (r === true) {
      try {
        busy++;
        render();
        await api('publish');
        location.href = a.href;
      } catch (err) {
        say(err.message, true);
      } finally {
        busy--;
        render();
      }
    }
  });

  render();
  if (cfg.design) initDesign();
  initPage();
  initTree();
  initHistory();
  if (cfg.inbox) initInbox();
  if (cfg.seo) initSeo();
  if (cfg.glossary) initGlossary();
  if (cfg.site) initSite();
  if (!cfg.editing) return;


  // ================================================================== Style editor (design)
  // Values → server (Design::css/classes) → live on the page: <style id="fluid-design-preview">, classes on <html>,
  // fonts and option stylesheets. „Speichern“ applies to the whole website.
  function initDesign() {
    const D = cfg.design;
    // Preview only (guests, e.g. demo): „Übernehmen“ keeps the choice in the browser (event fluid:design-keep), nothing is saved.
    // window.fluidDesignInitial: previously applied values, applied as a preview right when the page loads.
    const keepOnly = cfg.designSave === false;
    const initial = keepOnly && window.fluidDesignInitial && typeof window.fluidDesignInitial === 'object' ? window.fluidDesignInitial : null;
    let saved = { ...D.values, ...(initial || {}) };
    let values = { ...saved };
    // Where „Speichern“ applies: site · page (this page alone) · area (main category with all its pages) – Klxm\Fluid\Area
    let scopes = D.scopes || [];
    let scope = D.scope || 'site';
    const scopeOf = (k) => scopes.find((x) => x.key === k) || { key: 'site', values: null, logo: '', logo_dark: '' };
    let logos = { logo: scopeOf(scope).logo || '', logo_dark: scopeOf(scope).logo_dark || '' };
    let timer = 0;
    let seq = 0;
    const body = $('[data-design-body]');
    const openBtn = $('[data-design-open]');
    const sw = (c) => `<span class="sw" data-sw="${esc(c)}"></span>`;

    const control = (tk) => {
      const v = values[tk.name];
      const id = 'fd-' + tk.name;
      const help = tk.help ? `<p class="help-block">${esc(tk.help)}</p>` : '';
      let input = '';
      if (tk.type === 'color') {
        input = `<span class="dcolor"><input type="color" id="${id}" data-token="${esc(tk.name)}" value="${esc(v)}" aria-label="${esc(tk.label)} (${et('light')})"><code>${esc(v)}</code>`
          + (tk.dark ? `<input type="color" data-token="${esc(tk.name)}@dark" value="${esc(values[tk.name + '@dark'] || tk.dark)}" title="${et('dark_scheme')}" aria-label="${esc(tk.label)} (${et('dark')})"><span class="dcolor__dark">${et('dark')}</span>` : '') + '</span>';
      } else if (tk.type === 'range') {
        input = `<span class="drange"><input type="range" id="${id}" data-token="${esc(tk.name)}" min="${tk.min ?? 0}" max="${tk.max ?? 100}" step="${tk.step ?? 1}" value="${esc(v)}"><output>${esc(v)}${esc(tk.unit || '')}</output></span>`;
      } else if (tk.type === 'choice' || tk.type === 'font') {
        const opts = tk.type === 'font' ? Object.fromEntries(Object.entries(D.fonts).map(([k, f]) => [k, f.label])) : tk.options;
        const select = `<select class="form-control" id="${id}" data-token="${esc(tk.name)}">${Object.entries(opts || {}).map(([k, l]) => `<option value="${esc(k)}"${String(v) === k ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
        // fonts of the Google Fonts catalog: search and install on the server (klxm/fonts), then selectable here
        if (tk.type === 'font' && cfg.fontsManage) {
          input = `<span class="dfont__group">${select}<button type="button" class="btn btn--icon" data-font-find="${esc(tk.name)}" data-font-label="${esc(tk.label)}" title="${et('font_find')}" aria-label="${et('font_find')}" aria-haspopup="dialog">`
            + '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M6.5 1a5.5 5.5 0 0 1 4.38 8.82l3.65 3.65-1.06 1.06-3.65-3.65A5.5 5.5 0 1 1 6.5 1Zm0 1.5a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z"/></svg></button></span>';
        } else {
          input = select;
        }
      } else if (tk.type === 'bool') {
        return `<div class="dfield"><label class="blocks-form__check"><input type="checkbox" data-token="${esc(tk.name)}"${v ? ' checked' : ''}> ${esc(tk.label)}</label>${help}</div>`;
      }
      return `<div class="dfield"><label class="control-label" for="${id}">${esc(tk.label)}</label>${input}${help}</div>`;
    };

    const draw = () => {
      const presets = Object.entries(D.presets).map(([k, p]) => `<button type="button" class="dpreset" data-preset="${esc(k)}" title="${esc(p.description)}">
          <span class="dpreset__sw">${sw(p.values.accent || '#000')}${sw(p.values.highlight || '#fff')}${sw(p.values.ink || '#000')}${sw(p.values.background || '#fff')}</span>
          <span class="dpreset__label">${esc(p.label)}</span></button>`).join('');
      // presets only when the kit has some (an own kit may bring just its values)
      body.innerHTML = scopeBox() + (presets ? `<details class="dgroup" open><summary>${et('design_presets')}</summary><div class="dpresets">${presets}</div></details>` : '')
        + D.groups.map((g, i) => `<details class="dgroup"${i === 0 ? ' open' : ''}><summary>${esc(g.label)}</summary>${g.tokens.map(control).join('')}</details>`).join('')
        + '<div class="dchecks" data-design-checks aria-live="polite"></div>';
    };

    // „Gilt für“: website, this page or its main category; logo of the page/area (empty = website logo)
    const scopeBox = () => {
      if (keepOnly || scopes.length < 2) return '';
      const label = (x) => x.key === 'site' ? t('design_scope_site') : t(x.key === 'page' ? 'design_scope_page' : 'design_scope_area', x.label);
      const cur = scopeOf(scope);
      const own = cur.key !== 'site' && (cur.values || cur.logo || cur.logo_dark);
      const logo = (k) => `<div class="dfield"><span class="control-label">${et(k === 'logo' ? 'design_logo' : 'design_logo_dark')}</span>
          <span class="dlogo"><code>${logos[k] ? esc(logos[k]) : et('design_logo_site')}</code>
          <button type="button" class="btn" data-logo-pick="${k}">${et('design_logo_pick')}</button>${logos[k] ? `<button type="button" class="btn btn--icon" data-logo-clear="${k}" aria-label="${et('design_logo_clear')}" title="${et('design_logo_clear')}">✕</button>` : ''}</span></div>`;
      return `<div class="dgroup dscope"><div class="dfield"><label class="control-label" for="fd-scope">${et('design_scope')}</label>
          <select class="form-control" id="fd-scope" data-scope>${scopes.map((x) => `<option value="${esc(x.key)}"${x.key === scope ? ' selected' : ''}>${esc(label(x))}</option>`).join('')}</select>
          <p class="help-block">${et(scope === 'site' ? 'design_scope_site_help' : scope === 'page' ? 'design_scope_page_help' : 'design_scope_area_help')}</p></div>`
        + (scope !== 'site' ? logo('logo') + logo('logo_dark') + (own ? `<button type="button" class="btn" data-scope-remove>${et('design_scope_remove')}</button>` : '') : '')
        + '</div>';
    };
    const redraw = () => {
      const open = [...body.querySelectorAll('details')].map((d) => d.open);
      draw();
      body.querySelectorAll('details').forEach((d, i) => (d.open = open[i] ?? d.open));
    };
    body.addEventListener('change', (e) => {
      if (!e.target.matches('[data-scope]')) return;
      scope = e.target.value;
      const cur = scopeOf(scope);
      // own values of the scope, otherwise start from what the page shows now
      values = { ...(cur.values || (scope === 'site' ? D.values : values)) };
      logos = { logo: cur.logo || '', logo_dark: cur.logo_dark || '' };
      redraw();
      preview();
    });
    // ---- fonts of the catalog (klxm/fonts): search in an overlay, install, choose for the field
    const pill = (k, label) => `<label class="dpill"><input type="checkbox" data-font-filter="${k}"><span>${label}</span></label>`;
    const fdlg = h(`
      <div class="dlg fontdlg" hidden role="dialog" aria-modal="true" aria-labelledby="fluid-font-t">
        <div class="dlg__box fontdlg__box">
          <div class="fontdlg__head"><h2 id="fluid-font-t" data-font-title></h2>
            <button type="button" class="btn btn--icon" data-font-close aria-label="${et('close')}" title="${et('close')}">✕</button></div>
          <div class="dfont__row"><input type="search" class="form-control" data-font-q placeholder="${et('font_find_placeholder')}" aria-label="${et('font_find')}">
            <select class="form-control" data-font-filter="category" aria-label="${et('font_category')}">${['', 'sans-serif', 'serif', 'display', 'handwriting', 'monospace']
              .map((c) => `<option value="${c}">${et('font_category_' + (c || 'all').replace('-', '_'))}</option>`).join('')}</select></div>
          <div class="dfont__row"><input type="text" class="form-control" data-font-sample placeholder="${et('font_sample')}" aria-label="${et('font_sample')}">
            ${pill('variable', et('font_variable'))}${pill('italic', et('font_italic_short'))}</div>
          <div class="fontdlg__hits" data-font-hits aria-live="polite"></div>
        </div>
      </div>`);
    root.append(fdlg);
    const fq = (sel) => fdlg.querySelector(sel);
    let fontToken = '';
    let fontOpener = null;
    let fontTimer = 0;
    let fontSeq = 0;
    const fontFaces = new Map();
    const sampleText = () => fq('[data-font-sample]').value.trim() || t('font_sample_default');
    // live preview: sample file of each hit from the own server, loaded only when the card is visible (FontFace, no inline CSS)
    const fontSamples = () => {
      const io = new IntersectionObserver((entries) => entries.forEach((e) => {
        if (!e.isIntersecting) return;
        io.unobserve(e.target);
        const el = e.target;
        const url = el.dataset.fontPreview;
        const family = 'fluid-font-preview-' + el.dataset.fontId;
        if (!fontFaces.has(url)) fontFaces.set(url, new FontFace(family, `url("${url}")`).load().then((f) => { document.fonts.add(f); return true; }).catch(() => false));
        fontFaces.get(url).then((ok) => { if (ok) el.style.fontFamily = `"${family}", system-ui, sans-serif`; });
      }), { root: fq('[data-font-hits]'), rootMargin: '120px' });
      fdlg.querySelectorAll('[data-font-preview]').forEach((el) => { el.textContent = sampleText(); io.observe(el); });
    };
    const fontSearch = async () => {
      const my = ++fontSeq;
      const hits = fq('[data-font-hits]');
      const flt = (k) => fq(`[data-font-filter="${k}"]`);
      hits.innerHTML = `<p class="fontdlg__note">${et('font_searching')}</p>`;
      try {
        const res = await api('fonts_search', { q: fq('[data-font-q]').value.trim(), category: flt('category').value, variable: flt('variable').checked ? 1 : 0, italic: flt('italic').checked ? 1 : 0 });
        if (my !== fontSeq) return;   // a newer search is under way
        hits.innerHTML = res.hits.length
          ? res.hits.map((f) => `<button type="button" class="fontcard" data-font-install="${esc(f.id)}" data-italic="${f.italic ? 1 : 0}">`
            + `<span class="fontcard__sample" data-font-preview="${esc(f.preview)}" data-font-id="${esc(f.id)}"></span>`
            + `<span class="fontcard__name"><strong>${esc(f.family)}</strong> <small>${et('font_category_' + f.category.replace('-', '_'))}${f.variable ? ' · ' + et('font_variable') : ''}${f.installed ? ' · ' + et('font_installed') : ''}</small></span></button>`).join('')
          : `<p class="fontdlg__note">${et('font_none')}</p>`;
        fontSamples();
      } catch (err) { hits.innerHTML = `<p class="fontdlg__note">${esc(err.message)}</p>`; }
    };
    const fontClose = () => { fdlg.hidden = true; fontOpener?.focus(); };
    fdlg.addEventListener('input', (e) => {
      if (e.target.matches('[data-font-sample]')) { fdlg.querySelectorAll('[data-font-preview]').forEach((el) => (el.textContent = sampleText())); return; }
      if (!e.target.matches('[data-font-q]')) return;
      clearTimeout(fontTimer);
      fontTimer = setTimeout(fontSearch, 300);
    });
    fdlg.addEventListener('change', (e) => { if (e.target.matches('[data-font-filter]')) fontSearch(); });
    fdlg.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); fontClose(); } });
    fdlg.addEventListener('click', async (e) => {
      if (e.target === fdlg || e.target.closest('[data-font-close]')) { fontClose(); return; }
      const inst = e.target.closest('[data-font-install]');
      if (!inst || inst.disabled) return;
      const italic = fq('[data-font-filter="italic"]').checked && inst.dataset.italic === '1';
      inst.disabled = true;
      inst.classList.add('is-loading');
      inst.querySelector('small').insertAdjacentText('beforeend', ' · ' + t('font_loading'));
      try {
        const res = await api('fonts_install', { id: inst.dataset.fontInstall, italic: italic ? 1 : 0 });
        D.fonts[res.key] = res.font;
        values[fontToken] = res.key;
        fdlg.hidden = true;
        redraw();
        preview();
        say(res.message);
        body.querySelector(`[data-font-find="${CSS.escape(fontToken)}"]`)?.focus();
      } catch (err) {
        inst.disabled = false;
        inst.classList.remove('is-loading');
        say(err.message, true);
      }
    });
    body.addEventListener('click', (e) => {
      const find = e.target.closest('[data-font-find]');
      if (!find) return;
      fontToken = find.dataset.fontFind;
      fontOpener = find;
      fq('[data-font-title]').textContent = t('font_find_for', find.dataset.fontLabel || '');
      fdlg.hidden = false;
      fq('[data-font-q]').focus();
      if (!fq('[data-font-hits]').children.length) fontSearch();
    });
    body.addEventListener('click', async (e) => {
      const pick = e.target.closest('[data-logo-pick]');
      const clear = e.target.closest('[data-logo-clear]');
      if (clear) { logos[clear.dataset.logoClear] = ''; redraw(); return; }
      if (pick && window.FrontendPicker) {
        try {
          const [m] = await window.FrontendPicker.pick('media', { types: ['svg', 'png', 'jpg', 'jpeg', 'webp', 'avif'], value: logos[pick.dataset.logoPick] });
          if (m) { logos[pick.dataset.logoPick] = m.value; redraw(); }
        } catch (err) { say(err.message, true); }
        return;
      }
      if (e.target.closest('[data-scope-remove]')) {
        const cur = scopeOf(scope);
        if (!confirm(t('design_scope_remove_confirm', cur.label))) return;
        try {
          const res = await api('design_save', { values: JSON.stringify(values), scope, remove: 1 });
          say(res.message);
          location.reload();
        } catch (err) { say(err.message, true); }
      }
    });

    const applyPreview = (res) => {
      const html = document.documentElement;
      // Swap the design's classes (other classes of the page stay)
      (html.dataset.fluidClasses || '').split(/\s+/).filter(Boolean).forEach((c) => html.classList.remove(c));
      res.classes.split(/\s+/).filter(Boolean).forEach((c) => html.classList.add(c));
      html.dataset.fluidClasses = res.classes;
      const bg = values.background || '#ffffff';
      const n = (i) => parseInt(bg.slice(i, i + 2), 16) / 255;
      html.classList.toggle('is-darkbase', 0.2126 * n(1) + 0.7152 * n(3) + 0.0722 * n(5) < 0.18);
      html.classList.toggle('head-serif', ['fraunces', 'newsreader', 'instrument-serif', 'roboto-slab'].includes(values.font_head));
      // Variables
      let st = document.getElementById('fluid-design-preview');
      if (!st) { st = document.createElement('style'); st.id = 'fluid-design-preview'; document.head.append(st); }
      st.textContent = res.css;
      // Fonts and option stylesheets
      res.fonts.forEach((href) => {
        if (!document.querySelector(`link[data-fluid-font][href="${CSS.escape(href)}"]`)) {
          const l = document.createElement('link'); l.rel = 'stylesheet'; l.href = href; l.dataset.fluidFont = ''; document.head.append(l);
        }
      });
      const want = new Set(res.opt);
      document.querySelectorAll('link[data-fluid-opt]').forEach((l) => { if (!want.has(l.getAttribute('href'))) l.remove(); else want.delete(l.getAttribute('href')); });
      want.forEach((href) => { const l = document.createElement('link'); l.rel = 'stylesheet'; l.href = href; l.dataset.fluidOpt = ''; document.head.append(l); });
      // Header and footer variant: class on the element (markup is the same for all variants)
      document.querySelectorAll('[data-header]').forEach((el) => { el.className = el.className.replace(/\bhdr--[a-z]+/, 'hdr--' + values.header); });
      document.querySelectorAll('footer.ftr').forEach((el) => el.classList.replace([...el.classList].find((c) => c.startsWith('ftr--')) || 'ftr--columns', 'ftr--' + values.footer));
      const checks = $('[data-design-checks]');
      if (checks) checks.innerHTML = res.checks.length
        ? `<p><strong>${et('contrast_check')}</strong></p><ul>` + res.checks.map((c) => `<li>${esc(D.groups.flatMap((g) => g.tokens).find((tk) => tk.name === c.token)?.label || c.token)} (${c.mode === 'dark' ? et('dark') : et('light')}): ${et('contrast_ratio', Number(c.ratio).toLocaleString(lang), Number(c.min).toLocaleString(lang))}</li>`).join('') + '</ul>'
        : '';
    };

    const preview = () => {
      clearTimeout(timer);
      timer = setTimeout(async () => {
        const my = ++seq;
        try {
          const res = await api('design', { values: JSON.stringify(values) });
          if (my === seq) applyPreview(res);
        } catch (err) { say(err.message, true); }
      }, 120);
    };

    body.addEventListener('input', (e) => {
      const el = e.target.closest('[data-token]');
      if (!el) return;
      const v = el.type === 'checkbox' ? el.checked : el.type === 'range' ? Number(el.value) : el.value;
      values[el.dataset.token] = v;
      if (el.type === 'color') el.parentElement.querySelector('code').textContent = el.value;
      if (el.type === 'range') el.nextElementSibling.textContent = el.value + (D.groups.flatMap((g) => g.tokens).find((t) => t.name === el.dataset.token)?.unit || '');
      preview();
    });
    body.addEventListener('change', (e) => e.target.matches('select[data-token],input[type=checkbox][data-token]') && body.dispatchEvent(new Event('input')));
    body.addEventListener('click', (e) => {
      const p = e.target.closest('[data-preset]');
      if (!p) return;
      values = { ...values, ...D.presets[p.dataset.preset].values };
      const open = [...body.querySelectorAll('details')].map((d) => d.open);
      draw();
      body.querySelectorAll('details').forEach((d, i) => (d.open = open[i] ?? d.open));
      body.querySelector(`[data-preset="${CSS.escape(p.dataset.preset)}"]`)?.classList.add('is-active');
      preview();
      say(t('preset_preview', D.presets[p.dataset.preset].label) + ' ' + (keepOnly ? t('preset_keep_hint') : t('preset_save_hint')));
    });

    const close = () => { dpanel.hidden = true; openBtn?.setAttribute('aria-expanded', 'false'); document.documentElement.classList.remove('blocks-panel-open'); };
    openBtn?.addEventListener('click', () => {
      if (!dpanel.hidden) return close();
      if (!claim(dpanel)) return;
      draw();
      dpanel.hidden = false;
      openBtn.setAttribute('aria-expanded', 'true');
      document.documentElement.classList.add('blocks-panel-open');
    });
    // back to what the page shows: its scope, values and logos
    const revert = () => { scope = D.scope || 'site'; logos = { logo: scopeOf(scope).logo || '', logo_dark: scopeOf(scope).logo_dark || '' }; values = { ...saved }; preview(); close(); };
    $('[data-design-close]').addEventListener('click', revert);
    $('[data-design-cancel]').addEventListener('click', revert);
    $('[data-design-reset]').addEventListener('click', () => { values = { ...D.defaults }; draw(); preview(); });
    if (keepOnly) {
      $('[data-design-save]').textContent = t('design_keep');
      $('[data-design-save]').title = t('design_keep_hint');
    }
    if (initial) preview();
    $('[data-design-save]').addEventListener('click', async () => {
      if (keepOnly) {
        saved = { ...values };
        document.dispatchEvent(new CustomEvent('fluid:design-keep', { detail: { values: { ...values } } }));
        say(t('design_kept'));
        close();
        return;
      }
      try {
        const before = scopeOf(scope);
        const logoChanged = scope !== 'site' && (logos.logo !== (before.logo || '') || logos.logo_dark !== (before.logo_dark || ''));
        const res = await api('design_save', { values: JSON.stringify(values), scope, logo: logos.logo, logo_dark: logos.logo_dark });
        if (res.scopes) { scopes = res.scopes; scope = D.scope = res.scope || scope; }
        saved = { ...(res.values || values) };
        values = { ...saved };
        applyPreview(res);
        say(res.message);
        close();
        // the logo sits in the page frame – show it with a reload
        if (logoChanged) setTimeout(() => location.reload(), 600);
      } catch (err) { say(err.message, true); }
    });
  }

  // ------------------------------------------------------------------ Page settings, new page

  function initPage() {
    const pform = $('[data-page-form]');
    let pageSaved = '';
    const snap = () => new URLSearchParams(new FormData(pform)).toString();
    const close = () => { ppanel.hidden = true; document.documentElement.classList.remove('blocks-panel-open'); };
    const count = () => pform.querySelectorAll('[data-count]').forEach((el) => {
      let o = el.parentElement.querySelector('.count');
      if (!o) { o = document.createElement('span'); o.className = 'count'; el.after(o); }
      const n = el.value.length, max = +el.dataset.count;
      o.textContent = t('char_count', n, max);
      o.classList.toggle('is-over', n > max);
    });
    pform.addEventListener('input', (e) => {
      count();
    });
    // Shortlinks: own small actions, no page reload; the new link is copied right away
    const copy = async (text) => { try { await navigator.clipboard.writeText(text); return true; } catch { return false; } };
    const shortlink = async (action, data) => {
      const box = pform.querySelector('[data-shortlinks]');
      const fd = new FormData();
      Object.entries(data).forEach(([k, v]) => fd.append(k, v));
      try {
        const res = await api(action, fd);
        if (box) box.outerHTML = res.html;
        if (res.copy) await copy(res.copy);
        say(res.message);
        pageSaved = snap();
      } catch (err) { say(err.message, true); }
    };
    pform.addEventListener('click', async (e) => {
      const c = e.target.closest('[data-copy]');
      if (c) { say((await copy(c.dataset.copy)) ? t('copied', c.dataset.copy) : c.dataset.copy); return; }
      const del = e.target.closest('[data-shortlink-delete]');
      if (del) { if (await ask({ title: t('shortlink_delete'), body: t('shortlink_delete_body'), ok: t('delete'), danger: true })) shortlink('shortlink_delete', { id: del.dataset.shortlinkDelete, path: del.dataset.shortlinkSource || '' }); return; }
      if (e.target.closest('[data-shortlink-add]')) {
        shortlink('shortlink_add', { path: pform.querySelector('[data-shortlink-path]')?.value || '', expires: pform.querySelector('[data-shortlink-expires]')?.value || '' });
      }
    });
    pform.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && e.target.matches('[data-shortlink-path], [data-shortlink-expires]')) { e.preventDefault(); pform.querySelector('[data-shortlink-add]')?.click(); }
    });
    // page settings; panels: keys of sections to open (data-panel: search, social, visibility, links, meta schema keys)
    openPage = async (panels = []) => {
      menu.hidden = true;
      if (!claim(ppanel)) return;
      try {
        const res = await api('page');
        pform.innerHTML = res.html;
        window.BlocksForm?.init(pform, () => {});
        count();
        pageSaved = snap();
        ppanel.hidden = false;
        document.documentElement.classList.add('blocks-panel-open');
        const secs = panels.map((k) => [...pform.querySelectorAll('details[data-panel]')].find((d) => d.dataset.panel === k)).filter(Boolean);
        secs.forEach((d) => { d.open = true; });
        if (secs[0]) { secs[0].scrollIntoView({ block: 'start' }); secs[0].querySelector('input:not([type=hidden]), textarea, select')?.focus({ preventScroll: true }); }
        else pform.querySelector('input[name="name"]')?.focus();
      } catch (err) { say(err.message, true); }
    };
    $('[data-page-settings]')?.addEventListener('click', () => openPage());
    const cancel = async () => {
      if (snap() !== pageSaved && !(await ask({ title: t('discard_changes'), ok: t('discard'), danger: true }))) return;
      close();
    };
    $('[data-page-close]').addEventListener('click', cancel);
    $('[data-page-cancel]').addEventListener('click', cancel);
    const saveBtn = $('[data-page-save]');
    saveBtn.addEventListener('click', async () => {
      // invalid fields in a closed group: open it, so the browser can show the message
      pform.querySelectorAll('details:not([open])').forEach((d) => { if (d.querySelector(':invalid')) d.open = true; });
      if (!pform.reportValidity()) return;
      saveBtn.disabled = true;
      try {
        const res = await api('page_save', new FormData(pform));
        say(res.message);
        pageSaved = snap();
        if (dirty?.size) { close(); $('.name').textContent = pform.name.value; return; }
        const next = res.url ? unamp(res.url) + (cfg.editing ? (res.url.includes('?') ? '&' : '?') + 'fluid_edit=1' : '') : '';
        if (next && next !== location.pathname + location.search) location.href = next;
        else location.reload();
      } catch (err) { say(err.message, true); } finally { saveBtn.disabled = false; }
    });

    const nform = $('[data-new-form]');
    // Load templates into the „Inhalt“ select (fresh on every open)
    newdlg.addEventListener('fluid:open', async () => {
      const sel = nform.querySelector('[data-new-from]');
      sel.querySelectorAll('[data-tpl]').forEach((o) => o.remove());
      try {
        const res = await api('templates', {});
        for (const t of res.templates || []) sel.insertAdjacentHTML('beforeend', `<option value="${t.id}" data-tpl>${et('template_x', t.name)}</option>`);
      } catch { /* no templates */ }
    });
    $('[data-template-save]')?.addEventListener('click', () => {
      menu.hidden = true;
      const f = $('[data-tpl-form]');
      f.reset();
      f.name.value = cfg.article.name;
      tdlg.hidden = false;
      f.name.select();
    });
    $('[data-tpl-cancel]').addEventListener('click', () => { tdlg.hidden = true; });

    // Manage templates
    const tbody = $('[data-tpls-body]');
    let tpls = [];
    const drawTpls = (canManage) => {
      tbody.innerHTML = tpls.length ? '<ul class="site-list tpls__list" role="list">' + tpls.map((t, i) => `
        <li class="tpls__item">
          <label class="tpls__name"><span class="sr-only">${et('tpl_name')}</span><input type="text" value="${esc(t.name)}" maxlength="191" data-tpls-name="${i}"${canManage ? '' : ' readonly'}></label>
          <span class="tpls__actions">
            ${canManage ? `<button type="button" class="btn" data-tpls-rename="${i}" hidden>${et('rename')}</button>` : ''}
            <a class="btn" href="${esc(unamp(t.url))}">${et('edit')}</a>
            ${canManage ? `<button type="button" class="btn tpls__del" data-tpls-delete="${i}" aria-label="${et('delete_x', t.name)}">${et('delete')}</button>` : ''}
          </span>
        </li>`).join('') + '</ul>'
        : `<p class="site-intro">${et('no_templates')}</p>`;
    };
    const loadTpls = async (action = 'templates', data = {}) => {
      try {
        const res = await api(action, data);
        tpls = res.templates || [];
        drawTpls(!!res.canManage);
        if (res.message) say(res.message);
      } catch (err) { say(err.message, true); }
    };
    $('[data-templates-open]')?.addEventListener('click', () => {
      menu.hidden = true;
      tbody.innerHTML = '';
      mdlg.hidden = false;
      $('[data-tpls-close]').focus();
      loadTpls();
    });
    $('[data-tpls-close]').addEventListener('click', () => { mdlg.hidden = true; });
    mdlg.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') mdlg.hidden = true;
      const n = e.target.closest?.('[data-tpls-name]');
      if (n && e.key === 'Enter') { e.preventDefault(); tbody.querySelector(`[data-tpls-rename="${n.dataset.tplsName}"]`)?.click(); }
    });
    // name changed: show „Umbenennen“
    tbody.addEventListener('input', (e) => {
      const n = e.target.closest('[data-tpls-name]');
      if (!n) return;
      const b = tbody.querySelector(`[data-tpls-rename="${n.dataset.tplsName}"]`);
      if (b) b.hidden = n.value.trim() === tpls[+n.dataset.tplsName].name || n.value.trim() === '';
    });
    tbody.addEventListener('click', async (e) => {
      const r = e.target.closest('[data-tpls-rename]');
      if (r) {
        const i = +r.dataset.tplsRename;
        return loadTpls('template_rename', { id: tpls[i].id, name: tbody.querySelector(`[data-tpls-name="${i}"]`).value });
      }
      const d = e.target.closest('[data-tpls-delete]');
      if (d) {
        const tpl = tpls[+d.dataset.tplsDelete];
        mdlg.hidden = true;
        const ok = await ask({ title: t('template_delete', tpl.name), body: t('template_delete_body'), ok: t('delete'), danger: true });
        mdlg.hidden = false;
        if (ok) loadTpls('template_delete', { id: tpl.id });
      }
    });
    $('[data-tpl-form]').addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.currentTarget;
      if (!f.reportValidity()) return;
      if (dirty.size && !(await ask({ title: t('save_first'), body: t('template_unsaved_body'), ok: t('continue') }))) return;
      try { const res = await api('template_save', new FormData(f)); tdlg.hidden = true; say(res.message); } catch (err) { say(err.message, true); }
    });
    // Record without blocks: „+ Ersten Block einfügen“
    main.addEventListener('click', (e) => {
      const rb = e.target.closest('[data-record-add]');
      if (!rb) return;
      e.preventDefault();
      openPicker(rb);
    });
    // Dialog „Neu“ for records: only the title (no kind, content, location)
    const recordMode = (on) => {
      if (!on) delete nform.dataset.record;
      nform.querySelector('[data-new-from]')?.closest('label')?.toggleAttribute('hidden', on);
      nform.querySelector('.newpage__hint')?.toggleAttribute('hidden', on);
    };
    // Any YForm table: „+ Neuer Eintrag“ on the website (data-fluid-new-record = table, data-field = title field)
    main.addEventListener('click', (e) => {
      const nb = e.target.closest('[data-fluid-new-record]');
      if (!nb) return;
      e.preventDefault();
      nform.reset();
      delete nform.dataset.parent;
      nform.dataset.record = JSON.stringify({ table: nb.dataset.fluidNewRecord, field: nb.dataset.field || '' });
      recordMode(true);
      newdlg.querySelector('#fluid-new-t').textContent = nb.dataset.label || t('new_entry');
      newdlg.querySelector('[data-new-where]')?.setAttribute('hidden', '');
      newdlg.querySelector('input[name=kind]')?.closest('fieldset')?.setAttribute('hidden', '');
      newdlg.hidden = false;
      newdlg.dispatchEvent(new Event('fluid:open'));
      nform.name.focus();
    });
    // Record bar: switch status, restore a version
    main.addEventListener('click', async (e) => {
      const sb = e.target.closest('[data-fluid-record-status]');
      const rb = e.target.closest('[data-fluid-record-restore]');
      const b = sb || rb;
      if (!b) return;
      e.preventDefault();
      if (rb && !(await ask({ title: t('restore_ask'), body: t('versions_ask_entry'), ok: t('restore') }))) return;
      try {
        await api('record', sb ? { op: 'status', table: b.dataset.table, id: b.dataset.id, value: sb.dataset.fluidRecordStatus }
          : { op: 'restore', table: b.dataset.table, id: b.dataset.id, version: rb.dataset.fluidRecordRestore });
      } catch (err) { say(err.message, true); }
    });
    // Block „Beiträge“: „+ Neuer Beitrag“ – page without menu entry in the news area
    main.addEventListener('click', (e) => {
      const nb = e.target.closest('[data-fluid-new-post]');
      if (!nb) return;
      e.preventDefault();
      if (!may('addArticle')) return say(t('no_perm_add_article'), true);
      nform.reset();
      recordMode(false);
      nform.dataset.parent = nb.dataset.fluidNewPost;
      const page = nform.querySelector('input[name=kind][value=page]');
      if (page) page.checked = true;
      newdlg.querySelector('#fluid-new-t').textContent = t('new_post');
      newdlg.querySelector('[data-new-where]')?.setAttribute('hidden', '');
      newdlg.querySelector('input[name=kind]')?.closest('fieldset')?.setAttribute('hidden', '');
      newdlg.hidden = false;
      newdlg.dispatchEvent(new Event('fluid:open'));
      nform.name.focus();
    });
    $('[data-page-add]')?.addEventListener('click', () => {
      menu.hidden = true;
      nform.reset();
      recordMode(false);
      newdlg.querySelector('#fluid-new-t').textContent = t('new_page');
      newdlg.querySelector('input[name=kind]')?.closest('fieldset')?.removeAttribute('hidden');
      delete nform.dataset.parent;
      newdlg.querySelector('[data-new-where]')?.removeAttribute('hidden');
      newdlg.hidden = false;
      newdlg.dispatchEvent(new Event('fluid:open'));
      nform.name.focus();
    });
    $('[data-new-cancel]').addEventListener('click', () => { newdlg.hidden = true; });
    newdlg.addEventListener('keydown', (e) => { if (e.key === 'Escape') newdlg.hidden = true; });
    nform.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!nform.reportValidity()) return;
      if (dirty?.size && !(await ask({ title: t('unsaved_changes'), body: t('unsaved_lost_body'), ok: t('continue'), danger: true }))) return;
      if (nform.dataset.record) {
        try {
          const rec = JSON.parse(nform.dataset.record);
          const res = await api('record', { op: 'create', table: rec.table, field: rec.field, name: nform.name.value });
          dirty?.clear();
          location.href = unamp(res.url);
        } catch (err) { say(err.message, true); }
        return;
      }
      try {
        const fd = new FormData(nform);
        if (nform.dataset.parent !== undefined && nform.dataset.parent !== '') fd.append('parent', nform.dataset.parent);
        const res = await api('page_add', fd);
        dirty?.clear();
        location.href = unamp(res.url);
      } catch (err) { say(err.message, true); }
    });
  }



  // ------------------------------------------------------------------ Page tree (sort, move, menu, status)

  function initTree() {
    const list = $('[data-tree]');
    const nform = $('[data-new-form]');
    let tree = [];
    let dragId = 0;
    const find = (nodes, id, parent = null) => {
      for (const n of nodes) {
        if (n.id === id) return { node: n, parent, siblings: nodes };
        const r = find(n.children || [], id, n);
        if (r) return r;
      }
      return null;
    };
    // next menu page above on the same level (target for →)
    const mv = (n) => may(n.menu ? 'moveCategory' : 'moveArticle');
    // News areas (FLUID_TREE_ENTRIES): posts collapsed (expanded if the current page is a post)
    const open = new Set();
    const openCurrent = (nodes) => nodes.forEach((n) => {
      if (n.entries && (n.children || []).some((c) => c.id === cfg.article.id)) open.add(n.id);
      openCurrent(n.children || []);
    });
    const menuBefore = (all, i) => all.slice(0, i).findLast((x) => x.menu) || null;
    const row = (n, depth, prev = null) => `
      <li role="treeitem" aria-expanded="${n.children?.length ? 'true' : 'false'}" data-id="${n.id}" data-menu="${n.menu ? 1 : 0}" class="tree__item${n.online ? '' : ' is-offline'}${n.id === cfg.article.id ? ' is-current' : ''}">
        <div class="tree__row" data-d="${depth}">
          ${mv(n) ? `<span class="tree__grip" draggable="true" title="${et('drag_sort')}" aria-hidden="true">⠿</span>` : '<span class="tree__grip" aria-hidden="true"></span>'}
          <a class="tree__name" href="${esc(unamp(n.url))}${cfg.editing ? (n.url.includes('?') ? '&' : '?') + 'fluid_edit=1' : ''}">${n.home ? '⌂ ' : ''}${esc(n.name)}</a><span data-presence-slot></span>
          <span class="tree__badge${n.hidden ? ' is-hidden' : ''}">${n.home ? et('home') : n.menu ? (n.hidden ? et('not_in_menu') : et('menu')) : et('page')}${n.online ? '' : n.status > 1 ? ` · <b class="st-locked">${esc(n.statusLabel || t('locked_lc'))}</b>` : ' · ' + et('offline_lc')}</span>
          <span class="tree__tools">
            ${n.home || !mv(n) ? '' : `<button type="button" class="tree__btn" data-tree-act="up" title="${et('move_up')}" aria-label="${et('x_up', n.name)}">↑</button>
            <button type="button" class="tree__btn" data-tree-act="down" title="${et('move_down')}" aria-label="${et('x_down', n.name)}">↓</button>`}
            ${depth && mv(n) ? `<button type="button" class="tree__btn" data-tree-act="out" title="${et('level_up')}" aria-label="${et('x_level_up', n.name)}">←</button>` : ''}
            ${prev?.menu && !n.home && mv(n) ? `<button type="button" class="tree__btn" data-tree-act="in" title="${et('place_under', prev.name)}" aria-label="${et('x_place_under', n.name, prev.name)}">→</button>` : ''}
            ${!may(n.menu ? 'publishCategory' : 'publishArticle') ? '' : `<button type="button" class="tree__btn tree__st ${n.online ? 'st-on' : n.status > 1 ? 'st-locked' : 'st-off'}" data-tree-act="tree_status" title="${esc(n.online ? t('online') : n.status > 1 ? (n.statusLabel || t('locked')) : t('offline'))} – ${n.online ? et('switch_offline') : et('switch_online')}" aria-label="${esc(n.name)}: ${n.online ? et('online_switch_offline') : n.status > 1 ? et('status_switch_online', n.statusLabel || t('locked_lc')) : et('offline_switch_online')}">${n.online || n.status > 1 ? '●' : '○'}</button>`}
            ${n.home || (n.menu && !cfg.navHide) || (!n.menu && !may('article2category')) ? '' : `<button type="button" class="tree__btn${n.hidden ? ' is-off' : ''}" data-tree-act="tree_menu" title="${n.menu ? (n.hidden ? et('menu_show') : et('menu_hide_hint')) : et('menu_add')}" aria-label="${esc(n.name)}: ${n.menu ? (n.hidden ? et('menu_show_lc') : et('menu_hide_lc')) : et('menu_add_lc')}" aria-pressed="${n.menu ? String(!n.hidden) : 'false'}">☰</button>`}
            ${n.menu && (may('addArticle') || may('addCategory')) ? `<button type="button" class="tree__btn" data-tree-new="${n.id}" title="${et('add_subpage')}" aria-label="${et('add_subpage_of', n.name)}">+</button>` : ''}
            ${n.home || !may(n.menu ? 'deleteCategory' : 'deleteArticle') ? '' : `<button type="button" class="tree__btn tree__btn--danger" data-tree-act="tree_delete" title="${et('delete')}" aria-label="${et('delete_x', n.name)}">✕</button>`}
          </span>
        </div>
        ${n.children?.length && n.entries ? `<button type="button" class="tree__more" data-tree-toggle data-d="${depth + 1}" aria-expanded="${open.has(n.id)}">${n.children.length === 1 ? et('posts_1') : et('posts_n', n.children.length)} ${open.has(n.id) ? '▾' : '▸'}</button>` : ''}
        ${n.children?.length ? `<ul role="group"${n.entries && !open.has(n.id) ? ' hidden' : ''}>${n.children.map((c, i, all) => row(c, depth + 1, menuBefore(all, i))).join('')}</ul>` : ''}
      </li>`;
    // Start page always on top (REDAXO sorts each level by menu items first, then pages – the start page comes before them)
    const draw = () => {
      const top = [...tree.filter((n) => n.home), ...tree.filter((n) => !n.home)];
      list.innerHTML = top.map((n, i, all) => row(n, 0, n.home ? null : menuBefore(all, i))).join('');
      document.dispatchEvent(new CustomEvent('cms:presence-scan'));   // Presence: initials on the pages
    };
    const run = async (action, data) => {
      try {
        const res = await api(action, data);
        tree = res.tree;
        openCurrent(tree);
        draw();
        if (res.message) say(res.message);
        // online/offline, menu, move, delete: update the page's menus (header, menu sheet, footer) as well
        if (['tree_move', 'tree_status', 'tree_menu', 'tree_delete'].includes(action)) refreshNav();
        return true;
      } catch (err) { say(err.message, true); return false; }
    };
    const close = () => { tpanel.hidden = true; document.documentElement.classList.remove('blocks-panel-open'); };
    // Determine the position within the own group (menu items or pages)
    const indexIn = (siblings, moving, beforeId) => {
      const group = siblings.filter((x) => x.menu === moving.menu && x.id !== moving.id);
      if (beforeId === null) return group.length;
      const i = group.findIndex((x) => x.id === beforeId);
      return i < 0 ? group.length : i;
    };
    $('[data-tree-open]')?.addEventListener('click', async () => {
      menu.hidden = true;
      if (!claim(tpanel)) return;
      tpanel.hidden = false;
      document.documentElement.classList.add('blocks-panel-open');
      await run('tree', {});
    });
    $('[data-tree-close]').addEventListener('click', close);
    tpanel.addEventListener('click', async (e) => {
      const tg = e.target.closest('[data-tree-toggle]');
      if (tg) {
        const id = +tg.closest('[data-id]').dataset.id;
        open.has(id) ? open.delete(id) : open.add(id);
        draw();
        return;
      }
      const nb = e.target.closest('[data-tree-new]');
      if (nb) {
        // Dialog „Neue Seite“ with a given position
        close();
        nform.reset();
        nform.dataset.parent = nb.dataset.treeNew;
        // in a news area: new post (page without menu entry)
        const isEntries = find(tree, +nb.dataset.treeNew)?.node.entries;
        newdlg.querySelector('#fluid-new-t').textContent = isEntries ? t('new_post') : t('new_page');
        const kindSet = newdlg.querySelector('input[name=kind]')?.closest('fieldset');
        if (isEntries) { nform.querySelector('input[name=kind][value=page]').checked = true; kindSet?.setAttribute('hidden', ''); } else kindSet?.removeAttribute('hidden');
        newdlg.querySelector('[data-new-where]')?.setAttribute('hidden', '');
        newdlg.hidden = false;
        newdlg.dispatchEvent(new Event('fluid:open'));
        nform.name.focus();
        return;
      }
      const b = e.target.closest('[data-tree-act]');
      if (!b) return;
      const id = +b.closest('[data-id]').dataset.id;
      const loc = find(tree, id);
      if (!loc) return;
      const act = b.dataset.treeAct;
      // ← one level up: right after the parent page; → under the menu page above (at the end) – works without dragging (phone)
      if (act === 'out' && loc.parent) {
        const up = find(tree, loc.parent.id);
        const after = up.siblings.slice(up.siblings.indexOf(up.node) + 1).find((x) => x.menu === loc.node.menu);
        await run('tree_move', { id, parent: up.parent?.id || 0, index: indexIn(up.siblings, loc.node, after ? after.id : null) });
        return;
      }
      if (act === 'in') {
        const prev = menuBefore(loc.siblings, loc.siblings.indexOf(loc.node));
        if (!prev?.menu) return;
        await run('tree_move', { id, parent: prev.id, index: indexIn(prev.children || [], loc.node, null) });
        return;
      }
      if (act === 'up' || act === 'down') {
        const group = loc.siblings.filter((x) => x.menu === loc.node.menu);
        const i = group.indexOf(loc.node) + (act === 'up' ? -1 : 1);
        // first subpage ↑ → one level up, before the parent page
        if (i < 0 && loc.parent && loc.node.menu) {
          const up = find(tree, loc.parent.id);
          await run('tree_move', { id, parent: up.parent?.id || 0, index: indexIn(up.siblings, loc.node, up.node.id) });
          return;
        }
        if (i < 0 || i >= group.length) return;
        await run('tree_move', { id, parent: loc.parent?.id || 0, index: i });
        list.querySelector(`[data-id="${id}"] [data-tree-act="${act}"]`)?.focus();
        return;
      }
      if (act === 'tree_delete' && !(await ask({ title: t('delete_named_q', loc.node.name), body: t('page_delete_body'), ok: t('delete'), danger: true }))) return;
      await run(act, { id });
      if (act === 'tree_delete' && id === cfg.article.id) location.href = '/';
    });
    // Dragging
    list.addEventListener('dragstart', (e) => {
      const it = e.target.closest('[data-id]');
      if (!it) return;
      dragId = +it.dataset.id;
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', String(dragId));
      it.classList.add('is-dragging');
    });
    list.addEventListener('dragend', () => { dragId = 0; list.querySelectorAll('.is-dragging').forEach((x) => x.classList.remove('is-dragging')); clearMarks(); });
    const zone = (e, rowEl, target) => {
      const r = rowEl.getBoundingClientRect();
      const y = (e.clientY - r.top) / r.height;
      return y < 0.3 ? 'before' : y > 0.7 ? 'after' : (target.menu ? 'inside' : (y < 0.5 ? 'before' : 'after'));
    };
    // Drop target: into, before, after – below the last subpage (or on its own row) the mouse position to the left
    // determines the level (dragging left = one level up)
    const plan = (e, rowEl) => {
      const target = find(tree, +rowEl.closest('[data-id]').dataset.id);
      const moving = find(tree, dragId);
      if (!target || !moving || target.node.home) return null;
      const depth = +rowEl.style.getPropertyValue('--d') || 0;
      const own = target.node.id === dragId;
      let z = own ? 'after' : zone(e, rowEl, target.node);
      if (z === 'inside') {
        if (contains(moving.node, target.node.id)) return null;
        return { mark: 'inside', level: depth, parent: target.node.id, index: indexIn(target.node.children || [], moving.node, null) };
      }
      let anchor = target;
      let level = depth;
      const last = target.siblings[target.siblings.length - 1] === target.node && !(target.node.children || []).length;
      if (z === 'after' && (last || own) && depth > 0) {
        const x = e.clientX - list.getBoundingClientRect().left - 6;
        level = Math.max(0, Math.min(depth, Math.round(x / 18) - 1));
        for (let d = depth; d > level; d--) anchor = find(tree, anchor.parent.id);
      }
      if (own && anchor === target) return null;
      if (anchor.node.id !== dragId && contains(moving.node, anchor.node.id)) return null;
      const sib = anchor.siblings;
      const next = sib.slice(sib.indexOf(anchor.node) + (z === 'after' ? 1 : 0)).find((x) => x.menu === moving.node.menu && x.id !== dragId);
      return { mark: z, level, parent: anchor.parent?.id || 0, index: indexIn(sib, moving.node, next ? next.id : null) };
    };
    const contains = (node, id) => (node.children || []).some((c) => c.id === id || contains(c, id));
    const clearMarks = () => list.querySelectorAll('[data-drop]').forEach((x) => { x.removeAttribute('data-drop'); x.style.removeProperty('--dl'); });
    list.addEventListener('dragover', (e) => {
      const rowEl = e.target.closest('.tree__row');
      if (!dragId || !rowEl) return;
      const p = plan(e, rowEl);
      clearMarks();
      if (!p) return;
      e.preventDefault();
      rowEl.setAttribute('data-drop', p.mark);
      rowEl.style.setProperty('--dl', p.level);
    });
    list.addEventListener('drop', async (e) => {
      const rowEl = e.target.closest('.tree__row');
      if (!dragId || !rowEl) return;
      e.preventDefault();
      const p = plan(e, rowEl);
      clearMarks();
      if (p) await run('tree_move', { id: dragId, parent: p.parent, index: p.index });
    });
  }


  // ------------------------------------------------------------------ History: versions, drafts, activity

  function initHistory() {
    const body = $('[data-history-body]');
    let tab = 'versions';
    const when = (d) => { const t = new Date(String(d).replace(' ', 'T')); return isNaN(t) ? d : t.toLocaleString(lang, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }); };
    const editHref = (u) => unamp(u) + (u.includes('?') ? '&' : '?') + 'fluid_edit=1';
    const draw = {
      versions: (res) => {
        if (!res.versions?.length) return `<p class="site-intro">${et('no_versions')}</p>`;
        const item = (v) => `<li class="site-list__item"><span class="site-list__main"><b>${esc(when(v.date))}</b><small>${esc(v.label)} · ${et('n_blocks', v.blocks)}${v.user ? ' · ' + esc(v.user) : ''}</small></span>
              <button type="button" class="btn" data-versions-view="${v.revision}-${esc(String(v.date).replace(/\D/g, ''))}">${et('view')}</button>
              <button type="button" class="btn" data-restore="${esc(v.date)}" data-rev="${v.revision}">${et('restore')}</button></li>`;
        // Draft (intermediate states until going live) and published states (archive) separately
        const draft = res.versions.filter((v) => v.revision), live = res.versions.filter((v) => !v.revision);
        return `<p class="site-intro">${eth('restore_intro', `<b>${et('draft')}</b>`)}</p>
            <p><button type="button" class="btn btn--primary" data-versions-view>${et('open_timeline')}</button></p>`
          + (draft.length ? `<h3 class="site-h">${et('versions_draft_h')}</h3><p class="site-intro">${et('versions_draft_intro')}</p><ul class="site-list" role="list">${draft.map(item).join('')}</ul>` : '')
          + (live.length ? `<h3 class="site-h">${et('versions_live_h')}</h3><p class="site-intro">${et('versions_live_intro')}</p><ul class="site-list" role="list">${live.map(item).join('')}</ul>` : '');
      },
      drafts: (res) => (res.drafts?.length
        ? `<p class="site-intro">${et('drafts_intro')}</p><ul class="site-list" role="list">`
          + res.drafts.map((d) => `<li class="site-list__item"><span class="site-list__main"><a href="${esc(editHref(d.url))}"><b>${esc(d.name)}</b></a><small>${et('last_changed', when(d.changed))}${d.user ? ' · ' + esc(d.user) : ''}</small></span><a class="btn" href="${esc(editHref(d.url))}">${et('open')}</a></li>`).join('') + '</ul>'
        : `<p class="site-intro">${et('no_drafts')}</p>`),
      activity: (res) => (cfg.presence ? `<div data-presence-board-box hidden><h3 class="site-h site-h--first">${et('active_now')}</h3><ul class="site-list cms-presence-board"${cfg.presence.board}></ul><h3 class="site-h">${et('recently')}</h3></div>` : '') + (res.activity?.length
        ? '<ul class="site-list" role="list">' + res.activity.map((a) => `<li class="site-list__item"><span class="site-list__main"><span>${eth('activity_line', `<b>${esc(a.user || t('someone'))}</b>`, a.page ? `<a href="${esc(editHref(a.url))}">${esc(a.page)}</a>` : '', esc(a.action))}</span><small>${esc(when(a.when))}${a.detail ? ' · ' + esc(a.detail) : ''}</small></span></li>`).join('') + '</ul>'
        : `<p class="site-intro">${et('no_activity')}</p>`),
    };
    const load = async (which) => {
      tab = which;
      hpanel.querySelectorAll('[data-history-tab]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.historyTab === which)));
      body.innerHTML = `<p class="site-intro">${et('loading')}</p>`;
      try { body.innerHTML = draw[which](await api(which, {})); document.dispatchEvent(new CustomEvent('cms:presence-scan')); } catch (err) { body.innerHTML = ''; say(err.message, true); }
    };
    $('[data-history-open]')?.addEventListener('click', () => {
      menu.hidden = true;
      if (!claim(hpanel)) return;
      hpanel.hidden = false;
      document.documentElement.classList.add('blocks-panel-open');
      load(tab);
    });
    $('[data-history-close]').addEventListener('click', () => { hpanel.hidden = true; document.documentElement.classList.remove('blocks-panel-open'); });
    hpanel.addEventListener('click', async (e) => {
      const tb = e.target.closest('[data-history-tab]');
      if (tb) return load(tb.dataset.historyTab);
      const vv = e.target.closest('[data-versions-view]');
      if (vv) return openVersions(vv.dataset.versionsView);
      const r = e.target.closest('[data-restore]');
      if (!r) return;
      if (dirty.size && !(await ask({ title: t('unsaved_changes'), body: t('restore_unsaved_body'), ok: t('continue'), danger: true }))) return;
      if (!(await ask({ title: t('restore_ask'), body: t('restore_ask_body'), ok: t('restore') }))) return;
      try {
        const res = await api('version_restore', { date: r.dataset.restore, revision: r.dataset.rev });
        dirty.clear();
        say(res.message);
        location.reload();
      } catch (err) { say(err.message, true); }
    });
  }


  // Versions view as in KLXM Studio (assets/editor/versions.js): timeline, preview, side by side, highlighting
  async function openVersions(select = '') {
    try {
      const mod = await import(cfg.versions.js);
      await mod.open({
        data: () => api('version_view'),
        css: cfg.versions.css,
        select,
        t,
        restore: async (key) => {
          // a custom dialog would sit behind the versions view – use the browser's confirmation here
          if (dirty.size && !confirm(t('restore_unsaved_confirm'))) throw new Error(t('cancelled'));
          const res = await api('version_restore', { key });
          dirty.clear();
          say(res.message);
          location.reload();
        },
      });
    } catch (err) { say(err.message, true); }
  }


  // ------------------------------------------------------------------ Inquiry inbox (YForm forms of the website)

  function initSeo() {
    const body = $('[data-seo-body]');
    const load = async (mode) => {
      body.innerHTML = `<p class="site-intro">${et('checking')}</p>`;
      try { body.innerHTML = (await api('seo_advice', { mode })).html; } catch (err) { say(err.message, true); }
    };
    $('[data-seo-open]').addEventListener('click', () => {
      menu.hidden = true;
      if (!claim(qpanel)) return;
      qpanel.hidden = false;
      document.documentElement.classList.add('blocks-panel-open');
      qpanel.querySelectorAll('[data-seo-mode]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.seoMode === 'page')));
      load('page');
    });
    $('[data-seo-close]').addEventListener('click', () => { qpanel.hidden = true; document.documentElement.classList.remove('blocks-panel-open'); });
    qpanel.addEventListener('click', (e) => {
      // „Open page settings“: the fields of the hints live there
      if (e.target.closest('[data-seo-settings]')) {
        qpanel.hidden = true;
        document.documentElement.classList.remove('blocks-panel-open');
        $('[data-page-settings]')?.click();
        return;
      }
      const m = e.target.closest('[data-seo-mode]');
      if (!m) return;
      qpanel.querySelectorAll('[data-seo-mode]').forEach((b) => b.setAttribute('aria-selected', String(b === m)));
      load(m.dataset.seoMode);
    });
  }

  function initInbox() {
    const body = $('[data-inbox-body]');
    let filter = 'new';
    let items = [];
    const when = (d) => { const t = new Date(String(d).replace(' ', 'T')); return d && !isNaN(t) ? t.toLocaleString(lang, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : ''; };
    const badge = (n) => {
      const b = $('[data-inbox-open]');
      b.querySelector('.badge')?.remove();
      if (n) b.insertAdjacentHTML('beforeend', ` <span class="badge">${n}</span>`);
      $('[data-more]').classList.toggle('has-badge', n > 0);
    };
    const draw = () => {
      body.innerHTML = items.length ? '<ul class="site-list" role="list">' + items.map((it, i) => `
        <li class="inbox__item${it.state === 'new' ? ' is-new' : ''}">
          <details>
            <summary><span class="site-list__main"><b>${esc(it.title)}</b><small>${esc(it.tableLabel)}${it.when ? ' · ' + esc(when(it.when)) : ''}${it.state === 'new' ? ' · ' + et('new_lc') : ''}</small></span></summary>
            <dl class="inbox__dl">${it.values.map((v) => `<div><dt>${esc(v.label)}</dt><dd>${esc(v.value).replace(/\n/g, '<br>')}</dd></div>`).join('')}</dl>
            <div class="site-actions">
              ${it.email ? `<a class="btn" href="mailto:${esc(it.email)}">${et('reply')}</a>` : ''}
              ${it.edit ? `<a class="btn" href="${esc(unamp(it.edit))}" target="_blank" rel="noopener">${et('open_yform')}</a>` : ''}
              ${it.canDelete ? `<button type="button" class="btn" data-inbox-delete="${i}">${et('delete')}</button>` : ''}
              <button type="button" class="btn btn--primary" data-inbox-state="${i}">${it.state === 'new' ? et('inbox_done') : et('inbox_reopen')}</button>
            </div>
          </details>
        </li>`).join('') + '</ul>'
        : `<p class="site-intro">${filter === 'new' ? et('inbox_none_new') : et('inbox_none')}</p>`;
    };
    const load = async (action = 'inbox', data = {}) => {
      try {
        const res = await api(action, { filter, ...data });
        items = res.items || [];
        badge(res.new || 0);
        draw();
        if (res.message) say(res.message);
      } catch (err) { say(err.message, true); }
    };
    $('[data-inbox-open]').addEventListener('click', () => {
      menu.hidden = true;
      if (!claim(ipanel)) return;
      ipanel.hidden = false;
      document.documentElement.classList.add('blocks-panel-open');
      load();
    });
    $('[data-inbox-close]').addEventListener('click', () => { ipanel.hidden = true; document.documentElement.classList.remove('blocks-panel-open'); });
    ipanel.addEventListener('click', async (e) => {
      const f = e.target.closest('[data-inbox-filter]');
      if (f) {
        filter = f.dataset.inboxFilter;
        ipanel.querySelectorAll('[data-inbox-filter]').forEach((b) => b.setAttribute('aria-selected', String(b === f)));
        return load();
      }
      const st = e.target.closest('[data-inbox-state]');
      if (st) {
        const it = items[+st.dataset.inboxState];
        return load('inbox_state', { table: it.table, id: it.id, state: it.state === 'new' ? 'done' : 'new' });
      }
      const del = e.target.closest('[data-inbox-delete]');
      if (del) {
        const it = items[+del.dataset.inboxDelete];
        if (!(await ask({ title: t('inbox_delete'), body: t('inbox_delete_body', it.title, it.tableLabel), ok: t('delete'), danger: true }))) return;
        return load('inbox_delete', { table: it.table, id: it.id });
      }
    });
    if (cfg.inbox.new) $('[data-more]').classList.add('has-badge');
  }

  function initGlossary() {
    const G = cfg.glossary;
    let terms = [];
    const norm = (s) => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    const tabs = gpanel.querySelectorAll('[data-gloss-tab]');
    const show = (name) => {
      tabs.forEach((t) => { const on = t.dataset.glossTab === name; t.setAttribute('aria-selected', String(on)); t.tabIndex = on ? 0 : -1; });
      gpanel.querySelectorAll('[data-gloss-pane]').forEach((p) => { p.hidden = p.dataset.glossPane !== name; });
    };
    gpanel.querySelector('[role=tablist]').addEventListener('keydown', (e) => {
      if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
      const next = [...tabs].find((t) => t.getAttribute('aria-selected') !== 'true');
      show(next.dataset.glossTab);
      next.focus();
    });
    tabs.forEach((t) => t.addEventListener('click', () => show(t.dataset.glossTab)));
    const q = gpanel.querySelector('[data-gloss-q]');
    const list = gpanel.querySelector('[data-gloss-list]');
    const status = gpanel.querySelector('[data-gloss-status]');
    const draw = () => {
      const v = norm(q.value);
      const hits = terms.filter((t) => !v || norm(t.term).includes(v) || t.variants.some((x) => norm(x).includes(v)) || norm(t.short).includes(v));
      status.textContent = !terms.length ? t('gloss_empty') : !hits.length ? t('gloss_none_found') : hits.length === 1 ? t('gloss_terms_1') : t('gloss_terms_n', hits.length);
      list.innerHTML = hits.slice(0, 60).map((t) => `<li class="site-list__item"><span class="site-list__main"><b>${esc(t.term)}</b>${t.online ? '' : ` <small>${et('draft')}</small>`}<small>${esc(t.short)}</small>${t.variants.length ? `<small>${et('gloss_also', t.variants.join(', '))}</small>` : ''}</span>${t.edit ? `<a class="btn" href="${esc(unamp(t.edit))}" target="_blank" rel="noopener" aria-label="${et('edit_x', t.term)}">${et('edit')}</a>` : ''}</li>`).join('');
    };
    // „Gibt es schon?“: same term or spelling – otherwise similar terms the text can be assigned to as a spelling
    const dupe = () => {
      const box = gpanel.querySelector('[data-gloss-dupe]');
      const v = norm(gpanel.querySelector('[data-gloss-term]').value);
      if (v.length < 2) { box.innerHTML = ''; return; }
      const same = terms.find((t) => norm(t.term) === v || t.variants.some((x) => norm(x).replace(/^["„“]|["“”]$/g, '') === v));
      if (same) { box.innerHTML = `<p class="site-intro gloss-warn">${et('gloss_exists', same.term)}</p>`; return; }
      const near = terms.filter((t) => norm(t.term).includes(v) || v.includes(norm(t.term))).slice(0, 3);
      box.innerHTML = near.map((t) => `<p class="site-intro">${et('gloss_similar', t.term)} <button type="button" class="btn" data-gloss-variant="${t.id}">${et('gloss_add_variant', t.term)}</button></p>`).join('');
    };
    const load = async (data = {}) => {
      const res = await api('glossary', data);
      terms = res.terms || [];
      draw();
      dupe();
      if (res.message) say(res.message);
      return res;
    };
    const count = () => {
      const s = gpanel.querySelector('[data-gloss-short]');
      const n = s.value.trim().length;
      gpanel.querySelector('[data-gloss-count]').textContent = t('chars_of', n, G.max) + (n > G.max ? ' – ' + t('too_long') : '');
    };
    const open = (text = '') => {
      menu.hidden = true;
      if (!claim(gpanel)) return;
      gpanel.hidden = false;
      document.documentElement.classList.add('blocks-panel-open');
      const manage = gpanel.querySelector('[data-gloss-manage]');
      manage.hidden = !G.manage;
      if (G.manage) manage.innerHTML = `<a href="${esc(unamp(G.manage))}" target="_blank" rel="noopener">${et('gloss_manage')}</a>${G.auto ? '' : ' · ' + et('gloss_auto_off')}`;
      load().catch((err) => say(err.message, true));
      if (text) {
        show('new');
        gpanel.querySelector('[data-gloss-term]').value = text.slice(0, 120);
        gpanel.querySelector('[data-gloss-short]').focus();
      } else {
        show('search');
        q.focus();
      }
      count();
    };
    const selected = () => String(window.getSelection?.() || '').replace(/\s+/g, ' ').trim();
    $('[data-gloss-open]').addEventListener('click', () => open(selected()));
    // Alt+G: open the glossary with the selected text
    document.addEventListener('keydown', (e) => {
      if (e.altKey && !e.ctrlKey && !e.metaKey && (e.code === 'KeyG')) { e.preventDefault(); open(selected()); }
    });
    // Marked text in the content: a small button "Zum Glossar" below the selection (Alt+G does the same)
    const chip = h(`<button type="button" class="gloss-chip" hidden title="${et('gloss_chip_hint')}">${et('gloss_chip')}</button>`);
    root.append(chip);
    let chipText = '';
    const chipHide = () => { chip.hidden = true; chipText = ''; };
    const chipShow = () => {
      const sel = window.getSelection?.();
      const text = selected();
      if (!sel || sel.isCollapsed || !sel.rangeCount || text.length < 2 || text.length > 120 || !main.contains(sel.anchorNode) || !gpanel.hidden) return chipHide();
      const r = sel.getRangeAt(0).getBoundingClientRect();
      if (!r.width && !r.height) return chipHide();
      chipText = text;
      chip.hidden = false;
      const w = chip.offsetWidth;
      chip.style.left = Math.max(8, Math.min(innerWidth - w - 8, r.left + r.width / 2 - w / 2)) + 'px';
      chip.style.top = Math.min(innerHeight - chip.offsetHeight - 8, r.bottom + 10) + 'px';
    };
    let chipTimer = 0;
    document.addEventListener('selectionchange', () => { clearTimeout(chipTimer); chipTimer = setTimeout(chipShow, 250); });
    addEventListener('scroll', chipHide, { passive: true });
    chip.addEventListener('mousedown', (e) => e.preventDefault());   // keep the selection
    chip.addEventListener('click', () => { const text = chipText; chipHide(); open(text); });
    $('[data-gloss-close]').addEventListener('click', () => { gpanel.hidden = true; document.documentElement.classList.remove('blocks-panel-open'); });
    q.addEventListener('input', draw);
    gpanel.querySelector('[data-gloss-term]').addEventListener('input', dupe);
    gpanel.querySelector('[data-gloss-short]').addEventListener('input', count);
    gpanel.addEventListener('click', async (e) => {
      const b = e.target.closest('[data-gloss-variant]');
      if (!b) return;
      try {
        await load({ op: 'variant', id: b.dataset.glossVariant, variant: gpanel.querySelector('[data-gloss-term]').value.trim() });
        gpanel.querySelector('[data-gloss-term]').value = '';
        dupe();
      } catch (err) { say(err.message, true); }
    });
    gpanel.querySelector('[data-gloss-form]').addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.target;
      if (!f.term.value.trim() || !f.short.value.trim()) { say(t('gloss_required'), true); (f.term.value.trim() ? f.short : f.term).focus(); return; }
      try {
        await load({ op: 'create', term: f.term.value, short: f.short.value, variants: f.variants.value, all_languages: f.all_languages.checked ? 1 : 0 });
        f.reset();
        count();
        show('search');
      } catch (err) { say(err.message, true); }
    });
  }

  // ------------------------------------------------------------------ Website settings (admins)

  function initSite() {
    const body = $('[data-site-body]');
    const tabsEl = $('[data-site-tabs]');
    let tab = Object.keys(cfg.site?.tabs || {})[0] || 'base';
    let reload = false;
    const drawTabs = (tabs) => {
      tabsEl.innerHTML = Object.entries(tabs).map(([k, l]) => `<button type="button" role="tab" data-site-tab="${esc(k)}" aria-selected="${k === tab}">${esc(l)}</button>`).join('');
    };
    const show = (res) => {
      tab = res.tab || tab;
      if (res.tabs) drawTabs(res.tabs);
      body.innerHTML = res.html;
      window.BlocksForm?.init(body, () => {});
      landingOnly();
      body.scrollTop = 0;
    };
    let lang = 0;   // Language of the translatable texts (0 = start language)
    const load = async (t) => {
      tab = t;
      try { show(await api('site', { tab: t, lang })); } catch (err) { say(err.message, true); }
    };
    // Domains: fields of the landing domain only for this role
    const landingOnly = () => body.querySelectorAll('form').forEach((f) => {
      const role = f.querySelector('[data-domain-role]')?.value;
      f.querySelectorAll('[data-landing-only]').forEach((x) => { x.hidden = role !== 'landing'; });
    });
    const close = () => {
      spanel.hidden = true;
      document.documentElement.classList.remove('blocks-panel-open');
      if (reload) location.reload();
    };
    $('[data-site-open]').addEventListener('click', () => {
      menu.hidden = true;
      if (!claim(spanel)) return;
      spanel.hidden = false;
      document.documentElement.classList.add('blocks-panel-open');
      drawTabs(cfg.site.tabs);
      load(tab);
    });
    $('[data-site-close]').addEventListener('click', close);
    tabsEl.addEventListener('click', (e) => {
      const b = e.target.closest('[data-site-tab]');
      if (b) { tabsEl.querySelectorAll('[data-site-tab]').forEach((x) => x.setAttribute('aria-selected', String(x === b))); load(b.dataset.siteTab); }
    });
    body.addEventListener('change', (e) => { if (e.target.matches('[data-domain-role]')) landingOnly(); });
    body.addEventListener('submit', async (e) => {
      const f = e.target.closest('[data-site-form]');
      if (!f) return;
      e.preventDefault();
      if (!f.reportValidity()) return;
      const fd = new FormData(f);
      fd.append('tab', f.dataset.tab || tab);
      const btn = f.querySelector('[type=submit]');
      if (btn) btn.disabled = true;
      try {
        const res = await api(f.dataset.siteForm, fd);
        if (res.reload) reload = true;
        show(res);
        say(res.message || t('saved'));
      } catch (err) { say(err.message, true); } finally { if (btn) btn.disabled = false; }
    });
    body.addEventListener('click', async (e) => {
      const lb = e.target.closest('[data-site-lang]');
      if (lb) {
        lang = +lb.dataset.siteLang;
        load(tab);
        return;
      }
      const act = e.target.closest('[data-site-act]');
      if (act) {
        if (act.dataset.confirm && !(await ask({ title: act.dataset.confirm, ok: t('yes'), danger: true }))) return;
        try { const res = await api(act.dataset.siteAct, { id: act.dataset.id, tab }); show(res); say(res.message); } catch (err) { say(err.message, true); }
        return;
      }
      const pre = e.target.closest('[data-prefill-source]');
      if (pre) {
        const src = body.querySelector('[data-redirect-source]');
        if (src) { src.value = pre.dataset.prefillSource; src.focus(); src.scrollIntoView({ block: 'center' }); }
        return;
      }
      const pick = e.target.closest('[data-geo-map]');
      if (pick) {
        // klxm/maps: picker in a native dialog (top layer), the input lives in this shadow root
        const input = pick.closest('.blocks-geo').querySelector('[data-geo]');
        try { await window.VectorMaps?.ready; await window.VectorMaps?.openPicker(input); } catch (err) { say(err.message, true); }
        return;
      }
      const geo = e.target.closest('[data-geocode]');
      if (geo) {
        const f = geo.closest('form');
        const val = (n) => f.querySelector(`[name$="[${n}]"]`)?.value?.trim() || '';
        const q = [val('street'), [val('zip'), val('city')].filter(Boolean).join(' '), val('country')].filter(Boolean).join(', ') || val('address');
        if (!q) return say(t('geo_address_first'), true);
        geo.disabled = true;
        try {
          const res = await api('geocode', { q });
          const hit = res.results?.[0];
          if (!hit) return say(t('geo_not_found'), true);
          geo.closest('.blocks-geo').querySelector('[data-geo]').value = `${hit.lat}, ${hit.lng}`;
          say(t('geo_found', hit.label));
        } catch (err) { say(err.message, true); } finally { geo.disabled = false; }
      }
    });
  }

  // ================================================================== Edit mode

  const blocks = () => [...main.querySelectorAll('[data-block]')];
  // Siblings for „up/down“: sections among each other, or blocks of the same layout column
  const siblings = (el) => [...el.parentElement.children].filter((x) => x.matches('[data-block]'));
  const byId = (id) => main.querySelector(`[data-block="${id}"]`);
  let current = null;   // Block under the mouse or selected
  let selected = null;  // selected block (click)
  let panelBlock = null;

  // ------------------------------------------------------------------ Page menus after structure changes
  // The template marks its menus with data-fluid-nav (main, sheet, footer). The page is reloaded in the background
  // and only the content of these areas is replaced; site.js then measures the header again (fluid:nav-updated).
  async function refreshNav() {
    const mine = [...document.querySelectorAll('[data-fluid-nav]')];
    try {
      const res = await fetch(location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fluid-nav' } });
      if (!res.ok) return;
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      const fresh = [...doc.querySelectorAll('[data-fluid-nav]')];
      const key = (el) => el.dataset.fluidNav;
      // Menu entirely new or entirely gone: that changes the header structure – visible only after a reload
      if (fresh.map(key).join() !== mine.map(key).join()) { say(t('menu_changed')); return; }
      mine.forEach((el, i) => { if (el.innerHTML !== fresh[i].innerHTML) el.innerHTML = fresh[i].innerHTML; });
      window.dispatchEvent(new Event('fluid:nav-updated'));
    } catch { /* network: up to date on next load */ }
  }

  // ------------------------------------------------------------------ Ordinary REDAXO modules (not fluid blocks)
  // In edit mode their output carries data-fluid-slice (FluidAddon, SliceOutput). „… bearbeiten“ opens the core's form
  // for this slice in the sidebar (backend page in a frame, only the form – assets/frame.css).
  // „Block speichern“ closes the sidebar, „Block übernehmen“ keeps it open; the output on the page is refreshed.
  const modFrame = panel.querySelector('[data-panel-frame]');
  let modId = 0, modLoads = 0, modMode = false;   // modMode: 'native' (fluid's form) or 'frame' (the core's form)
  let modNew = null;   // ordinary module being added from the block library: { key, after } – the slice exists only after „Übernehmen“
  function initModules(scope) {
    scope.querySelectorAll('[data-fluid-slice]').forEach((el) => {
      if (el.querySelector(':scope > .fluid-mod__btn')) return;
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'fluid-mod__btn';
      b.textContent = '✎ ' + t('edit_x', el.dataset.label);
      b.title = t('module_btn_hint');
      el.prepend(b);
    });
  }
  // Sidebar back to blocks: empty and hide the frame
  function modReset() {
    if (modMode) form.innerHTML = '';
    modMode = false;
    modNew = null;
    modFrame.hidden = true;
    modFrame.src = 'about:blank';
    form.hidden = false;
    main.querySelector('.fluid-mod.is-editing')?.classList.remove('is-editing');
  }
  // form of an ordinary module (fields of the core) in the sidebar
  function modForm(html) {
    modMode = 'native';
    modFrame.hidden = true;
    form.hidden = false;
    form.innerHTML = html;
    window.BlocksForm?.init(form, () => {});
    tiptapUp(form);
    panel.hidden = false;
    form.querySelectorAll('textarea.rex-input').forEach(grow);
    form.querySelector('input:not([type=hidden]),textarea,select')?.focus({ preventScroll: true });
    document.documentElement.classList.add('blocks-panel-open');
  }
  // ordinary module from the block library: form first, the slice is added with „Übernehmen“
  async function modOpenNew(item) {
    if (!claim(panel)) return;
    if (!panel.hidden) await cancelPanel();
    const after = insertAfter?.dataset.block || insertAfter?.dataset.fluidSlice || 0;
    let res;
    try { res = await api('module_new', { module: item.dataset.key, after }); } catch (err) { say(err.message, true); return; }
    modId = 0;
    $('[data-panel-title]').textContent = item.querySelector('strong')?.textContent || t('module');
    $('[data-panel-vis]').hidden = true;
    modForm(res.html);
    modNew = { key: item.dataset.key, after };
  }
  // ordinary module with an own input(): the core's „add“ form in the frame. The core inserts before slice_id
  // (-1 = at the end), so the slot is the next top-level block after the chosen one.
  async function modOpenNewFrame(item) {
    if (!claim(panel)) return;
    if (!panel.hidden) await cancelPanel();
    const top = [...main.querySelectorAll('[data-block]')].filter((x) => !x.parentElement.closest('[data-block]'));
    const from = insertAfter ? (insertAfter.closest('[data-block]:not([data-lay-col] *)') || insertAfter) : null;
    const next = from ? top[top.indexOf(from) + 1] : top[0];
    modId = 0;
    modLoads = 0;
    modMode = 'frame';
    $('[data-panel-title]').textContent = item.querySelector('strong')?.textContent || t('module');
    $('[data-panel-vis]').hidden = true;
    const u = new URL(unamp(cfg.backendUrl), location.href);
    u.searchParams.delete('mode');
    u.searchParams.set('function', 'add');
    u.searchParams.set('module', item.dataset.key);
    u.searchParams.set('slice_id', String(next ? +next.dataset.block : -1));
    u.searchParams.set('content_section_id', String((next || from)?.dataset.section || '1'));
    u.searchParams.set('fluid_frame', '1');
    form.hidden = true;
    modFrame.hidden = false;
    modFrame.src = u.href;
    panel.hidden = false;
    document.documentElement.classList.add('blocks-panel-open');
  }
  async function refreshSlice(id) {
    try {
      const res = await fetch(location.href, { credentials: 'same-origin' });
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      const fresh = doc.querySelector(`[data-fluid-slice="${id}"]`), old = main.querySelector(`[data-fluid-slice="${id}"]`);
      if (fresh && old) {
        old.replaceWith(fresh);
        initModules(fresh.parentElement);
        initEditables(fresh);
        if (modMode) fresh.classList.add('is-editing');
      }
    } catch { /* up to date on next load */ }
  }
  main.addEventListener('click', async (e) => {
    const b = e.target.closest?.('.fluid-mod__btn');
    if (!b) return;
    e.preventDefault();
    e.stopPropagation();
    if (!claim(panel)) return;
    if (!panel.hidden) await cancelPanel();
    const el = b.closest('[data-fluid-slice]');
    // texts typed directly into this module are saved first, the form starts with them
    if (dirty.has(el.dataset.fluidSlice) && !(await saveAll())) return;
    el.classList.add('is-editing');
    modId = +el.dataset.fluidSlice;
    modLoads = 0;
    $('[data-panel-title]').textContent = el.dataset.label;
    $('[data-panel-vis]').hidden = true;
    // first in fluid's form (core field types), otherwise the core's form in the frame
    let res = null;
    try { res = await api('module_form', { slice: modId }); } catch (err) { say(err.message, true); el.classList.remove('is-editing'); return; }
    if (res.html) {
      modForm(res.html);
    } else {
      modMode = 'frame';
      const u = new URL(unamp(cfg.backendUrl), location.href);
      u.searchParams.delete('mode');
      u.searchParams.set('slice_id', String(modId));
      u.searchParams.set('content_section_id', el.dataset.section || '1');
      u.searchParams.set('function', 'edit');
      u.searchParams.set('fluid_frame', '1');
      u.hash = 'slice' + modId;
      form.hidden = true;
      modFrame.hidden = false;
      modFrame.src = u.href;
      panel.hidden = false;
    }
    document.documentElement.classList.add('blocks-panel-open');
    el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });
  /** Output of an ordinary module (wrapper with data-fluid-slice) from the current page, null if missing */
  async function plainFromPage(id) {
    const page = new DOMParser().parseFromString(await (await fetch(location.href, { credentials: 'same-origin' })).text(), 'text/html');
    const el = page.querySelector(`[data-fluid-slice="${id}"]`);
    return el ? document.adoptNode(el) : null;
  }
  // „Übernehmen“ of the sidebar: submit the core's form („Block speichern“)
  async function modApply() {
    if ('native' === modMode && modNew) {
      const fd = new FormData(form);
      fd.append('module', modNew.key);
      fd.append('after', String(modNew.after));
      try {
        const res = await api('module_add', fd);
        const page = new DOMParser().parseFromString(await (await fetch(location.href, { credentials: 'same-origin' })).text(), 'text/html');
        const el = page.querySelector(`[data-fluid-slice="${res.slice}"]`);
        closePanel();
        if (el) {
          const node = document.adoptNode(el);
          placeNew(node);
          initModules(node.parentElement);
          emptyHint();
          node.scrollIntoView({ block: 'center', behavior: 'smooth' });
        } else {
          location.reload();
        }
        say(t('module_added'));
      } catch (err) { say(err.message, true); }
      return;
    }
    if ('native' === modMode) {
      const fd = new FormData(form);
      fd.append('slice', String(modId));
      try {
        await api('module_save', fd);
        await refreshSlice(modId);
        closePanel();
        say(t('module_saved'));
      } catch (err) { say(err.message, true); }
      return;
    }
    try {
      const btn = modFrame.contentDocument?.querySelector('#REX_FORM [name="btn_save"]');
      if (!btn) { say(t('form_not_loaded'), true); return; }
      btn.click();
    } catch { say(t('form_submit_failed'), true); }
  }
  modFrame.addEventListener('load', async () => {
    if ('frame' !== modMode) return;
    let doc;
    try { doc = modFrame.contentDocument; if (!doc || modFrame.contentWindow.location.href === 'about:blank') return; } catch { return; }
    modLoads++;
    const formEl = doc.getElementById('REX_FORM');
    if (1 === modLoads) {
      if (!formEl) say(t('module_form_failed'), true);
      return;
    }
    // Required field or similar: the form comes back with a message – the sidebar stays open
    if (formEl) return;
    if (!modId) { location.reload(); return; }
    await refreshSlice(modId);
    closePanel();
    say(t('module_saved'));
  });

  // ------------------------------------------------------------------ Text directly on the page

  function initEditables(scope) {
    scope.querySelectorAll('[data-edit]').forEach((el) => {
      if (el.closest('[data-blocks-ignore]')) return;
      if (el.dataset.editMode === 'rich') {
        // TipTap starts on the first click or focus (richMount) – until then the element is focusable
        if (!el.classList.contains('rex-tiptap-inline')) el.tabIndex = 0;
        el.dataset.blocksEditable = '';
        return;
      }
      el.contentEditable = 'plaintext-only';
      if (el.contentEditable !== 'plaintext-only') el.contentEditable = 'true';
      el.spellcheck = true;
      el.dataset.blocksEditable = '';
      if (el.tagName === 'A' || el.closest('a')) el.closest('a')?.addEventListener('click', (e) => e.preventDefault());
    });
    // Fields of a record (detail view of the data list, Data\RecordInline): texts directly, everything else by click
    scope.querySelectorAll('[data-rec-field]').forEach((el) => {
      const text = ['text', 'multi'].includes(el.dataset.recKind);
      if (text) {
        el.contentEditable = 'plaintext-only';
        if (el.contentEditable !== 'plaintext-only') el.contentEditable = 'true';
        el.spellcheck = true;
      }
      if (el.tagName !== 'BUTTON') el.dataset.blocksEditable = '';
      el.dataset.recReady = '';
      el.title = text ? t('rec_text_hint', el.dataset.recLabel)
        : el.dataset.recKind === 'check' ? t('rec_check_hint', el.dataset.recLabel) : t('rec_change_hint', el.dataset.recLabel);
    });
  }

  // Records have no draft: every change is saved immediately (API record_field, validated by YForm).
  async function recSave(el, value, rerender) {
    const sec = el.closest('[data-block]');
    el.setAttribute('aria-busy', 'true');
    try {
      const r = await api('record_field', { field: el.dataset.recField, value });
      if (r.url) history.replaceState(history.state, '', r.url + location.search + location.hash);
      // Date, image, choice …: the block is rendered again (formatting, image, dependencies such as the meta line)
      if (rerender && sec?.isConnected) apply(await api('render', { slice: sec.dataset.block }), sec);
      else el.innerHTML = r.html;
      say(t('x_saved', el.dataset.recLabel));
      return true;
    } catch (err) {
      say(err.message, true);
      return false;
    } finally { el.removeAttribute('aria-busy'); }
  }

  // Small input in place: address, email, date, time, number, choice
  const recPop = h(`<form class="recpop" hidden role="dialog" aria-modal="false" aria-labelledby="fluid-recpop-l">
      <label class="recpop__l" id="fluid-recpop-l"></label><div class="recpop__c"></div>
      <div class="recpop__a"><button type="button" class="btn" data-rec-cancel>${et('cancel')}</button><button type="submit" class="btn btn--primary">${et('save')}</button></div>
    </form>`);
  root.append(recPop);
  let recEl = null;
  const recClose = () => { recPop.hidden = true; const el = recEl; recEl = null; el?.focus?.(); };
  const INPUT = { url: 'url', email: 'email', date: 'date', datetime: 'datetime-local', time: 'time', int: 'number', dec: 'number' };
  function recOpen(el) {
    recEl = el;
    const kind = el.dataset.recKind;
    recPop.querySelector('.recpop__l').textContent = el.dataset.recLabel;
    const box = recPop.querySelector('.recpop__c');
    if (kind === 'choice') {
      const opts = JSON.parse(el.dataset.recOptions || '[]');
      const cur = JSON.parse(el.dataset.recValue || '[]');
      box.innerHTML = 'recMany' in el.dataset
        ? `<div class="recpop__opts">${opts.map(([v, l]) => `<label><input type="checkbox" value="${esc(v)}"${cur.includes(v) ? ' checked' : ''}> ${esc(l)}</label>`).join('')}</div>`
        : `<select><option value="">–</option>${opts.map(([v, l]) => `<option value="${esc(v)}"${cur[0] === v ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
    } else {
      box.innerHTML = `<input type="${INPUT[kind]}"${kind === 'dec' ? ' step="any"' : ''}${kind === 'int' ? ' step="1"' : ''} value="${esc(el.dataset.recValue)}">`;
    }
    recPop.hidden = false;
    recPlace();
    box.querySelector('input, select')?.focus({ preventScroll: true });
  }
  // align to the field (below, otherwise above) – also while scrolling
  function recPlace() {
    if (!recEl) return;
    const r = recEl.getBoundingClientRect();
    const w = recPop.offsetWidth, ht = recPop.offsetHeight;
    recPop.style.left = `${Math.max(8, Math.min(r.left, innerWidth - w - 8))}px`;
    recPop.style.top = `${r.bottom + 8 + ht < innerHeight ? r.bottom + 8 : Math.max(8, r.top - ht - 8)}px`;
  }
  recPop.addEventListener('submit', async (e) => {
    e.preventDefault();
    const el = recEl;
    if (!el) return;
    const kind = el.dataset.recKind;
    const value = kind === 'choice' && 'recMany' in el.dataset
      ? JSON.stringify([...recPop.querySelectorAll('.recpop__opts input:checked')].map((i) => i.value))
      : recPop.querySelector('input, select').value;
    if (await recSave(el, value, true)) recClose();
  });
  recPop.querySelector('[data-rec-cancel]').addEventListener('click', recClose);
  recPop.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); recClose(); } });
  document.addEventListener('pointerdown', (e) => { if (recEl && !e.composedPath().includes(recPop)) recClose(); }, true);
  addEventListener('scroll', recPlace, { passive: true });
  addEventListener('resize', recPlace);

  // Click on a field that isn't text: toggle yes/no, pick image/page, otherwise an input
  main.addEventListener('click', async (e) => {
    const el = e.target.closest?.('[data-rec-field]');
    if (!el || ['text', 'multi'].includes(el.dataset.recKind)) {
      // Links in editable texts don't navigate away while editing
      if (el && e.target.closest('a')) e.preventDefault();
      return;
    }
    e.preventDefault();
    e.stopPropagation();
    const kind = el.dataset.recKind;
    if (kind === 'check') { await recSave(el, el.dataset.recValue === '1' ? '0' : '1', true); return; }
    if (kind === 'media' || kind === 'article') {
      const picked = await window.BlocksPick?.pick(kind === 'media' ? 'media' : 'link', { types: el.dataset.recTypes ? el.dataset.recTypes.split(',') : [], value: el.dataset.recValue ? 'redaxo://' + el.dataset.recValue : '' });
      if (picked) await recSave(el, kind === 'media' ? picked.value : picked.value.replace('redaxo://', ''), true);
      return;
    }
    recOpen(el);
  });

  main.addEventListener('focusin', (e) => {
    const el = e.target.closest?.('[data-rec-field][contenteditable]');
    if (el && el.dataset.recOrig === undefined) el.dataset.recOrig = el.innerText;
  });
  main.addEventListener('keydown', (e) => {
    const el = e.target.closest?.('[data-rec-field][contenteditable]');
    if (!el) return;
    if (e.key === 'Escape') { e.stopPropagation(); el.innerText = el.dataset.recOrig ?? el.innerText; el.blur(); }
    else if (e.key === 'Enter' && !('recMulti' in el.dataset)) { e.preventDefault(); el.blur(); }
  });
  main.addEventListener('focusout', async (e) => {
    const el = e.target.closest?.('[data-rec-field][contenteditable]');
    if (!el || el.dataset.recOrig === undefined) return;
    const orig = el.dataset.recOrig;
    delete el.dataset.recOrig;
    if (el.innerText.trim() === orig.trim()) return;
    if (!(await recSave(el, el.innerText, false))) el.innerText = orig;
  });

  main.addEventListener('input', (e) => {
    const el = e.target.closest?.('[data-edit]');
    const sec = el?.closest('[data-block]');
    if (!el || !sec) return;
    const mode = el.dataset.editMode || 'plain';
    if (mode === 'rich') return;   // TipTap reports its value (rex-tiptap:change)
    const value = mode === 'lines' ? el.innerText.replace(/\n{3,}/g, '\n\n') : el.innerText.replace(/\s*\n\s*/g, ' ');
    const patch = dirty.get(sec.dataset.block) || {};
    patch[el.dataset.edit] = value;
    dirty.set(sec.dataset.block, patch);
    render();
  });

  main.addEventListener('keydown', (e) => {
    const el = e.target.closest?.('[data-edit], [data-rec-field][contenteditable]:not([data-rec-multi])');
    if (el && e.key === 'Enter' && !el.dataset.editMode) e.preventDefault();
    // Single-line fields: End/Home go to the end/start of the whole field – not the visible line (large headings
    // wrap, with hyphenation even mid-word); with Shift it selects
    if (el && !el.dataset.editMode && (e.key === 'End' || e.key === 'Home') && !e.altKey && !e.ctrlKey && !e.metaKey) {
      e.preventDefault();
      const sel = getSelection();
      const r = document.createRange();
      r.selectNodeContents(el);
      r.collapse(e.key === 'Home');
      if (e.shiftKey && sel.rangeCount) sel.extend(r.startContainer, r.startOffset);
      else { sel.removeAllRanges(); sel.addRange(r); }
    }
  });

  main.addEventListener('paste', (e) => {
    const el = e.target.closest?.('[data-edit]');
    if (!el || el.dataset.editMode === 'rich') return;
    e.preventDefault();
    const text = e.clipboardData.getData('text/plain');
    document.execCommand('insertText', false, el.dataset.editMode ? text : text.replace(/\s*\n\s*/g, ' '));
  });

  // „Ziel bearbeiten“ (TargetEdit) on cards: open the page in edit mode – resolve unsaved changes first.
  // Records (additionally .fdl-edit) are opened by the YForm form overlay further below.
  main.addEventListener('click', async (e) => {
    const a = e.target.closest('a.cms-target-edit[data-cms-target="page"]');
    if (!a) return;
    e.preventDefault();
    e.stopPropagation();
    if (e.metaKey || e.ctrlKey) { window.open(a.href, '_blank', 'noopener'); return; }
    if (dirty.size) {
      const r = await ask({ title: t('unsaved_changes'), body: t('switch_page_save_ask'), ok: t('save'), cancel: t('keep_editing'), alt: t('discard') });
      if (r === 'alt') dirty.clear();
      else if (r !== true || !(await saveAll())) return;
    }
    location.href = a.href;
  }, true);

  // Don't trigger links and forms in the content in edit mode
  main.addEventListener('click', (e) => {
    const sec = e.target.closest('[data-block]');
    if (e.target.closest('a[href]') && sec) e.preventDefault();
    if (sec) select(sec);
  }, true);
  main.addEventListener('submit', (e) => e.preventDefault(), true);

  async function saveAll() {
    if (!dirty.size) return true;
    busy++;
    render();
    try {
      for (const [id, patch] of [...dirty]) {
        const sec = main.querySelector(`section[data-block="${id}"]`);
        const res = await api('save', { slice: id, patch });
        dirty.delete(id);
        if (sec && !sec.contains(document.activeElement)) apply(res, sec);
      }
      say(t('saved'));
      return true;
    } catch (err) {
      say(err.message, true);
      return false;
    } finally {
      busy--;
      render();
    }
  }

  $('[data-save]').addEventListener('click', () => saveAll());

  // ------------------------------------------------------------------ undo / redo (element actions, Undo.php)
  // Text typed in a field has its own undo (in the field); these buttons and Cmd/Ctrl+Z outside of fields undo
  // whole steps: insert, delete, move, layout, online/offline, saved contents. The page is reloaded afterwards.
  async function undoRedo(dir) {
    if (busy || !state.history?.[dir]) return;
    if (!panel.hidden) await cancelPanel();
    if (dirty.size && !(await saveAll())) return;
    busy++;
    render();
    try {
      const res = await api(dir);
      if (res.message) sessionStorage.setItem('fluid-say', res.message);
      location.reload();
    } catch (err) {
      say(err.message, true);
      // the history may have been dropped (changed meanwhile): fetch the state again
      api('versions').catch(() => {});
    } finally {
      busy--;
      render();
    }
  }
  $('[data-undo]')?.addEventListener('click', () => undoRedo('undo'));
  $('[data-redo]')?.addEventListener('click', () => undoRedo('redo'));
  root.querySelectorAll('[data-menu-undo]').forEach((b) => b.addEventListener('click', () => { menu.hidden = true; undoRedo(b.dataset.menuUndo); }));
  {
    const msg = sessionStorage.getItem('fluid-say');
    if (msg) { sessionStorage.removeItem('fluid-say'); say(msg); }
  }
  document.addEventListener('keydown', (e) => {
    if (!cfg.editing || cfg.guest || !(e.metaKey || e.ctrlKey) || e.altKey) return;
    const key = e.key.toLowerCase();
    if (key !== 'z' && !(key === 'y' && e.ctrlKey && !e.metaKey)) return;
    // inside a field, text editor or dialog: its own undo
    const target = e.composedPath()[0];
    if (target?.isContentEditable || target?.closest?.('input, textarea, select, [contenteditable], dialog[open]')) return;
    if (!picker.hidden || !panel.hidden) return;
    e.preventDefault();
    undoRedo(key === 'y' || e.shiftKey ? 'redo' : 'undo');
  });
  document.addEventListener('keydown', (e) => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      if (!panel.hidden) applyPanel();
      else saveAll();
    }
    // an editor (menu, toolbar, dialog) has already handled Esc
    if (e.key === 'Escape' && !e.defaultPrevented && !e.target.closest?.('dialog[open]')) {
      if (!picker.hidden) closePicker();
      else if (!panel.hidden) cancelPanel();
    }
  });
  window.addEventListener('beforeunload', (e) => {
    if (dirty.size) e.preventDefault();
  });

  $('[data-publish]').addEventListener('click', async () => {
    if ($('[data-publish]').getAttribute('aria-disabled') === 'true') return;
    if (!(await saveAll())) return;
    busy++;
    render();
    try {
      const res = await api('publish');
      say(res.message || t('published'));
    } catch (err) {
      say(err.message, true);
    } finally {
      busy--;
      render();
    }
  });

  root.querySelector('[data-discard]')?.addEventListener('click', async () => {
    if (!(await ask({ title: t('discard_draft'), body: t('discard_draft_body'), ok: t('discard'), danger: true }))) return;
    dirty.clear();
    await api('discard').catch((err) => say(err.message, true));
    location.reload();
  });

  // ------------------------------------------------------------------ Block bar and „+“

  function replace(sec, html) {
    sec.querySelectorAll('.rex-tiptap-inline').forEach((n) => window.RexTiptap?.get?.(n)?.destroy());
    const el = h(html);
    const ids = [sec, ...sec.querySelectorAll('[data-block]')].map((x) => x.dataset.block);
    sec.replaceWith(el);
    // Run the scripts of the newly rendered block (innerHTML doesn't run them) and notify kit scripts
    el.querySelectorAll('script').forEach((old) => {
      const n = document.createElement('script');
      for (const a of old.attributes) n.setAttribute(a.name, a.value);
      n.textContent = old.textContent;
      old.replaceWith(n);
    });
    document.dispatchEvent(new CustomEvent('fluid:rendered', { detail: { block: el } }));
    initEditables(el);
    initColumns(el);
    initHandles(el.closest('section[data-block]') || el);
    // Re-resolve references to replaced blocks (also column blocks of a newly rendered layout)
    const again = (old) => (old && ids.includes(old.dataset.block) ? byId(old.dataset.block) : old);
    current = again(current);
    if (selected && ids.includes(selected.dataset.block)) { const s2 = byId(selected.dataset.block); selected = null; select(s2); }
    panelBlock = again(panelBlock);
    panelBlock?.setAttribute('data-blocks-panel', '');
    place();
    return el;
  }

  /** Insert the server response: `target` = block being replaced (the whole layout when changing columns) */
  function apply(res, sec) {
    const wasChild = sec.hasAttribute('data-col');
    const target = byId(res.target) || sec;
    const el = replace(target, res.html);
    if (sec.isConnected && !el.contains(sec) && sec !== el) sec.remove();   // moved into a column: remove the old position
    if (wasChild && el.tagName === 'SECTION' && el.dataset.block === sec.dataset.block) location.reload();   // Leaving the layout
    return el;
  }

  function select(sec) {
    if (selected === sec) return;
    selected?.removeAttribute('data-blocks-selected');
    selected = sec;
    sec?.setAttribute('data-blocks-selected', '');
    current = sec;
    place();
  }

  main.addEventListener('mouseover', (e) => {
    if (!panel.hidden) return;
    const sec = e.target.closest('[data-block]');
    if (sec && sec !== current && !addbtn.hidden) {
      const a = addbtn.getBoundingClientRect();
      if (Math.hypot(e.clientX - (a.left + a.width / 2), e.clientY - (a.top + a.height / 2)) < 56) return;
    }
    if (sec && sec !== current) {
      current = sec;
      place();
    }
  });

  function place() {
    const sec = panel.hidden ? current : panelBlock;
    if (!sec || !sec.isConnected) {
      blockbar.hidden = addbtn.hidden = true;
      return;
    }
    const r = sec.getBoundingClientRect();
    const barH = bar.offsetHeight;
    blockbar.hidden = r.bottom < barH + 40 || r.top > innerHeight - 40;
    blockbar.style.top = `${Math.max(r.top + 8, barH + 8)}px`;
    // Nested (column of a layout): path „Layout › Spalte n/m · Block“, „Layout ›“ selects the layout
    const col = sec.closest('[data-lay-col]');
    const parentSec = col?.parentElement?.closest('[data-block]') || null;
    const cols = col ? col.parentElement.querySelectorAll(':scope > [data-lay-col]').length : 0;
    $('[data-bb-label]').textContent = (col ? t('column_x', col.dataset.layCol, cols) + ' · ' : '') + (sec.dataset.label || sec.dataset.type);
    // ordinary REDAXO module: pill „Modul“ in front of the name (elements have none)
    $('[data-bb-kind]').hidden = !sec.hasAttribute('data-plain');
    const pb = $('[data-bb-parent]');
    pb.hidden = !parentSec;
    pb.onclick = parentSec ? () => { select(parentSec); parentSec.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } : null;
    const offline = sec.hasAttribute('data-offline');
    const st = $('[data-bb-status]');
    // Record blocks: no online toggle, no columns
    st.toggleAttribute('data-noperm', sec.hasAttribute('data-record') || !may('publishSlice'));
    st.textContent = offline ? t('offline') : t('online');
    st.classList.toggle('is-off', offline);
    // Locked blocks and blocks without module permission (data-readonly, Klxm\Fluid\Lock): visible and movable, not editable
    const ro = sec.dataset.readonly || '';
    const lockEl = $('[data-bb-lock]');
    lockEl.hidden = !ro && !sec.hasAttribute('data-locked');
    $('[data-bb-lock-text]').textContent = ro === 'perm' ? t('no_permission') : t('locked');
    lockEl.title = ro === 'perm' ? t('lock_perm_hint')
      : ro ? t('lock_hint') : t('lock_hint_allowed');
    $('[data-bb-edit]').toggleAttribute('data-noperm', !!ro);
    $('[data-bb-delete]').toggleAttribute('data-noperm', !!ro);
    if (ro) st.setAttribute('data-noperm', '');
    const sib = siblings(sec);
    const i = sib.indexOf(sec);
    $('[data-bb-up]').disabled = i <= 0;
    $('[data-bb-down]').disabled = i === sib.length - 1;
    // on the right of the block like the slice bar in the REDAXO backend – only now, the width depends on label and buttons
    const bw = blockbar.offsetWidth;
    blockbar.style.left = `${Math.max(8, Math.min(innerWidth - bw - 8, r.right - bw - 8))}px`;
    // Layout: bar above the block when there is room – inside it would cover „+ Block in diese Spalte“ of the last column
    const isLayout = !!sec.querySelector(':scope > .lay-grid, :scope > .wrap > .lay-grid, .lay-grid[data-lay-w]');
    if (isLayout && r.top - blockbar.offsetHeight - 6 >= barH + 8) {
      blockbar.style.top = `${r.top - blockbar.offsetHeight - 6}px`;
    }
    // „+“ at the bottom edge of the block – for tall blocks at the bottom of the window while the block is visible;
    // in a layout at the left edge: the width grips between the columns sit in the middle
    addbtn.hidden = !panel.hidden || r.bottom < barH || r.top > innerHeight;
    addbtn.style.top = `${Math.min(r.bottom - 18, innerHeight - 52)}px`;
    addbtn.style.left = `${isLayout ? r.left + 12 : r.left + r.width / 2 - 18}px`;
  }
  window.addEventListener('scroll', place, { passive: true });
  window.addEventListener('resize', place);

  const target = () => (panel.hidden ? current : panelBlock);

  // ordinary module: its own form (button „✎ … bearbeiten“), fluid block: the sidebar of fluid
  const editBlock = (sec) => (sec.hasAttribute('data-plain') ? sec.querySelector(':scope > .fluid-mod__btn')?.click() : openPanel(sec));
  $('[data-bb-edit]').addEventListener('click', () => target() && editBlock(target()));

  async function move(dir) {
    const sec = target();
    if (!sec) return;
    try {
      await saveAll();
      await api('move', { slice: sec.dataset.block, dir });
      const sib = siblings(sec);
      const other = sib[sib.indexOf(sec) + (dir === 'up' ? -1 : 1)];
      if (other) {
        dir === 'up' ? other.before(sec) : other.after(sec);
        sec.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      }
      place();
    } catch (err) {
      say(err.message, true);
    }
  }
  $('[data-bb-up]').addEventListener('click', () => move('up'));
  $('[data-bb-down]').addEventListener('click', () => move('down'));

  $('[data-bb-status]').addEventListener('click', async () => {
    const sec = target();
    if (!sec) return;
    try {
      const res = await api('status', { slice: sec.dataset.block });
      if (res.plain) {
        sec.toggleAttribute('data-offline', !res.online);   // ordinary module: same output, only the marking
        place();
      } else {
        apply(res, sec);
      }
      say(res.online ? t('block_online') : t('block_offline'));
    } catch (err) {
      say(err.message, true);
    }
  });

  $('[data-bb-delete]').addEventListener('click', async () => {
    const sec = target();
    if (!sec) return;
    if (!(await ask({ title: t('delete_named_q', sec.dataset.label), body: sec.hasAttribute('data-record') ? t('block_delete_record') : t('block_delete_draft'), ok: t('delete'), danger: true }))) return;
    try {
      const res = await api('delete', { slice: sec.dataset.block });
      if (res.reload) { location.reload(); return; }
      dirty.delete(sec.dataset.block);
      if (panelBlock === sec) closePanel();
      sec.remove();
      current = selected = null;
      place();
      emptyHint();
    } catch (err) {
      say(err.message, true);
    }
  });

  // ------------------------------------------------------------------ Insert block

  let insertAfter = null;
  let insertCol = 0;
  let insertInto = null;   // .lay-col to insert into

  function openPicker(after, col = 0, into = null) {
    insertAfter = after;
    insertCol = col;
    insertInto = into;
    const list = $('[data-picker-list]');
    const groups = {};
    // Record blocks (field „Fluid-Blöcke“): only the blocks allowed in the field
    const allowed = after?.closest?.('[data-record-blocks]')?.dataset.allowed?.split(',');
    const mods = cfg.modules.filter((m) => (!col || m.nestable) && (!allowed || allowed.includes(m.key)));
    mods.forEach((m) => (groups[m.group] ||= []).push(m));
    // Order as in KLXM Studio: „Häufig verwendet“ (most occurrences on the website, otherwise common basic blocks), then
    // the groups in a fixed order. When searching the favorites are left out (they are also in their group).
    const keys = new Set(mods.map((m) => m.key));
    const used = Object.keys(cfg.usage || {}).filter((k) => keys.has(k));
    const basics = ['richtext', 'media_text', 'cards', 'hero', 'cta', 'features'].map((t) => mods.find((m) => m.key.endsWith('.' + t))?.key).filter(Boolean);
    const favs = mods.length > 8 ? (used.length >= 3 ? used : [...used, ...basics.filter((k) => !used.includes(k))]).slice(0, 6) : [];
    const ORDER = cfg.groupOrder || [];   // block groups in the editor's language (Toolbar)
    const rank = (g) => (ORDER.indexOf(g) + 1) || 99;
    const item = (m, fav = false) => `<button type="button" role="option" class="picker__item${fav ? ' picker__item--fav' : ''}"${m.native ? ' data-native' : ''}${m.frame ? ' data-frame' : ''} data-key="${esc(m.key)}" data-q="${esc((m.label + ' ' + m.help).toLowerCase())}"><strong>${esc(m.label)}${m.native ? ` <span class="picker__kind" title="${et('module_pill_hint')}" aria-label="${et('module')}">${et('module_pill')}</span>` : ''}</strong>${m.help ? `<span>${esc(m.help)}</span>` : ''}</button>`;
    list.innerHTML = (favs.length ? `<p class="picker__group picker__group--fav">${et('frequently_used')}</p>` + favs.map((k) => item(mods.find((m) => m.key === k), true)).join('') : '')
      + Object.entries(groups).sort(([a], [b]) => rank(a) - rank(b)).map(([g, ms]) => `<p class="picker__group">${esc(g)}</p>` + ms.map((m) => item(m)).join('')).join('');
    picker.hidden = false;
    const q = $('[data-picker-q]');
    q.value = '';
    q.focus();
  }
  // new element where „+“ was pressed: in the column, behind the block (section) or at the top
  function placeNew(el) {
    if (insertInto && insertAfter?.parentElement === insertInto) insertAfter.after(el);
    else if (insertInto) {
      const btn = insertInto.querySelector(':scope > [data-blocks-coladd]');
      if (btn) btn.before(el); else insertInto.append(el);
    }
    else if (insertAfter?.isConnected) (insertAfter.closest('section[data-block], .fluid-mod') || insertAfter).after(el);
    else main.prepend(el);
    insertInto?.classList.remove('lay-col--empty');
  }
  function closePicker() {
    picker.hidden = true;
  }
  // „+“ below a block: column block → after it in the same column, otherwise as a section after it
  addbtn.addEventListener('click', () => {
    const col = Number(current?.dataset.col || 0);
    openPicker(current, col, col ? current.parentElement : null);
  });
  $('[data-picker-close]').addEventListener('click', closePicker);
  picker.addEventListener('click', (e) => e.target === picker && closePicker());
  $('[data-picker-q]').addEventListener('input', (e) => {
    const q = e.target.value.trim().toLowerCase();
    root.querySelectorAll('.picker__item').forEach((b) => (b.hidden = q !== '' && (b.classList.contains('picker__item--fav') || !b.dataset.q.includes(q))));
    // Group headings only with visible blocks below them
    root.querySelectorAll('.picker__group').forEach((g) => {
      let n = g.nextElementSibling, any = false;
      while (n && !n.matches('.picker__group')) { if (!n.hidden) any = true; n = n.nextElementSibling; }
      g.hidden = !any;
    });
  });
  $('[data-picker-list]').addEventListener('click', async (e) => {
    const item = e.target.closest('.picker__item');
    if (!item) return;
    closePicker();
    if (item.hasAttribute('data-native')) {
      try { await saveAll(); } catch (err) { say(err.message, true); return; }
      item.hasAttribute('data-frame') ? modOpenNewFrame(item) : modOpenNew(item);
      return;
    }
    try {
      await saveAll();
      const res = await api('add', { module: item.dataset.key, after: insertAfter?.dataset.block || insertAfter?.dataset.fluidSlice || insertAfter?.dataset.recordAdd || 0, col: insertCol });
      const el = h(res.html);
      placeNew(el);
      initEditables(el);
      emptyHint();
      el.scrollIntoView({ block: 'center', behavior: 'smooth' });
      select(el);
      if (!el.dataset.readonly) editBlock(el);
    } catch (err) {
      say(err.message, true);
    }
  });

  function emptyHint() {
    let hint = main.querySelector('[data-blocks-empty]');
    if (blocks().length) {
      hint?.remove();
      return;
    }
    if (!hint) {
      hint = document.createElement('div');
      hint.dataset.blocksEmpty = '';
      // in another language: copy the content of a filled language, then translate
      const sources = may('copyContent') ? (cfg.languages || []).filter((l) => !l.current && !l.empty) : [];
      hint.innerHTML = `<p>${et('no_blocks')}</p><button type="button" data-first>+ ${et('insert_first_block')}</button>`
        + sources.map((l) => `<button type="button" data-lang-copy="${l.id}">${et('copy_content_from', l.name)}</button>`).join('');
      hint.querySelector('[data-first]').addEventListener('click', () => openPicker(null));
      hint.querySelectorAll('[data-lang-copy]').forEach((b) => b.addEventListener('click', async () => {
        b.disabled = true;
        try {
          const res = await api('lang_copy', { from: b.dataset.langCopy });
          say(res.message);
          location.reload();
        } catch (err) { b.disabled = false; say(err.message, true); }
      }));
      // Post page: below the post header
      const ph = main.querySelector(':scope > .post-head');
      if (ph) ph.after(hint); else main.prepend(hint);
    }
  }

  // „+ Block in diese Spalte“ in every column of a layout (light DOM, style in editor.css)
  function initColumns(scope) {
    const cols = scope.matches?.('[data-lay-col]') ? [scope] : [...scope.querySelectorAll('[data-lay-col]')];
    cols.forEach((col) => {
      if (col.querySelector(':scope > [data-blocks-coladd]')) return;
      const b = document.createElement('button');
      b.type = 'button';
      b.dataset.blocksColadd = '';
      b.textContent = '+ ' + t('block_into_column');
      b.addEventListener('click', (e) => {
        e.stopPropagation();
        const layout = col.closest('[data-layout]');
        openPicker(layout, Number(col.dataset.layCol), col);
      });
      col.append(b);
    });
  }

  // ------------------------------------------------------------------ Sidebar: all fields

  let original = '';
  let previewTimer = 0;
  let previewSeq = 0;
  const form = $('[data-panel-form]');
  // Multi-line fields grow with the text (up to half the screen height) – no scrolling inside the field on phones
  const grow = (ta) => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight + 2, Math.round(innerHeight * 0.5)) + 'px'; };

  async function openPanel(sec) {
    if (!claim(panel)) return;
    if (dirty.has(sec.dataset.block) && !(await saveAll())) return;
    if (!panel.hidden && panelBlock !== sec) await cancelPanel();
    try {
      const res = await api('form', { slice: sec.dataset.block });
      panelBlock = sec;
      original = sec.outerHTML;
      $('[data-panel-title]').textContent = res.label;
      showVisibility(sec);
      form.innerHTML = res.html;
      window.BlocksForm?.init(form, schedulePreview);
      tiptapUp(form);
      panel.hidden = false;
      form.querySelectorAll('textarea.rex-input, textarea.form-control').forEach(grow);   // the field has a height only once visible
      document.documentElement.classList.add('blocks-panel-open');
      sec.setAttribute('data-blocks-panel', '');
      sec.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      place();
      form.querySelector('input:not([type=hidden]),textarea,select')?.focus({ preventScroll: true });
    } catch (err) {
      say(err.message, true);
    }
  }

  // Visibility at the top of the sidebar (like KLXM Studio): toggles immediately without discarding the form input
  function showVisibility(sec) {
    const box = $('[data-panel-vis]');
    box.hidden = sec.hasAttribute('data-record') || !may('publishSlice');
    const off = sec.hasAttribute('data-offline');
    $('[data-panel-visible]').checked = !off;
    $('[data-panel-vis-note]').hidden = !off;
    box.classList.toggle('is-off', off);
  }
  $('[data-panel-visible]').addEventListener('change', async (e) => {
    const sec = panelBlock;
    if (!sec) return;
    try {
      const res = await api('status', { slice: sec.dataset.block });
      // Keep the preview in the block, only toggle the marker – also in the state for „Abbrechen“
      sec.toggleAttribute('data-offline', !res.online);
      const o = h(original);
      o.toggleAttribute('data-offline', !res.online);
      original = o.outerHTML;
      showVisibility(sec);
      place();
      say(res.online ? t('block_online') : t('block_offline'));
    } catch (err) {
      e.target.checked = !e.target.checked;
      say(err.message, true);
    }
  });

  function closePanel() {
    modReset();
    panel.hidden = true;
    form.innerHTML = '';
    panelBlock?.removeAttribute('data-blocks-panel');
    panelBlock = null;
    document.documentElement.classList.remove('blocks-panel-open');
    place();
  }

  async function cancelPanel() {
    if (modMode) { closePanel(); return; }
    clearTimeout(previewTimer);
    previewSeq++;
    if (panelBlock && original) replace(panelBlock, original);
    closePanel();
  }

  async function applyPanel() {
    if (modMode) { modApply(); return; }
    if (!panelBlock) return;
    clearTimeout(previewTimer);
    previewSeq++;
    const fd = new FormData(form);
    fd.append('slice', panelBlock.dataset.block);
    busy++;
    render();
    try {
      const res = await api('save', fd);
      const sec = panelBlock;
      closePanel();
      apply(res, sec);
      say(t('saved'));
    } catch (err) {
      say(err.message, true);
    } finally {
      busy--;
      render();
    }
  }

  $('[data-panel-close]').addEventListener('click', cancelPanel);
  $('[data-panel-cancel]').addEventListener('click', cancelPanel);
  $('[data-panel-apply]').addEventListener('click', applyPanel);

  function schedulePreview() {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(async () => {
      if (!panelBlock) return;
      const seq = ++previewSeq;
      const fd = new FormData(form);
      fd.append('slice', panelBlock.dataset.block);
      try {
        const res = await api('preview', fd);
        if (seq === previewSeq && panelBlock) replace(byId(res.target) || panelBlock, res.html);
      } catch (err) {
        say(err.message, true);
      }
    }, 350);
  }

  form.addEventListener('input', (e) => { if (e.target.matches?.('textarea.rex-input, textarea.form-control')) grow(e.target); schedulePreview(); });
  form.addEventListener('change', () => schedulePreview());
  form.addEventListener('click', (e) => e.target.closest('[data-blocks-add]') && setTimeout(() => tiptapUp(form)));

  // ------------------------------------------------------------------ Edit images (Addon image_editor, optional)

  // Buttons at the image: „nur hier“ (fluid, ImagePlace) and the actions of dialogs for images (#[AsFluidDialog],
  // e.g. image_editor). Dialogs run via window.fluid.runDialog (form.js) – inside this shadow layer.
  const imageDialogs = (cfg.dialogs || []).filter((d) => d.targets.includes('image'));
  const ieBtn = h(`<div class="iebtn" hidden>
      <button type="button" data-ie="place" title="${et('ie_place_hint')}">◧ ${et('ie_place')}</button>
      ${imageDialogs.flatMap((d) => d.config.actions.map((a) => `<button type="button" data-ie="dialog" data-dialog="${esc(d.key)}" data-action="${esc(a.key)}"${a.needs ? ` data-needs="${esc(a.needs)}"` : ''} title="${esc(a.hint || a.label)}">${a.symbol ? esc(a.symbol) + ' ' : ''}${esc(a.label)}</button>`)).join('')}
    </div>`);
  root.append(ieBtn);
  let ieImg = null;
  (window.fluid ||= {}).layer = { root: layer, addStyle: (url) => root.append(h(`<link rel="stylesheet" href="${esc(url)}">`)) };
  // Image under the pointer – even if a layer lies above it (whole card as link with ::after, gradient, caption);
  // then mouseover never hits the <img> (like KLXM Studio _media.js imgAt)
  const IMG = 'img[data-ie-file], img[data-img-path]';
  const imgAt = (e) => e.target.closest?.(IMG) || document.elementsFromPoint(e.clientX, e.clientY).find((x) => x.matches?.(IMG)) || null;
  let ieRaf = 0;
  main.addEventListener('mousemove', (e) => {
    if (ieRaf || !ipPop.hidden) return;
    ieRaf = requestAnimationFrame(() => { ieRaf = 0; showIe(imgAt(e)); });
  }, { passive: true });
  function showIe(img) {
    if (!img || img === ieImg) return;
    ieImg = img;
    // Medium (dialogs for images) and „nur hier“ (field path, not for locked blocks)
    const media = imageDialogs.length > 0 && !!img.dataset.ieFile;
    const here = !!img.dataset.imgPath && !img.closest('[data-block]')?.dataset.readonly;
    ieBtn.querySelector('[data-ie="place"]').hidden = !here;
    ieBtn.querySelectorAll('[data-ie="dialog"]').forEach((b) => { b.hidden = !media || (b.dataset.needs === 'ratio' && !img.dataset.ieRatio); });
    ieBtn.hidden = !media && !here;
    if (ieBtn.hidden) return;
    const r = img.getBoundingClientRect();
    let top = Math.max(bar.offsetHeight + 8, r.top + 10);
    const left = Math.max(8, r.right - ieBtn.offsetWidth - 10);
    // the block bar sits at the top right of the block – if the image is there, the button moves below it
    if (!blockbar.hidden) {
      const b = blockbar.getBoundingClientRect();
      if (left < b.right && left + ieBtn.offsetWidth > b.left && top < b.bottom && top + ieBtn.offsetHeight > b.top) top = b.bottom + 6;
    }
    ieBtn.style.top = `${top}px`;
    ieBtn.style.left = `${left}px`;
  }
  window.addEventListener('scroll', () => { ieBtn.hidden = true; ieImg = null; }, { passive: true });
  ieBtn.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-ie]');
    const which = btn?.dataset.ie;
    const img = ieImg;
    const sec = img?.closest('[data-block]');
    // images of the template (post header …) lie outside blocks: the dialogs work there too, only „nur hier“ needs a block
    if (!which || !img || (!sec && which === 'place')) return;
    ieBtn.hidden = true;
    ieImg = null;
    if (which === 'place') {
      ipOpen(img, sec);
      return;
    }
    try {
      const dialog = imageDialogs.find((d) => d.key === btn.dataset.dialog);
      if (!dialog) return;
      const item = await window.fluid.runDialog(dialog, btn.dataset.action, { file: img.dataset.ieFile, ratio: img.dataset.ieRatio || '', element: img });
      if (!item) return;
      if (!sec) {
        // no block to render again: reload the page (unless there are unsaved changes)
        if (!dirty.size) { sessionStorage.setItem('fluid-say', t('image_saved')); location.reload(); return; }
        say(t('image_saved'));
        return;
      }
      const res = await api('render', { slice: sec.dataset.block });
      apply(res, sec);
      say(t('image_saved'));
    } catch (err) {
      say(err.message, true);
    }
  });

  // ------------------------------------------------------------------ Image at this position (Klxm\Fluid\Media\ImagePlace)

  // Preview and saving via the server (action preview, patch „@img:path“) – rendering happens only in PHP.
  // Saved with „Speichern“ together with the other changes (patchBlock).
  const IP = cfg.imagePlace || { effects: [], fits: [] };
  const ipRange = (k, label, min, max) => `<label class="imgpop__r"><span>${label}</span>
      <input type="range" name="${k}" min="${min}" max="${max}" step="${k === 'z' ? 10 : k === 'x' || k === 'y' ? 1 : 10}"><output></output></label>`;
  const ipPop = h(`<form class="recpop imgpop" hidden role="dialog" aria-modal="false" aria-labelledby="fluid-imgpop-l">
      <strong class="recpop__l" id="fluid-imgpop-l">${et('ip_title')}</strong>
      <div class="imgpop__tabs" role="tablist" aria-label="${et('setting')}">
        <button type="button" role="tab" data-ip-tab="fx" aria-selected="true">${et('ip_effect')}</button>
        <button type="button" role="tab" data-ip-tab="fit" aria-selected="false">${et('ip_fit')}</button>
        <button type="button" role="tab" data-ip-tab="crop" aria-selected="false">${et('ip_crop')}</button>
      </div>
      <div data-ip-panel="fx" role="tabpanel">
        <div class="imgpop__opts" role="radiogroup" aria-label="${et('ip_effect')}">
          <label><input type="radio" name="fx" value=""> ${et('ip_as_mediapool')}</label>
          ${IP.effects.map(([v, l]) => `<label><input type="radio" name="fx" value="${esc(v)}"> ${esc(l)}</label>`).join('')}
        </div>
        ${ipRange('s', et('ip_saturation'), 0, 200)}${ipRange('b', et('ip_brightness'), 50, 150)}${ipRange('c', et('ip_contrast'), 50, 150)}
      </div>
      <div data-ip-panel="fit" role="tabpanel" hidden>
        <div class="imgpop__opts" role="radiogroup" aria-label="${et('ip_fit_frame')}">
          ${IP.fits.map(([v, l]) => `<label><input type="radio" name="fit" value="${esc(v)}"> ${esc(l)}</label>`).join('')}
        </div>
        <fieldset class="imgpop__bg" data-ip-bg><legend>${et('ip_background')}</legend>
          <label><input type="radio" name="bg" value=""> ${et('ip_bg_none')}</label>
          <label><input type="radio" name="bg" value="blur"> ${et('ip_bg_blur')}</label>
          <label><input type="radio" name="bg" value="accent"> ${et('ip_bg_accent')}</label>
          <label><input type="radio" name="bg" value="color"> ${et('ip_bg_color')} <input type="color" name="color" value="#ffffff" aria-label="${et('ip_bg_color')}"></label>
        </fieldset>
      </div>
      <div data-ip-panel="crop" role="tabpanel" hidden>
        <p class="imgpop__hint" data-ip-noframe hidden>${et('ip_noframe')}</p>
        <p class="imgpop__hint">${et('ip_crop_hint')}</p>
        ${ipRange('x', et('ip_horizontal'), 0, 100)}${ipRange('y', et('ip_vertical'), 0, 100)}${ipRange('z', et('ip_zoom'), 100, 300)}
      </div>
      <div class="recpop__a"><button type="button" class="btn imgpop__reset" data-ip-reset>${et('reset')}</button>
        <button type="button" class="btn" data-ip-cancel>${et('cancel')}</button><button type="submit" class="btn btn--primary">${et('apply')}</button></div>
    </form>`);
  root.append(ipPop);
  let ip = null;   // { sec, path, before }
  let ipTimer = 0;
  let ipSeq = 0;

  const ipImg = () => ip && byId(ip.sec.dataset.block)?.querySelector(`img[data-img-path="${CSS.escape(ip.path)}"]`);
  const ipValues = () => {
    const f = ipPop.elements;
    const v = { fx: f.fx.value, s: +f.s.value, b: +f.b.value, c: +f.c.value, fit: f.fit.value || 'cover' };
    if (v.fit === 'contain' && f.bg.value) v.bg = f.bg.value === 'color' ? f.color.value : f.bg.value;
    if (+f.x.value !== 50 || +f.y.value !== 50 || +f.z.value !== 100) Object.assign(v, { x: +f.x.value, y: +f.y.value, z: +f.z.value });
    if (!v.fx) delete v.fx;
    return v;
  };
  const ipFill = (v) => {
    const f = ipPop.elements;
    f.fx.value = v.fx || '';
    f.s.value = v.s ?? 100;
    f.b.value = v.b ?? 100;
    f.c.value = v.c ?? 100;
    f.fit.value = v.fit || 'cover';
    const bg = v.bg || '';
    f.bg.value = bg.startsWith('#') ? 'color' : bg;
    if (bg.startsWith('#')) f.color.value = bg;
    f.x.value = v.x ?? 50;
    f.y.value = v.y ?? 50;
    f.z.value = v.z ?? 100;
    ipSync();
  };
  // Slider outputs, background only for „Ganzes Bild“
  function ipSync() {
    ipPop.querySelectorAll('.imgpop__r').forEach((l) => {
      const i = l.querySelector('input');
      const unit = ['x', 'y', 's', 'b', 'c', 'z'].includes(i.name) ? ' %' : '';
      l.querySelector('output').textContent = i.value + unit;
      i.setAttribute('aria-valuetext', i.value + unit);
    });
    ipPop.querySelector('[data-ip-bg]').disabled = ipPop.elements.fit.value !== 'contain';
  }
  const ipTab = (name) => {
    ipPop.querySelectorAll('[data-ip-tab]').forEach((t) => t.setAttribute('aria-selected', String(t.dataset.ipTab === name)));
    ipPop.querySelectorAll('[data-ip-panel]').forEach((p) => { p.hidden = p.dataset.ipPanel !== name; });
  };

  function ipOpen(img, sec) {
    const path = img.dataset.imgPath;
    const pending = dirty.get(sec.dataset.block)?.[`@img:${path}`];
    const before = pending ?? img.dataset.imgPlace ?? '';
    ip = { sec, path, before };
    ipFill(before ? JSON.parse(before) : {});
    ipTab('fx');
    ipPop.querySelector('[data-ip-noframe]').hidden = !!img.dataset.imgFrame;
    ipPop.hidden = false;
    ipPlace();
    ipPop.querySelector('[data-ip-tab="fx"]').focus({ preventScroll: true });
  }
  function ipPlace() {
    const img = ipImg();
    if (!img || ipPop.hidden) return;
    const r = img.getBoundingClientRect();
    const w = ipPop.offsetWidth, ht = ipPop.offsetHeight;
    // next to the image (right, otherwise left) so the preview stays visible
    const left = r.right + 12 + w < innerWidth ? r.right + 12 : r.left - 12 - w > 0 ? r.left - 12 - w : Math.max(8, innerWidth - w - 8);
    ipPop.style.left = `${left}px`;
    ipPop.style.top = `${Math.max(bar.offsetHeight + 8, Math.min(r.top, innerHeight - ht - 8))}px`;
  }
  // Preview from the server: all unsaved changes of the block plus this setting
  async function ipRender(ctx, value) {
    const seq = ++ipSeq;
    const id = ctx.sec.dataset.block;
    try {
      const res = await api('preview', { slice: id, patch: { ...(dirty.get(id) || {}), [`@img:${ctx.path}`]: value } });
      if (seq !== ipSeq) return;
      ctx.sec = apply(res, byId(id) || ctx.sec);
      ipPlace();
    } catch (err) {
      say(err.message, true);
    }
  }
  function ipPreview(value) {
    clearTimeout(ipTimer);
    const ctx = ip;
    ipTimer = setTimeout(() => ctx && ipRender(ctx, value), 200);
  }
  function ipClose(restore) {
    const ctx = ip;
    if (!ctx) return;
    ip = null;
    clearTimeout(ipTimer);
    ipPop.hidden = true;
    if (restore) ipRender(ctx, ctx.before);
  }

  ipPop.addEventListener('click', (e) => {
    const tab = e.target.closest('[data-ip-tab]')?.dataset.ipTab;
    if (tab) ipTab(tab);
  });
  ipPop.querySelector('.imgpop__tabs').addEventListener('keydown', (e) => {
    if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
    const tabs = [...ipPop.querySelectorAll('[data-ip-tab]')];
    const i = (tabs.indexOf(e.target) + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length;
    tabs[i].focus();
    ipTab(tabs[i].dataset.ipTab);
  });
  ipPop.addEventListener('input', () => {
    ipSync();
    ipPreview(JSON.stringify(ipValues()));
  });
  ipPop.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!ip) return;
    // The server removes values equal to the media pool's (ImagePlace::fromArray) – no own comparison needed
    patchBlock(byId(ip.sec.dataset.block) || ip.sec, `@img:${ip.path}`, JSON.stringify(ipValues()));
    ipClose(false);
    say(t('ip_changed'));
  });
  ipPop.querySelector('[data-ip-reset]').addEventListener('click', () => {
    ipFill({});
    ipPreview('');
  });
  ipPop.querySelector('[data-ip-cancel]').addEventListener('click', () => ipClose(true));
  ipPop.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); ipClose(true); } });
  addEventListener('scroll', ipPlace, { passive: true });
  addEventListener('resize', ipPlace);

  // Crop by dragging the image (tab „Ausschnitt“): moving right shows more of the left image edge
  main.addEventListener('pointerdown', (e) => {
    const img = ipImg();
    if (!img || ipPop.hidden || ipPop.querySelector('[data-ip-panel="crop"]').hidden || !document.elementsFromPoint(e.clientX, e.clientY).includes(img)) return;
    e.preventDefault();
    const f = ipPop.elements;
    const start = { x: e.clientX, y: e.clientY, px: +f.x.value, py: +f.y.value };
    const r = img.getBoundingClientRect();
    const move = (ev) => {
      f.x.value = Math.max(0, Math.min(100, Math.round(start.px - ((ev.clientX - start.x) / r.width) * 100)));
      f.y.value = Math.max(0, Math.min(100, Math.round(start.py - ((ev.clientY - start.y) / r.height) * 100)));
      ipSync();
      img.style.objectPosition = `${f.x.value}% ${f.y.value}%`;   // only while dragging, afterwards preview from the server
    };
    const up = () => {
      removeEventListener('pointermove', move);
      removeEventListener('pointerup', up);
      ipPreview(JSON.stringify(ipValues()));
    };
    addEventListener('pointermove', move);
    addEventListener('pointerup', up);
  });

  // ------------------------------------------------------------------ Text editor: TipTap (klxm/tiptap, profile tiptap.fluid)

  const TT = window.RexTiptap;
  // page and media picker of the website for the link dialog (logged-in editors)
  if (TT && window.FrontendPicker) TT.pick = (type, options) => window.FrontendPicker.pick(type, options);
  const ttLoad = () => (TT?.upgrade ? Promise.resolve() : (TT?.load?.() ?? Promise.reject(new Error(t('tiptap_missing')))));
  // stored links: target from data-link back into href (the link dialog then shows the page, not its address)
  const forEditor = (html) => {
    const tpl = document.createElement('template');
    tpl.innerHTML = html;
    tpl.content.querySelectorAll('a[data-link]').forEach((a) => { a.setAttribute('href', a.dataset.link); a.removeAttribute('data-link'); });
    return tpl.innerHTML;
  };
  // fields of the sidebar (textarea[data-tiptap]) – the observer of TipTap does not see this shadow root
  function tiptapUp(scope) {
    if (!scope.querySelector('textarea[data-tiptap]')) return;
    ttLoad().then(() => TT.upgrade(scope)).catch((err) => say(err.message, true));
  }
  // rich text on the page: TipTap inline on the element, started on the first click or focus – the caret goes where
  // the click was
  async function richMount(el, at = null) {
    if (el.classList.contains('rex-tiptap-inline') || el.dataset.ttLoading) return;
    el.dataset.ttLoading = '';
    try {
      await ttLoad();
      const sec = el.closest('[data-block]');
      const inst = TT.inline(el, el.dataset.editProfile || 'tiptap.fluid', { value: el.dataset.editValue ?? (el.dataset.editProfile ? el.innerHTML : forEditor(el.innerHTML)), label: el.dataset.editLabel || t('text') });
      if (!inst) return;
      el.removeAttribute('tabindex');
      el.addEventListener('rex-tiptap:change', (e) => {
        const patch = dirty.get(sec.dataset.block) || {};
        patch[el.dataset.edit] = e.detail.value;
        dirty.set(sec.dataset.block, patch);
        render();
      });
      const view = inst.editor.view;
      const pos = at ? view.posAtCoords({ left: at.x, top: at.y }) : null;
      inst.editor.chain().focus(pos ? pos.pos : 'end').run();
    } catch (err) { say(err.message, true); } finally { delete el.dataset.ttLoading; }
  }
  main.addEventListener('pointerdown', (e) => {
    const el = e.target.closest?.('[data-edit][data-edit-mode="rich"]');
    if (el && !el.classList.contains('rex-tiptap-inline')) { e.preventDefault(); richMount(el, { x: e.clientX, y: e.clientY }); }
  });
  main.addEventListener('focusin', (e) => {
    const el = e.target.closest?.('[data-edit][data-edit-mode="rich"]');
    if (el && e.target === el && !el.classList.contains('rex-tiptap-inline')) richMount(el);
  });
  if (main.querySelector('[data-edit-mode="rich"]')) ttLoad().catch(() => {});   // bundle ready before the first click

  // page data in the template (title, date, author, image of a post …): data-fluid-page="panel,panel" opens the page
  // settings with these sections – only where the page settings are allowed
  if (cfg.editing && $('[data-page-settings]')) {
    const pageTargets = () => document.querySelectorAll('[data-fluid-page]');
    pageTargets().forEach((el) => { el.classList.add('fluid-page-target'); el.tabIndex = 0; el.title = t('page_open'); });
    const openFrom = (el) => openPage?.((el.dataset.fluidPage || '').split(',').map((k) => k.trim()).filter(Boolean));
    document.addEventListener('click', (e) => {
      const el = e.target.closest?.('[data-fluid-page]');
      if (!el || e.target.closest?.('[data-block]')) return;
      e.preventDefault(); e.stopPropagation();
      openFrom(el);
    }, true);
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && e.target.matches?.('[data-fluid-page]')) { e.preventDefault(); openFrom(e.target); }
    });
  }

  // ------------------------------------------------------------------ Blocks: menu ⋯, dragging, clipboard, collapsing

  const CLIP = 'fluid-clipboard';
  const bbMenu = $('.bb__menu');
  const bbMore = $('[data-bb-more]');
  const clip = () => { try { return JSON.parse(localStorage.getItem(CLIP) || 'null'); } catch { return null; } };
  bbMore.addEventListener('click', (e) => {
    e.stopPropagation();
    const sec = target();
    bbMenu.hidden = !bbMenu.hidden;
    bbMore.setAttribute('aria-expanded', String(!bbMenu.hidden));
    const inCol = !!sec?.closest('[data-lay-col]');
    bbMenu.querySelectorAll('[data-col-only]').forEach((b) => { b.hidden = !inCol; });
    const c = clip();
    const paste = bbMenu.querySelector('[data-bb-op="paste"]');
    paste.disabled = !c || inCol;
    paste.textContent = c ? t(c.cut ? 'move_here_x' : 'paste_below_x', c.label) : t('paste_below');
    bbMenu.querySelector('[data-bb-op="duplicate"]').disabled = inCol;
    bbMenu.querySelector('[data-bb-op="cut"]').hidden = !!sec?.dataset.readonly;   // locked: the original would remain
    bbMenu.querySelector('[data-bb-op="collapse"]').textContent = sec?.classList.contains('fluid-collapsed') ? t('expand') : t('collapse');
  });
  document.addEventListener('click', () => { bbMenu.hidden = true; bbMore.setAttribute('aria-expanded', 'false'); });
  // Remember collapsed blocks per page (in this browser only)
  const FOLD = 'fluid-folded-' + cfg.article.id;
  const folded = () => { try { return new Set(JSON.parse(localStorage.getItem(FOLD) || '[]')); } catch { return new Set(); } };
  const setFold = (sec, on) => {
    sec.classList.toggle('fluid-collapsed', on);
    const f = folded();
    on ? f.add(sec.dataset.block) : f.delete(sec.dataset.block);
    try { localStorage.setItem(FOLD, JSON.stringify([...f])); } catch { /* private */ }
  };
  // foldable: fluid blocks and ordinary modules (wrapper .fluid-mod[data-plain])
  const FOLDABLE = 'section[data-block], .fluid-mod[data-plain]';
  const applyFolds = () => { const f = folded(); main.querySelectorAll(FOLDABLE).forEach((s) => s.classList.toggle('fluid-collapsed', f.has(s.dataset.block))); };
  applyFolds();
  main.addEventListener('click', (e) => {
    const sec = e.target.closest?.('.fluid-collapsed');
    if (sec && !e.target.closest('.fluid-handle')) { e.preventDefault(); setFold(sec, false); place(); }
  });
  $('[data-compact]')?.addEventListener('click', () => {
    menu.hidden = true;
    const secs = [...main.querySelectorAll(FOLDABLE)].filter((s) => !s.parentElement.closest('section[data-block]'));
    const on = secs.some((s) => !s.classList.contains('fluid-collapsed'));
    secs.forEach((s) => setFold(s, on));
    say(on ? t('compact_on') : t('compact_off'));
    place();
  });
  bbMenu.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-bb-op]');
    const sec = target();
    if (!b || !sec) return;
    const op = b.dataset.bbOp;
    const top = sec.closest('section[data-block]:not([data-lay-col] *)') || sec;
    try {
      if (op === 'collapse') { setFold(top, !top.classList.contains('fluid-collapsed')); place(); return; }
      await saveAll();
      if (op === 'copy' || op === 'cut') {
        // Cut: like copy, the original is removed only after pasting (BlockOps::finishCut) – same
        // clipboard as in the backend (Backend\BlockOpsApi)
        const res = await api('copy', { slice: sec.dataset.block });
        const entry = { clip: res.clip, label: res.label };
        if (op === 'cut') entry.cut = { article: cfg.article.id, language: cfg.article.language, slice: +sec.dataset.block };
        localStorage.setItem(CLIP, JSON.stringify(entry));
        say(op === 'cut' ? t('block_cut', res.label) : t('block_copied', res.label));
        return;
      }
      if (op === 'left' || op === 'right') {
        const res = await api('col_move', { slice: sec.dataset.block, dir: op });
        const lay = sec.closest('section[data-block]');
        apply(await api('render', { slice: lay.dataset.block }), lay);
        return;
      }
      const res = op === 'duplicate'
        ? await api('duplicate', { slice: top.dataset.block, after: top.dataset.block })
        : await api('paste', { after: top.dataset.block, clip: JSON.stringify(clip()?.clip || null), cut: JSON.stringify(clip()?.cut || null) });
      if (op === 'paste' && clip()?.cut) {
        // moved: the original is removed – the clipboard keeps the content as a copy; reload the page if it was here
        const c = clip();
        const here = c.cut.article === cfg.article.id;
        delete c.cut;
        localStorage.setItem(CLIP, JSON.stringify(c));
        if (here) { location.reload(); return; }
      }
      // ordinary module: no block HTML from the API – take its output from the page (like after „Übernehmen“)
      const el = res.html ? h(res.html) : await plainFromPage(res.slice);
      if (!el) { location.reload(); return; }
      top.after(el);
      initModules(el.parentElement);
      initEditables(el);
      initColumns(el);
      initHandles(el);
      document.dispatchEvent(new CustomEvent('fluid:rendered', { detail: { block: el } }));
      el.scrollIntoView({ block: 'center', behavior: 'smooth' });
      select(el);
      say(op === 'duplicate' ? t('block_duplicated') : t('block_inserted'));
    } catch (err) { say(err.message, true); }
  });

  // Dragging the name in the block bar: reorder sections (layout including columns)
  const dropLine = document.createElement('div');
  dropLine.className = 'fluid-dropline';
  dropLine.hidden = true;
  document.body.append(dropLine);
  let dragSec = null;
  let dropBefore = null;
  const label = $('[data-bb-label]');
  label.addEventListener('dragstart', (e) => {
    const sec = target();
    if (!sec || sec.closest('[data-lay-col]')) { e.preventDefault(); say(t('col_drag_hint'), true); return; }
    dragSec = sec;
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', sec.dataset.block);
    sec.classList.add('fluid-dragging');
  });
  label.addEventListener('dragend', () => { dragSec?.classList.remove('fluid-dragging'); dragSec = null; dropLine.hidden = true; });
  document.addEventListener('dragover', (e) => {
    if (!dragSec) return;
    e.preventDefault();
    // Record blocks only within their list, page blocks not into a record list
    const secs = dragSec.hasAttribute('data-record')
      ? siblings(dragSec)
      : [...main.querySelectorAll('section[data-block]')].filter((s) => !s.closest('[data-lay-col]') && !s.hasAttribute('data-record'));
    dropBefore = secs.find((s) => { const r = s.getBoundingClientRect(); return e.clientY < r.top + r.height / 2; }) || null;
    const ref = dropBefore || secs[secs.length - 1];
    const r = ref.getBoundingClientRect();
    dropLine.hidden = false;
    dropLine.style.top = `${(dropBefore ? r.top : r.bottom) - 2}px`;
  });
  document.addEventListener('drop', async (e) => {
    if (!dragSec) return;
    e.preventDefault();
    const sec = dragSec;
    dropLine.hidden = true;
    if (dropBefore === sec || dropBefore === sec.nextElementSibling) return;
    try {
      await saveAll();
      await api('reorder', { slice: sec.dataset.block, before: dropBefore?.dataset.block || 0 });
      dropBefore ? dropBefore.before(sec) : (sec.hasAttribute('data-record') ? siblings(sec).at(-1) : main.querySelector('section[data-block]:last-of-type'))?.after(sec);
      sec.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      say(t('block_moved'));
      place();
    } catch (err) { say(err.message, true); }
  });

  // ------------------------------------------------------------------ YForm entries (data list)

  // „Bearbeiten“ / „Neuer Eintrag“: YForm form in an overlay (iframe on the same domain; fluid_frame=1 = page without
  // navigation, FluidAddon). „Speichern“ takes YForm back to the list – then the overlay closes; „Übernehmen“ stays
  // in the form. On close the block is rendered again if something was saved.
  const yfo = h(`<dialog class="yfo" aria-labelledby="fluid-yfo-t">
      <div class="yfo__bar"><strong class="yfo__t" id="fluid-yfo-t">${et('record')}</strong>
        <a class="yfo__ext" target="_blank" rel="noopener" title="${et('open_backend')}">${et('backend')} ↗</a>
        <button type="button" class="yfo__x" aria-label="${et('close')}">✕</button></div>
      <iframe class="yfo__f" title="${et('edit_record')}"></iframe>
    </dialog>`);
  root.append(yfo);
  const yfoFrame = yfo.querySelector('iframe');
  let yfoSec = null, yfoSaved = false, yfoLoads = 0;
  const yfoClose = async () => {
    if (yfo.open) yfo.close();
    yfoFrame.src = 'about:blank';
    const sec = yfoSec;
    yfoSec = null;
    if (!yfoSaved || !sec?.isConnected) return;
    try {
      apply(await api('render', { slice: sec.dataset.block }), sec);
      say(t('entry_saved'));
    } catch (err) { say(err.message, true); }
  };
  yfo.querySelector('.yfo__x').addEventListener('click', yfoClose);
  yfo.addEventListener('cancel', (e) => { e.preventDefault(); yfoClose(); });
  yfoFrame.addEventListener('load', () => {
    if (!yfo.open) return;
    let loc, doc;
    try { loc = new URL(yfoFrame.contentWindow.location.href); doc = yfoFrame.contentDocument; } catch { return; }
    if (loc.href === 'about:blank') return;
    yfoLoads++;
    const func = loc.searchParams.get('func');
    // after submitting: success or back in the list
    if (yfoLoads > 1 && (!['edit', 'add'].includes(func) || loc.searchParams.has('msg') || doc.querySelector('.rex-alert[data-variant="success"]'))) yfoSaved = true;
    if (!['edit', 'add'].includes(func)) { yfoClose(); return; }
    // Links and forms of the form stay in the frame without navigation
    doc.querySelectorAll('form').forEach((f) => {
      try { const u = new URL(f.getAttribute('action') || loc.href, loc.href); u.searchParams.set('fluid_frame', '1'); f.action = u.href; } catch { /* foreign target */ }
    });
    const h1 = doc.querySelector('h1')?.textContent.trim();
    if (h1) yfo.querySelector('.yfo__t').textContent = h1;
  });
  main.addEventListener('click', (e) => {
    const a = e.target.closest?.('a.fdl-edit');
    if (!a) return;
    e.preventDefault();
    const url = new URL(a.href, location.href);
    yfo.querySelector('.yfo__ext').href = url.href;
    url.searchParams.set('fluid_frame', '1');
    yfoSec = a.closest('[data-block]');
    yfoSaved = false;
    yfoLoads = 0;
    yfo.querySelector('.yfo__t').textContent = a.textContent.trim() || t('record');
    yfoFrame.src = url.href;
    yfo.showModal();
  });

  // ------------------------------------------------------------------ Handles: spacing and column widths (like KLXM Studio)

  /*
   * Spacing top/bottom (violet ↕) at the edge of each section: dragging by ~56 px each switches none → small → normal → large
   * (instant preview via pt-/pb- classes). Column widths (green ↔) between two layout columns: snaps to twelfths,
   * the neighboring column compensates; double-click or Del = grid widths. Arrow keys one step each. Changes end up
   * in the unsaved changes (dirty) like text – „Speichern“ applies them.
   */
  const HANDLE_CSS = `
    :host{all:initial}
    .h{--k:#7C3AED;all:unset;box-sizing:border-box;position:absolute;inset:0;display:grid;place-items:center;touch-action:none}
    .h--y{cursor:row-resize}.h--x{cursor:col-resize}.h--cols{--k:#0F9F74}.h--width{--k:#D97706}.h--split{--k:#DB2777}
    .g{display:grid;place-items:center;border-radius:999px;background:var(--k);color:#fff;box-shadow:0 0 0 2px #fff,0 4px 12px rgb(0 0 0/.25);opacity:.7;transition:opacity .15s,scale .15s}
    .g svg{width:12px;height:12px;fill:none;stroke:currentColor;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}
    .h--y .g{width:44px;height:18px}.h--x .g{width:18px;height:44px}
    .h:is(:hover,:focus-visible,.is-drag) .g{opacity:1;scale:1.12}
    .h--x::before{content:"";position:absolute;top:0;bottom:0;left:50%;width:2px;margin-left:-1px;background:var(--k);opacity:0;transition:opacity .15s}
    .h--x:is(:hover,:focus-visible,.is-drag)::before{opacity:.55}
    .h:focus-visible{outline:2px solid var(--k);outline-offset:3px;border-radius:8px}
    .t{position:absolute;left:0;top:-32px;padding:4px 9px;border-radius:999px;background:var(--k);color:#fff;font:600 12px/1.2 system-ui,-apple-system,sans-serif;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .15s;box-shadow:0 4px 12px rgb(0 0 0/.2)}
    .h--x .t{top:50%;left:50%;translate:-50% calc(-50% - 44px)}
    .h:is(:hover,:focus-visible,.is-drag) .t{opacity:1}
    @media (prefers-reduced-motion:reduce){.g,.t{transition:none}}
    @media (max-width:760px){.h--split,.h--width{display:none}}`;   /* Phone: image and text are stacked – split/text width has no effect */
  const ICON_Y = '<svg viewBox="0 0 24 24"><path d="M12 3v18M8 7l4-4 4 4M8 17l4 4 4-4"/></svg>';
  const ICON_X = '<svg viewBox="0 0 24 24"><path d="M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4"/></svg>';
  const SPACE = { none: t('space_none'), small: t('space_small'), normal: t('space_normal'), large: t('space_large') };

  function handleHost(parent, css, html) {
    const host = document.createElement('div');
    host.className = 'fluid-handle';
    host.contentEditable = 'false';
    host.style.cssText = css;
    const sr = host.attachShadow({ mode: 'open' });
    sr.innerHTML = `<style>${HANDLE_CSS}</style>${html}`;
    parent.append(host);
    return sr;
  }

  function patchBlock(sec, key, value) {
    const patch = dirty.get(sec.dataset.block) || {};
    patch[key] = value;
    dirty.set(sec.dataset.block, patch);
    render();
  }

  function initHandles(scope) {
    const secs = scope.matches?.('section[data-block]') ? [scope] : [...scope.querySelectorAll('section[data-block]')];
    secs.forEach((sec) => {
      sec.querySelectorAll(':scope > .fluid-handle, [data-lay-col] > .fluid-handle').forEach((x) => x.remove());
      // Handles: spacing only with design permission, columns and fields only for editable blocks
      requestAnimationFrame(() => {
        if (sec.dataset.readonly) return;
        if (may('design')) spaceHandles(sec);
        colHandles(sec);
        fieldHandles(sec);
      });
    });
  }

  function spaceHandles(sec) {
    if (!sec.isConnected) return;
    if (getComputedStyle(sec).position === 'static') sec.style.position = 'relative';
    for (const side of ['top', 'bottom']) {
      const pre = side === 'top' ? 'pt-' : 'pb-', key = side === 'top' ? '@spaceTop' : '@spaceBottom';
      const prop = side === 'top' ? 'paddingTop' : 'paddingBottom';
      const values = ['none', 'small', 'normal', 'large'];
      // Does the spacing take effect here? (header areas have their own spacing) – briefly try the classes, otherwise no handle
      const keep = sec.className, seen = new Set();
      for (const v of values) { values.forEach((x) => sec.classList.remove(pre + x)); if (v !== 'normal') sec.classList.add(pre + v); seen.add(getComputedStyle(sec)[prop]); }
      sec.className = keep;
      if (seen.size < 2) continue;
      const cur = () => {
        const p = dirty.get(sec.dataset.block)?.[key];
        return p || values.find((v) => v !== 'normal' && sec.classList.contains(pre + v)) || 'normal';
      };
      const label = side === 'top' ? t('space_top') : t('space_bottom');
      // a mask (section dividers of the kit) clips everything outside the section – then the grips go inside,
      // at the top below the divider (it is pulled up by a negative margin)
      const cs = getComputedStyle(sec);
      const masked = (cs.maskImage || cs.webkitMaskImage || 'none') !== 'none';
      const off = !masked ? -12 : side === 'top' ? Math.max(0, -parseFloat(cs.marginTop) || 0) + 4 : 4;
      const sr = handleHost(sec, `position:absolute;left:${side === 'top' ? 116 : 28}px;${side}:${off}px;width:72px;height:24px;z-index:30`,
        `<button type="button" class="h h--y" role="slider" aria-orientation="vertical"><span class="g" aria-hidden="true">${ICON_Y}</span><span class="t"></span></button>`);
      const h = sr.querySelector('.h'), tip = sr.querySelector('.t');
      const show = (v) => {
        tip.textContent = t('handle_tip_y', label, SPACE[v]);
        h.setAttribute('aria-label', t('handle_aria', label, SPACE[v]));
        h.setAttribute('aria-valuenow', String(values.indexOf(v)));
        h.setAttribute('aria-valuemin', '0');
        h.setAttribute('aria-valuemax', '3');
        h.setAttribute('aria-valuetext', SPACE[v]);
      };
      // the spacing itself is hatched while hovering and dragging (like KLXM Studio), the section lights up
      const band = document.createElement('div');
      band.className = `fluid-handle fluid-band fluid-band--${side}`;
      band.contentEditable = 'false';
      band.setAttribute('aria-hidden', 'true');
      sec.append(band);
      const sizeBand = () => { band.style.height = getComputedStyle(sec)[prop]; };
      const own = (on) => { if (on) sizeBand(); band.classList.toggle('is-on', on); sec.classList.toggle('fluid-band-owner', on); };
      const preview = (v) => { values.forEach((x) => sec.classList.remove(pre + x)); if (v !== 'normal') sec.classList.add(pre + v); show(v); sizeBand(); };
      const commit = (v) => { patchBlock(sec, key, v); say(t('handle_unsaved', label, SPACE[v])); };
      show(cur());
      let drag = null;
      h.addEventListener('pointerenter', () => own(true));
      h.addEventListener('pointerleave', () => { if (!drag) own(false); });
      h.addEventListener('focus', () => own(true));
      h.addEventListener('blur', () => { if (!drag) own(false); });
      h.addEventListener('pointerdown', (e) => {
        e.preventDefault(); e.stopPropagation();
        h.setPointerCapture(e.pointerId); h.classList.add('is-drag');
        own(true);
        drag = { y: e.clientY, i0: values.indexOf(cur()), i: values.indexOf(cur()) };
      });
      h.addEventListener('pointermove', (e) => {
        if (!drag) return;
        const i = Math.max(0, Math.min(3, drag.i0 + Math.round((e.clientY - drag.y) / 56)));
        if (i !== drag.i) { drag.i = i; preview(values[i]); }
      });
      const end = (e) => {
        if (!drag) return;
        const { i, i0 } = drag; drag = null; h.classList.remove('is-drag');
        if (!h.matches(':hover') && sr.activeElement !== h) own(false);
        if (h.hasPointerCapture?.(e.pointerId)) h.releasePointerCapture(e.pointerId);
        if (i !== i0) commit(values[i]);
      };
      h.addEventListener('pointerup', end);
      h.addEventListener('pointercancel', end);
      h.addEventListener('lostpointercapture', end);   // Capture lost (tab switch, system gesture): finish the drag anyway
      h.addEventListener('click', (e) => e.stopPropagation());
      h.addEventListener('keydown', (e) => {
        const step = e.key === 'ArrowDown' ? 1 : e.key === 'ArrowUp' ? -1 : 0;
        if (!step) return;
        e.preventDefault(); e.stopPropagation();
        const i = Math.max(0, Math.min(3, values.indexOf(cur()) + step));
        if (values[i] === cur()) return;
        preview(values[i]); commit(values[i]);
      });
    }
  }

  function colHandles(sec) {
    const grid = sec.querySelector('.lay-grid[data-lay-w]');
    if (!grid) return;
    const cols = [...grid.children].filter((c) => c.matches('[data-lay-col]'));
    let units = grid.dataset.layW.split(',').map(Number);
    const pw = dirty.get(sec.dataset.block)?.widths;
    if (pw) units = pw.split(',').map(Number);
    if (cols.length < 2 || units.length !== cols.length) return;
    if (cols[1].getBoundingClientRect().top > cols[0].getBoundingClientRect().top + 8) return;   // stacked (narrow)
    const U = 12, MIN = 2;
    const frac = (n) => ({ 2: '⅙', 3: '¼', 4: '⅓', 6: '½', 8: '⅔', 9: '¾', 10: '⅚' })[n] || n + '/12';
    const label = (w) => w.map(frac).join(' · ');
    const apply = (w) => cols.forEach((c, i) => c.style.setProperty('--lay-w', w[i]));
    const base = grid.dataset.layPreset || grid.dataset.layW;   // Grid widths (double-click/Del)
    const commit = (w) => {
      units = w ? [...w] : base.split(',').map(Number);
      apply(units);
      patchBlock(sec, 'widths', w ? w.join(',') : '');
      say(w ? t('col_widths_unsaved', label(w)) : t('col_widths_reset'));
      cols.forEach((c) => c.querySelector(':scope > .fluid-handle')?.remove());
      requestAnimationFrame(() => colHandles(sec));
    };
    if (pw) apply(units);
    const gap = parseFloat(getComputedStyle(grid).columnGap) || 0;
    for (let i = 0; i < cols.length - 1; i++) {
      const col = cols[i];
      if (getComputedStyle(col).position === 'static') col.style.position = 'relative';
      const sr = handleHost(col, `position:absolute;top:0;bottom:0;right:${-(gap / 2) - 11}px;width:22px;z-index:30`,
        `<button type="button" class="h h--x h--cols" role="separator" aria-orientation="vertical"><span class="g" aria-hidden="true">${ICON_X}</span><span class="t"></span></button>`);
      const h = sr.querySelector('.h'), tip = sr.querySelector('.t');
      const aria = (w) => {
        tip.textContent = t('col_tip', label(w));
        h.setAttribute('aria-label', t('col_aria', i + 1, i + 2, label(w)));
        h.setAttribute('aria-valuenow', String(w[i]));
        h.setAttribute('aria-valuemin', String(MIN));
        h.setAttribute('aria-valuemax', String(w[i] + w[i + 1] - MIN));
      };
      aria(units);
      h.title = t('col_handle_hint');
      let drag = null;
      h.addEventListener('pointerdown', (e) => {
        e.preventDefault(); e.stopPropagation();
        h.setPointerCapture(e.pointerId); h.classList.add('is-drag');
        const total = grid.getBoundingClientRect().width - gap * (cols.length - 1);
        drag = { w: [...units], left: col.getBoundingClientRect().left, unit: total / U, pair: units[i] + units[i + 1] };
      });
      h.addEventListener('pointermove', (e) => {
        if (!drag) return;
        const n = Math.max(MIN, Math.min(drag.pair - MIN, Math.round((e.clientX - drag.left) / drag.unit)));
        if (n === drag.w[i]) return;
        drag.w[i] = n; drag.w[i + 1] = drag.pair - n;
        apply(drag.w); aria(drag.w);
      });
      const end = (e) => {
        if (!drag) return;
        const w = drag.w; drag = null; h.classList.remove('is-drag');
        if (h.hasPointerCapture?.(e.pointerId)) h.releasePointerCapture(e.pointerId);
        if (w.join() !== units.join()) commit(w);
      };
      h.addEventListener('pointerup', end);
      h.addEventListener('pointercancel', end);
      h.addEventListener('lostpointercapture', end);   // Capture lost (tab switch, system gesture): finish the drag anyway
      h.addEventListener('dblclick', (e) => { e.stopPropagation(); commit(null); });
      h.addEventListener('click', (e) => e.stopPropagation());
      h.addEventListener('keydown', (e) => {
        e.stopPropagation();
        if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); commit(null); return; }
        const step = e.key === 'ArrowLeft' ? -1 : e.key === 'ArrowRight' ? 1 : 0;
        if (!step) return;
        e.preventDefault();
        const w = [...units], pair = w[i] + w[i + 1], n = Math.max(MIN, Math.min(pair - MIN, w[i] + step));
        if (n === w[i]) return;
        w[i] = n; w[i + 1] = pair - n;
        commit(w);
      });
    }
  }

  /*
   * Fields the block offers as a handle (kit 'drags'): text width (amber), image/text split (pink).
   * Handle on the edge of the target element; dragging away from the element = larger, one value per ~56 px, preview via the class.
   */
  function fieldHandles(sec) {
    if (!sec.isConnected) return;
    const type = sec.dataset.type || '';
    const mod = (cfg.modules || []).find((m) => m.key === type || m.key.endsWith('.' + type));
    for (const g of mod?.drags || []) {
      const target = sec.querySelector(g.target);
      const values = Object.keys(g.options || {});
      if (!target || values.length < 2) continue;
      const apply = g.apply ? target.closest(g.apply) || target : target;
      const cls = (v) => g.class.replace('{v}', v);
      const cur = () => dirty.get(sec.dataset.block)?.[g.field] || values.find((v) => apply.classList.contains(cls(v))) || g.default;
      if (getComputedStyle(sec).position === 'static') sec.style.position = 'relative';
      const sr = handleHost(sec, 'position:absolute;width:24px;z-index:30',
        `<button type="button" class="h h--x h--${g.kind}" role="slider" aria-orientation="horizontal"><span class="g" aria-hidden="true">${ICON_X}</span><span class="t"></span></button>`);
      const host = sr.host, h = sr.querySelector('.h'), tip = sr.querySelector('.t');
      let dir = 1, drag = null;
      // The handle sits on the edge of the target (never in the editable text): element on the right → handle on the left, dragging left = larger
      const place = () => {
        const t = target.getBoundingClientRect(), hr = sec.getBoundingClientRect(), pr = (target.parentElement || target).getBoundingClientRect();
        if (!t.width) return;
        const leftEdge = (t.left + t.right) / 2 > (pr.left + pr.right) / 2 + 12;
        if (!drag) dir = leftEdge ? -1 : 1;
        host.style.top = `${t.top - hr.top}px`;
        host.style.height = `${Math.max(48, t.height)}px`;
        host.style.left = `${(leftEdge ? t.left : t.right) - hr.left - 12}px`;
      };
      const show = (v) => {
        tip.textContent = t('handle_tip_x', g.label, g.options[v]);
        h.setAttribute('aria-label', t('handle_aria', g.label, g.options[v]));
        h.setAttribute('aria-valuenow', String(values.indexOf(v)));
        h.setAttribute('aria-valuemin', '0');
        h.setAttribute('aria-valuemax', String(values.length - 1));
        h.setAttribute('aria-valuetext', g.options[v]);
      };
      const preview = (v) => { values.forEach((x) => apply.classList.remove(cls(x))); apply.classList.add(cls(v)); show(v); place(); };
      const commit = (v) => { patchBlock(sec, g.field, v); say(t('handle_unsaved', g.label, g.options[v])); };
      show(cur());
      requestAnimationFrame(place);
      sec.addEventListener('pointerenter', () => { if (!drag) place(); });
      h.addEventListener('pointerdown', (e) => {
        e.preventDefault(); e.stopPropagation();
        h.setPointerCapture(e.pointerId); h.classList.add('is-drag');
        const i = Math.max(0, values.indexOf(cur()));
        drag = { x: e.clientX, i0: i, i };
      });
      h.addEventListener('pointermove', (e) => {
        if (!drag) return;
        const i = Math.max(0, Math.min(values.length - 1, drag.i0 + Math.round(((e.clientX - drag.x) * dir) / 56)));
        if (i !== drag.i) { drag.i = i; preview(values[i]); }
      });
      const end = (e) => {
        if (!drag) return;
        const { i, i0 } = drag; drag = null; h.classList.remove('is-drag');
        if (h.hasPointerCapture?.(e.pointerId)) h.releasePointerCapture(e.pointerId);
        if (i !== i0) commit(values[i]);
        place();
      };
      h.addEventListener('pointerup', end);
      h.addEventListener('pointercancel', end);
      h.addEventListener('lostpointercapture', end);   // Capture lost (tab switch, system gesture): finish the drag anyway
      h.addEventListener('click', (e) => e.stopPropagation());
      h.addEventListener('keydown', (e) => {
        const step = e.key === (dir > 0 ? 'ArrowRight' : 'ArrowLeft') ? 1 : e.key === (dir > 0 ? 'ArrowLeft' : 'ArrowRight') ? -1 : 0;
        if (!step) return;
        e.preventDefault(); e.stopPropagation();
        const i = Math.max(0, Math.min(values.length - 1, values.indexOf(cur()) + step));
        if (values[i] === cur()) return;
        preview(values[i]); commit(values[i]);
      });
    }
  }
  let handleTimer = 0;
  // Rebuild when the window size changes – never while dragging (otherwise the release gets lost; on phones
  // resize already fires when the address bar shows or hides)
  const dragging = () => [...main.querySelectorAll('.fluid-handle')].some((x) => x.shadowRoot?.querySelector('.is-drag'));
  const rebuild = () => { clearTimeout(handleTimer); handleTimer = setTimeout(() => (dragging() ? rebuild() : initHandles(main)), 200); };
  addEventListener('resize', rebuild, { passive: true });

  // ------------------------------------------------------------------ Start

  // Mark editorial comments [# … #] – CSS Custom Highlight API, without changing the DOM (nothing ends up in the text)
  function highlightNotes() {
    if (!window.CSS?.highlights || typeof Highlight === 'undefined') return;
    const ranges = [];
    const walker = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
      const t = n.nodeValue;
      if (!t.includes('[#')) continue;
      for (const m of t.matchAll(/\[#[\s\S]*?#\]/g)) {
        const r = new Range();
        r.setStart(n, m.index);
        r.setEnd(n, m.index + m[0].length);
        ranges.push(r);
      }
    }
    CSS.highlights.set('fluid-note', new Highlight(...ranges));
  }
  let noteTimer = 0;
  main.addEventListener('input', () => { clearTimeout(noteTimer); noteTimer = setTimeout(highlightNotes, 300); });

  // Click on a note in a text field (like KLXM Studio): „Als Text übernehmen“ (visible text) or „Notiz löschen“
  const caretAt = (x, y) => {
    if (document.caretPositionFromPoint) {
      const p = document.caretPositionFromPoint(x, y);
      return p && { node: p.offsetNode, offset: p.offset };
    }
    const r = document.caretRangeFromPoint?.(x, y);
    return r && { node: r.startContainer, offset: r.startOffset };
  };
  main.addEventListener('click', async (e) => {
    const field = e.target.closest?.('[data-edit]');
    const at = field && field.textContent.includes('[#') ? caretAt(e.clientX, e.clientY) : null;
    if (!at || at.node.nodeType !== Node.TEXT_NODE || !field.contains(at.node)) return;
    const node = at.node;
    const m = [...node.nodeValue.matchAll(/\[#([\s\S]*?)#\]/g)].find((x) => at.offset > x.index && at.offset < x.index + x[0].length);
    if (!m) return;
    e.preventDefault();
    e.stopPropagation();
    const text = m[1].trim();
    const r = await ask({ title: t('note_title'), body: `${text}\n\n${t('note_body')}`, ok: t('note_to_text'), alt: t('note_delete') });
    if (!r || !node.isConnected) return;
    const before = node.nodeValue.slice(0, m.index);
    const after = node.nodeValue.slice(m.index + m[0].length);
    node.nodeValue = r === true ? before + text + after : (after === '' || after.startsWith(' ') ? before.replace(/ $/, '') : before) + after;
    field.dispatchEvent(new Event('input', { bubbles: true }));
    highlightNotes();
  }, true);
  document.addEventListener('fluid:rendered', () => setTimeout(highlightNotes, 50));
  highlightNotes();

  initEditables(main);
  initModules(main);
  initColumns(main);
  initHandles(main);
  emptyHint();
  render();
})();
