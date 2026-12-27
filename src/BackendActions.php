<?php

/**
 * @brief legacyMarkdown, a plugin for Dotclear 2
 *
 * @package Dotclear
 * @subpackage Plugins
 *
 * @author Franck Paul and contributors
 *
 * @copyright Franck Paul contact@open-time.net
 * @copyright GPL-2.0 https://www.gnu.org/licenses/gpl-2.0.html
 */

declare(strict_types=1);

namespace Dotclear\Plugin\legacyMarkdown;

use Dotclear\App;
use Dotclear\Core\Backend\Action\ActionsPosts;
use Dotclear\Database\MetaRecord;
use Dotclear\Database\Statement\SelectStatement;
use Dotclear\Database\Statement\UpdateStatement;
use Dotclear\Exception\UnauthorizedException;
use Dotclear\Plugin\pages\BackendActions as PagesBackendActions;
use Exception;

class BackendActions
{
    /**
     * Add action for posts
     *
     * @param      ActionsPosts  $ap     Posts' actions
     */
    public static function adminPostsActions(ActionsPosts $ap): string
    {
        // Add menuitem in actions dropdown list
        if (App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_CONTENT_ADMIN,
        ]), App::blog()->id())) {
            $ap->addAction(
                [__('Convert') => [__('Convert to Markdown') => 'tomarkdown']],
                self::adminEntriesDoConvert(...)
            );
        }

        return '';
    }

    /**
     * Add action for pages
     *
     * @param      PagesBackendActions  $ap     Pages' actions
     */
    public static function adminPagesActions(PagesBackendActions $ap): string
    {
        // Add menuitem in actions dropdown list
        if (App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_CONTENT_ADMIN,
        ]), App::blog()->id())) {
            $ap->addAction(
                [__('Convert') => [__('Convert to Markdown') => 'tomarkdown']],
                self::adminEntriesDoConvert(...)
            );
        }

        return '';
    }

    /**
     * Do posts/pages action
     *
     * @param      ActionsPosts|PagesBackendActions     $ap     Posts'/Pages' actions
     */
    private static function adminEntriesDoConvert(
        ActionsPosts|PagesBackendActions $ap,
    ): void {
        $ids = $ap->getIDs();
        if ($ids === []) {
            throw new Exception(__('No entry selected.'));
        }

        # --BEHAVIOR-- adminBeforePostsDelete -- array<int,string>
        App::behavior()->callBehavior('adminBeforePostsConvertToMarkdown', $ids);

        self::convertPostsToMarkdown($ids);
        App::backend()->notices()->addSuccessNotice(
            sprintf(
                __(
                    'One entry has been successfully converted to Markdown.',
                    '%d entries have been successfully converted to Markdown.',
                    count($ids)
                ),
                count($ids)
            )
        );

        $ap->redirect(true);
    }

    /**
     * Convert entries to Markdown.
     *
     * @throws  \Dotclear\Exception\UnauthorizedException
     *
     * @param   mixed   $ids        The identifiers
     */
    public static function convertPostsToMarkdown(mixed $ids): void
    {
        if (!App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_USAGE,
            App::auth()::PERMISSION_CONTENT_ADMIN,
        ]), App::blog()->id())) {
            throw new UnauthorizedException(__('You are not allowed to convert entries.'));
        }

        $posts_ids = App::blog()->cleanIds($ids);

        // Loop on entries
        $sql = new SelectStatement();
        $sql
            ->from(App::db()->con()->prefix() . App::blog()::POST_TABLE_NAME)
            ->where('blog_id = ' . $sql->quote(App::blog()->id()))
            ->and('post_id' . $sql->in($posts_ids));

        # If user is only usage, we need to check the post's owner
        if (!App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_CONTENT_ADMIN,
        ]), App::blog()->id())) {
            $sql->and('user_id = ' . $sql->quote(App::auth()->userID()));
        }

        $rs = $sql->select() ?? MetaRecord::newFromArray([]);
        while ($rs->fetch()) {
            $format = $rs->strField('post_format');
            if (!in_array($format, ['wiki', 'xhtml'], true)) {
                continue;
            }

            if ($format === 'xhtml') {
                // Convert from Wiki
                $excerpt = Helper::fromHTML($rs->strField('post_excerpt'));
                $content = Helper::fromHTML($rs->strField('post_content'));
            } else {
                // Convert from HTML
                $excerpt = Helper::fromWiki($rs->strField('post_excerpt'));
                $content = Helper::fromWiki($rs->strField('post_content'));
            }

            $entry_id = $rs->intField('post_id');

            $sql = new UpdateStatement();
            $sql
                ->ref(App::db()->con()->prefix() . App::blog()::POST_TABLE_NAME)
                ->where('blog_id = ' . $sql->quote(App::blog()->id()))
                ->and('post_id = ' . $entry_id);

            $sql
                ->setExpression('post_excerpt', $sql->quote($excerpt))
                ->setExpression('post_content', $sql->quote($content))
                ->setExpression('post_format', $sql->quote('markdown'))
                ->setExpression('post_upddt', $sql->quote(date('Y-m-d H:i:s')));

            $sql->update();
        }

        // Trigger blog
        App::blog()->triggerBlog();
    }
}
