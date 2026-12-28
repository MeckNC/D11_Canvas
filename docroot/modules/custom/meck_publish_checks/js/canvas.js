/**
 * @file
 * Canvas: a page that was not published because it has not passed the
 * publishing checks gets a note with a button that starts them.
 */
(() => {
  if (window.meckPublishChecks) {
    return;
  }
  window.meckPublishChecks = true;
  const realFetch = window.fetch.bind(window);

  const start = async (id, button) => {
    button.disabled = true;
    button.textContent = 'Starting…';
    const token = await (await realFetch('/session/token', { credentials: 'same-origin' })).text();
    const response = await realFetch(`/node/${id}/publish-checks/start`, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': token, Accept: 'application/json' } });
    if (response.ok) {
      window.location.assign((await response.json()).url);
      return;
    }
    button.disabled = false;
    button.textContent = 'Run the checks';
  };

  const show = (pages) => {
    document.querySelector('.meck-checks-note')?.remove();
    const note = document.createElement('div');
    note.className = 'meck-checks-note';
    note.setAttribute('role', 'alert');
    note.style.cssText = 'position:fixed;z-index:2147483000;left:50%;top:5rem;transform:translateX(-50%);max-width:26rem;width:calc(100% - 2rem);box-sizing:border-box;padding:1rem 1.1rem;border-radius:8px;background:#fff;color:#1b1b1b;border:2px solid #283e79;font:15px/1.45 system-ui,sans-serif;box-shadow:0 6px 24px rgba(0,0,0,.3)';
    const title = document.createElement('strong');
    title.textContent = 'Not published yet';
    const text = document.createElement('p');
    text.style.cssText = 'margin:.35rem 0 .8rem';
    text.textContent = 'A page goes live after its accessibility and editorial checks pass. AI fixes what it can, and you can put back any change. Your work is kept.';
    note.append(title, text);
    const css = 'display:inline-block;margin:0 .5rem .4rem 0;padding:.5rem .9rem;border-radius:6px;border:2px solid #283e79;font:600 14px system-ui,sans-serif;cursor:pointer;';
    Object.entries(pages).forEach(([id, label]) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.style.cssText = `${css}background:#283e79;color:#fff`;
      button.textContent = Object.keys(pages).length > 1 ? `Run the checks: ${label}` : 'Run the checks';
      button.addEventListener('click', () => start(id, button));
      note.append(button);
    });
    const close = document.createElement('button');
    close.type = 'button';
    close.style.cssText = `${css}background:#fff;color:#283e79`;
    close.textContent = 'Close';
    close.addEventListener('click', () => note.remove());
    note.append(close);
    document.body.append(note);
    note.querySelector('button').focus();
  };

  window.fetch = async (input, init = {}) => {
    const url = typeof input === 'string' ? input : (input && input.url) || '';
    const response = await realFetch(input, init);
    if (url.includes('/auto-saves/publish') && response.status === 422) {
      try {
        const pages = {};
        ((await response.clone().json()).errors || []).forEach((error) => {
          if (/has not passed the publishing checks/.test(error.detail || '') && error.meta && error.meta.entity_id) {
            pages[error.meta.entity_id] = error.meta.label || '';
          }
        });
        if (Object.keys(pages).length) {
          show(pages);
        }
      }
      catch (e) {
        // Canvas shows the error itself.
      }
    }
    return response;
  };
})();
