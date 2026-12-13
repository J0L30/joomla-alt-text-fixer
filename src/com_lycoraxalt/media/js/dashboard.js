/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Runs Scan, Fix all and Undo in small batches against this site's own administrator.
 * No request goes anywhere else.
 */
(() => {
  'use strict';

  const opts = (window.Joomla && Joomla.getOptions('com_lycoraxalt')) || {};
  const t = (key, ...args) => {
    let s = Joomla.Text._(key, key);
    args.forEach((a) => { s = s.replace('%s', String(a)); });
    return s;
  };
  const $ = (id) => document.getElementById(id);
  const status = $('lcxalt-status');
  const progress = $('lcxalt-progress');
  const buttons = ['lcxalt-scan', 'lcxalt-fix', 'lcxalt-undo'].map($).filter(Boolean);

  const post = async (task, data) => {
    const body = new FormData();
    body.append('task', task);
    body.append(opts.token, '1');
    Object.keys(data || {}).forEach((k) => body.append(k, data[k]));
    const res = await fetch(opts.url, { method: 'POST', body, credentials: 'same-origin' });
    const json = await res.json();
    if (!res.ok || !json || json.success === false) {
      throw new Error((json && json.message) || t('COM_LYCORAXALT_ERROR_BATCH'));
    }
    return json.data;
  };

  const busy = (on) => {
    buttons.forEach((b) => { b.disabled = on; });
    progress.hidden = !on;
  };

  const fail = (e) => {
    busy(false);
    status.textContent = e.message || t('COM_LYCORAXALT_ERROR_BATCH');
  };

  const scan = async () => {
    busy(true);
    let source = 'article';
    let after = 0;
    let images = 0;
    try {
      for (;;) {
        const r = await post('scan', { source, after });
        images += r.images;
        status.textContent = t('COM_LYCORAXALT_JS_SCANNING', images);
        if (r.done) break;
        source = r.source;
        after = r.after;
      }
      status.textContent = t('COM_LYCORAXALT_JS_SCAN_DONE', images);
      window.location.reload();
    } catch (e) { fail(e); }
  };

  const fix = async (btn) => {
    if (!window.confirm(t('COM_LYCORAXALT_JS_CONFIRM_FIX', btn.dataset.count || 0))) return;
    busy(true);
    let fixed = 0;
    let skipped = 0;
    try {
      for (;;) {
        const r = await post('fix');
        fixed += r.fixed;
        skipped += r.skipped;
        status.textContent = t('COM_LYCORAXALT_JS_FIXING', fixed);
        if (r.remaining === 0 || (r.fixed === 0 && r.skipped === 0)) break;
      }
      status.textContent = t('COM_LYCORAXALT_JS_FIX_DONE', fixed, skipped);
      window.location.reload();
    } catch (e) { fail(e); }
  };

  const undo = async (btn) => {
    if (!window.confirm(t('COM_LYCORAXALT_JS_CONFIRM_UNDO', btn.dataset.count || 0))) return;
    busy(true);
    let restored = 0;
    let skipped = 0;
    let first = 1;
    try {
      for (;;) {
        const r = await post('undo', { first });
        first = 0;
        restored += r.restored;
        skipped += r.skipped;
        status.textContent = t('COM_LYCORAXALT_JS_UNDOING', restored);
        if (r.remaining === 0 || (r.restored === 0 && r.skipped === 0)) break;
      }
      status.textContent = t('COM_LYCORAXALT_JS_UNDO_DONE', restored, skipped);
      window.location.reload();
    } catch (e) { fail(e); }
  };

  document.addEventListener('DOMContentLoaded', () => {
    const s = $('lcxalt-scan');
    const f = $('lcxalt-fix');
    const u = $('lcxalt-undo');
    if (s) s.addEventListener('click', scan);
    if (f) f.addEventListener('click', () => fix(f));
    if (u) u.addEventListener('click', () => undo(u));
  });
})();
