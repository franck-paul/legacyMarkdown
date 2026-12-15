/*global dotclear */
'use strict';

dotclear.ready(() => {
  // Add convert message to dotclear
  const data = dotclear.getData('markdown_convert_entries');
  Object.assign(dotclear.msg, data.msg);

  dotclear.confirmBulkAction(
    'form-entries',
    'entries[]',
    {
      'tomarkdown': 'confirm_convert_posts_md'
    },
  );
});
