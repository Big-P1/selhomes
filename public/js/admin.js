/**
 * SELHOMES — staff portal JavaScript (progressive enhancement).
 * Asks for confirmation before destructive actions marked with data-confirm.
 * The server still enforces permissions and CSRF on every action.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with confirmation prompts to prevent accidental destructive actions.
 * Human contribution (as reported): Administrative workflow requirements and decisions concerning actions requiring confirmation.
 */
(function () {
  'use strict';
  document.addEventListener('submit', function (e) {
    var form = e.target;
    var submitter = e.submitter;
    var message = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
      e.preventDefault();
    }
  });
})();
