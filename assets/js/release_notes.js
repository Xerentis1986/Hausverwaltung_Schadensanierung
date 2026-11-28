(function () {
  'use strict';

  function init() {
    var modal = document.getElementById('release-notes-modal');
    var confirmBtn = document.getElementById('release-notes-confirm');
    var dismissCheckbox = document.getElementById('release-notes-dismiss');
    var config = window.CRM_RELEASE_NOTES || {};

    if (!modal || !confirmBtn) {
      return;
    }

    function openModal() {
      modal.hidden = false;
      modal.setAttribute('aria-hidden', 'false');
      confirmBtn.focus();
    }

    function closeModal() {
      modal.hidden = true;
      modal.setAttribute('aria-hidden', 'true');
    }

    function persistDismiss() {
      if (!dismissCheckbox || !dismissCheckbox.checked || !config.dismissUrl) {
        return Promise.resolve();
      }

      return fetch(config.dismissUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({
          version: config.version || '',
          month: config.month || '',
          dismiss: true
        })
      }).catch(function () {
        /* Modal trotzdem schließen */
      });
    }

    confirmBtn.addEventListener('click', function () {
      persistDismiss().finally(closeModal);
    });

    modal.querySelectorAll('[data-release-notes-close]').forEach(function (el) {
      el.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !modal.hidden) {
        closeModal();
      }
    });

    openModal();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
