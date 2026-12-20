/*global dotclear */
'use strict';

dotclear.ready(() => {
  // Add convert message to dotclear
  const data = dotclear.getData('markdown_convert_entries');
  Object.assign(dotclear.msg, data.msg);

  if (typeof dotclear.confirmBulkAction === 'function') {
    // 2.41+
    dotclear.confirmBulkAction('form-entries', 'entries[]', {
      tomarkdown: 'confirm_convert_posts_md',
    });
  } else {
    // 2.40 and earlier
    document.getElementById('form-entries')?.addEventListener('submit', function (event) {
      if (this.querySelector('select[name="action"]')?.value === 'tomarkdown') {
        const nb = this.querySelectorAll('input[name="entries[]"]:checked')?.length;
        if (nb && !globalThis.confirm(dotclear.msg.confirm_convert_posts_md.replace('%s', nb))) {
          event.preventDefault();
          return false;
        }
      }
    });
  }
});
