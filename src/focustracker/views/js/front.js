/**
 * Exit-intent popup. Settings come from Media::addJsDef() in focustracker.php as window.focustracker.
 * No jQuery needed.
 */
(function () {
  'use strict';

  var BREAK_COOKIE = 'focustracker_break=1';

  function init() {
    var popup = document.getElementById('focustracker-popup');
    if (!popup) {
      return;
    }

    // window.focustracker, not bare focustracker: if it's missing we get undefined, not a ReferenceError.
    var config = window.focustracker || {};
    var breakMinutes = parseInt(config.breakMinutes, 10) || 0;
    var shown = false;

    function isOnBreak() {
      return document.cookie.split(/;\s*/).indexOf(BREAK_COOKIE) !== -1;
    }

    function open() {
      // Once per page view, and not during the break after closing.
      if (shown || isOnBreak()) {
        return;
      }
      shown = true;
      popup.hidden = false;
      document.documentElement.classList.add('focustracker-open');
    }

    function close() {
      popup.hidden = true;
      document.documentElement.classList.remove('focustracker-open');
      if (breakMinutes > 0) {
        document.cookie = BREAK_COOKIE + '; max-age=' + breakMinutes * 60 + '; path=/; SameSite=Lax';
      }
    }

    // Cursor left the window through the top edge (towards tabs / address bar / close button).
    document.addEventListener('mouseout', function (event) {
      if (!event.relatedTarget && event.clientY <= 0) {
        open();
      }
    });

    // Close button and click on the dark overlay.
    popup.addEventListener('click', function (event) {
      if (event.target.closest('[data-focustracker-close]')) {
        close();
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && !popup.hidden) {
        close();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
