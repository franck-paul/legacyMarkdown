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

use ArrayObject;
use Dotclear\App;
use Dotclear\Database\MetaRecord;
use Dotclear\Helper\Html\Form\Checkbox;
use Dotclear\Helper\Html\Form\Fieldset;
use Dotclear\Helper\Html\Form\Img;
use Dotclear\Helper\Html\Form\Label;
use Dotclear\Helper\Html\Form\Legend;
use Dotclear\Helper\Html\Form\Link;
use Dotclear\Helper\Html\Form\None;
use Dotclear\Helper\Html\Form\Note;
use Dotclear\Helper\Html\Form\Option;
use Dotclear\Helper\Html\Form\Para;
use Dotclear\Helper\Html\Form\Select;
use Dotclear\Helper\Html\Form\Span;
use Dotclear\Helper\Html\Form\Td;
use Dotclear\Helper\Html\Form\Th;
use Dotclear\Helper\Html\Form\Url;
use Dotclear\Interface\Core\BlogSettingsInterface;

class BackendBehaviors
{
    /**
     * Dashboard header behavior
     */
    public static function adminDashboardHeaders(): string
    {
        return My::cssLoad('dashboard.css');
    }

    public static function adminBlogPreferencesForm(BlogSettingsInterface $blogSettings): string
    {
        // Add fieldset for plugin options
        echo (new Fieldset('legacy_markdown'))
            ->legend((new Legend(__('Markdown'))))
            ->fields([
                (new Para())
                    ->items([
                        (new Checkbox('markdown_comments', $blogSettings->get('system')->getBool('markdown_comments', false)))
                            ->value(1)
                            ->label((new Label(__('Enable Markdown syntax for comments'), Label::INSIDE_TEXT_AFTER))),
                    ]),
                (new Note())
                    ->class(['form-note', 'warn'])
                    ->text(__('This option, if enabled, will replace the standard wiki syntax for comments!')),
            ])
            ->render();

        return '';
    }

    public static function adminBeforeBlogSettingsUpdate(BlogSettingsInterface $blogSettings): string
    {
        $blogSettings->get('system')->put('markdown_comments', !empty($_POST['markdown_comments']), App::blogWorkspace()::NS_BOOL);

        return '';
    }

    /**
     * @param      ArrayObject<string, string>                                              $main     The main
     * @param      ArrayObject<string, array{title: string, items: array<string, string>}>  $sidebar  The sidebar
     * @param      MetaRecord|null                                                          $metaRecord     The post
     * @param      string                                                                   $url      The entry edit URL
     */
    protected static function adminEntryFormItems(ArrayObject $main, ArrayObject $sidebar, ?MetaRecord $metaRecord, string $url): string
    {
        if ($metaRecord instanceof MetaRecord) {
            $post_id     = $metaRecord->intField('post_id');
            $post_format = $metaRecord->strField('post_format');

            if ($post_id === 0) {
                // Entry not created yet
                return '';
            }

            if (!in_array($post_format, ['wiki', 'xhtml'], true)) {
                // Entry not in one format coped by converters
                return '';
            }

            $post_format_old = $sidebar['status-box']['items']['post_format'] ?? '';

            // Little hack to insert new button after the end of paragraph of Post Format block
            $endBlock = '</p>' . "\n";

            $insert    = str_ends_with($post_format_old, $endBlock);
            $container = $insert ? (new Span()) : (new Para());

            $convert = $container
                ->class(['format_control', 'control_no_markdown'])
                ->items([
                    (new Link('convert-markdown'))
                        ->class('button')
                        ->href($url)
                        ->text(__('Convert to Markdown')),
                ])
                ->render();

            if ($insert) {
                $block = mb_substr($post_format_old, 0, -mb_strlen($endBlock)) . $convert . $endBlock;
            } else {
                $block = $post_format_old . $convert;
            }

            $sidebar['status-box']['items']['post_format'] = $block;
        }

        return '';
    }

    /**
     * @param      ArrayObject<string, string>                                              $main     The main
     * @param      ArrayObject<string, array{title: string, items: array<string, string>}>  $sidebar  The sidebar
     * @param      MetaRecord|null                                                          $metaRecord     The post
     */
    public static function adminPostFormItems(ArrayObject $main, ArrayObject $sidebar, ?MetaRecord $metaRecord): string
    {
        if ($metaRecord instanceof MetaRecord) {
            $post_id = $metaRecord->intField('post_id');

            $url = App::backend()->url()->get(
                'admin.post',
                [
                    'id'             => $post_id,
                    'convert'        => '1',
                    'convert-format' => 'markdown',
                ]
            );
            self::adminEntryFormItems($main, $sidebar, $metaRecord, $url);
        }

        return '';
    }

    /**
     * @param      ArrayObject<string, string>                                              $main     The main
     * @param      ArrayObject<string, array{title: string, items: array<string, string>}>  $sidebar  The sidebar
     * @param      MetaRecord|null                                                          $metaRecord     The post
     */
    public static function adminPageFormItems(ArrayObject $main, ArrayObject $sidebar, ?MetaRecord $metaRecord): string
    {
        if ($metaRecord instanceof MetaRecord) {
            $post_id = $metaRecord->intField('post_id');

            $url = App::backend()->url()->get(
                'admin.plugin.pages',
                [
                    'act'            => 'page',
                    'id'             => $post_id,
                    'convert'        => '1',
                    'convert-format' => 'markdown',
                ]
            );
            self::adminEntryFormItems($main, $sidebar, $metaRecord, $url);
        }

        return '';
    }

    /**
     * @param      ArrayObject<string, ?string>   $arrayObject  The parameters (excerpt, content, format)
     */
    public static function adminConvertBeforePostEdit(string $convert, ArrayObject $arrayObject): string
    {
        if ($convert === 'markdown') {
            $excerpt = $arrayObject['excerpt'] ?? '';
            $content = $arrayObject['content'] ?? '';

            if ($excerpt !== '') {
                $arrayObject['excerpt'] = $arrayObject['format'] === 'wiki' ? Helper::fromWiki($excerpt) : Helper::fromHTML($excerpt);
            }

            if ($content !== '') {
                $arrayObject['content'] = $arrayObject['format'] === 'wiki' ? Helper::fromWiki($content) : Helper::fromHTML($content);
            }

            $arrayObject['format'] = 'markdown';

            return __('Don\'t forget to validate your Markdown conversion by saving your post.');
        }

        return '';
    }

    /**
     * @param      string                   $editor   The editor
     * @param      string                   $context  The context
     * @param      array<string, string>    $tags     The tags
     * @param      string                   $syntax   The syntax
     */
    public static function adminPostEditor(string $editor = '', string $context = '', array $tags = [], string $syntax = 'markdown'): string
    {
        // Cope with page-tabs.css for tabs format CSS (2.39+)
        $buffer = My::cssLoad('page-tabs.css');

        // Specific to Markdown
        if ($editor !== 'dcLegacyEditor' || $syntax !== 'markdown') {
            return $buffer;
        }

        $language_options = [];
        $language_codes   = App::lang()->getISOcodes(true, true);
        foreach ($language_codes as $language_name => $language_code) {
            $language_options[] = (new Option($language_name, $language_code))->lang($language_code);
        }

        $language_select = (new Select('language'))
            ->items($language_options)
            ->translate(false)
            ->label(new Label(__('Language:'), Label::OL_TF))
            ->render();

        // Add an empty choice
        array_unshift($language_options, (new Option('', '')));

        $citeurl_input = (new Url('cite_url'))
            ->size(35)
            ->maxlength(512)
            ->autocomplete('url')
            ->translate(false)
            ->label((new Label(__('URL:'), Label::OL_TF)))
            ->render();

        $citelang_select = (new Select('cite_language'))
            ->items($language_options)
            ->translate(false)
            ->label(new Label(__('Language:'), Label::OL_TF))
            ->render();

        $data = [
            'style' => [  // List of classes used
                'class'  => true,
                'left'   => 'media-left',
                'center' => 'media-center',
                'right'  => 'media-right',
            ],
            'img_link_title' => __('Open the media'),
            'dialog'         => [
                'ok'     => __('Ok'),
                'cancel' => __('Cancel'),
            ],
        ];

        return
            App::backend()->page()->jsJson('md_options', $data) .
            App::backend()->page()->jsJson('md_editor', [
                'md_blocks' => [
                    'options' => [
                        'none'    => __('-- none --'),
                        'nonebis' => __('-- block format --'),
                        'p'       => __('Paragraph'),
                        'h1'      => __('Level 1 header'),
                        'h2'      => __('Level 2 header'),
                        'h3'      => __('Level 3 header'),
                        'h4'      => __('Level 4 header'),
                        'h5'      => __('Level 5 header'),
                        'h6'      => __('Level 6 header'),
                    ],
                ],

                'md_strong' => [
                    'title'     => __('Strong emphasis'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_strong.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_strong-dark.svg')),
                ],
                'md_em' => [
                    'title'     => __('Emphasis'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_em.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_em-dark.svg')),
                ],
                'md_ins' => [
                    'title'     => __('Inserted'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_ins.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_ins-dark.svg')),
                ],
                'md_del' => [
                    'title'     => __('Deleted'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_del.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_del-dark.svg')),
                ],

                'md_quote' => [
                    'title'     => __('Inline quote'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_quote.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_quote-dark.svg')),
                    'dialog'    => [
                        'url'          => $citeurl_input,
                        'default_url'  => '',
                        'language'     => $citelang_select,
                        'default_lang' => '',
                    ],
                ],

                'md_code' => [
                    'title'     => __('Code'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_code.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_code-dark.svg')),
                ],
                'md_mark' => [
                    'title'     => __('Mark'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_mark.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_mark-dark.svg')),
                ],

                'md_foreign' => [
                    'title'     => __('Foreign text'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_foreign.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_foreign-dark.svg')),
                    'dialog'    => [
                        'language'     => $language_select,
                        'default_lang' => 'en',
                    ],
                ],

                'md_br' => [
                    'title'     => __('Linebreak '),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_br.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_br-dark.svg')),
                ],

                'md_blockquote' => [
                    'title'     => __('Blockquote'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_bquote.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_bquote-dark.svg')),
                ],
                'md_pre' => [
                    'title'     => __('Preformatedtext'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_pre.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_pre-dark.svg')),
                ],
                'md_ul' => [
                    'title'     => __('Unorderedlist'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_ul.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_ul-dark.svg')),
                ],
                'md_ol' => [
                    'title'     => __('Orderedlist'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_ol.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_ol-dark.svg')),
                ],

                'md_details' => [
                    'title'        => __('Details block'),
                    'icon'         => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_details.svg')),
                    'icon_dark'    => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_details-dark.svg')),
                    'title_prompt' => __('Summary:'),
                ],

                'md_aside' => [
                    'title'     => __('Aside block'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_aside.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_aside-dark.svg')),
                ],

                'md_link' => [
                    'title'     => __('Link'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_link.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_link-dark.svg')),
                    'open_url'  => App::backend()->url()->get('admin.link.popup', ['popup' => 1, 'plugin_id' => 'dcLegacyEditor'], '&'),
                ],

                'md_img' => [
                    'title'        => __('Externalimage'),
                    'icon'         => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_img.svg')),
                    'icon_dark'    => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_img-dark.svg')),
                    'src_prompt'   => __('URL:'),
                    'title_prompt' => __('Title (optional):'),
                ],

                'md_img_select' => [
                    'title'     => __('Mediachooser'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_img_select.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_img_select-dark.svg')),
                    'open_url'  => App::backend()->url()->get('admin.media', ['popup' => 1, 'plugin_id' => 'dcLegacyEditor'], '&'),
                    'disabled'  => (!App::auth()->check(App::auth()->makePermissions([
                        App::auth()::PERMISSION_MEDIA,
                        App::auth()::PERMISSION_MEDIA_ADMIN,
                    ]), App::blog()->id())),
                ],

                'md_post_link' => [
                    'title'     => __('Linktoanentry'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_post.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_post-dark.svg')),
                    'open_url'  => App::backend()->url()->get('admin.posts.popup', ['plugin_id' => 'dcLegacyEditor'], '&'),
                ],
                'md_footnote' => [
                    'title'     => __('Footnote'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_footnote.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_footnote-dark.svg')),
                ],
                'md_preview' => [
                    'title'     => __('Preview'),
                    'icon'      => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_preview.svg')),
                    'icon_dark' => urldecode(App::backend()->page()->getPF(My::id() . '/img/bt_preview-dark.svg')),
                ],
            ]) .
            My::cssLoad('jsToolBar.css') .
            My::jsLoad('post.js') .
            $buffer;
    }

    public static function adminPageHTMLHead(bool $main = false): string
    {
        if ($main) {
            // Add stuff for convert action (only on main page, no need on popup)
            $data = [
                'msg' => [
                    'confirm_convert_posts_md' => __('Are you sure you want to convert selected entries (%s) to Markdown? This action is irrerversible.'),
                ],
            ];

            echo
            App::backend()->page()->jsJson('markdown_convert_entries', $data) .
                My::jsLoad('list.js');
        }

        return '';
    }

    /**
     * @param      ArrayObject<string, mixed>  $arrayObject   The cols
     */
    public static function adminColumnsLists(ArrayObject $arrayObject): string
    {
        $template = [
            'format' => [true, __('Format')],
        ];

        if (
            isset($arrayObject['posts'])
            && is_array($arrayObject['posts'])
            && is_array($arrayObject['posts'][1])
        ) {
            $arrayObject['posts'][1] = array_merge($arrayObject['posts'][1], $template);
        }

        if (
            isset($arrayObject['pages'])
            && is_array($arrayObject['pages'])
            && is_array($arrayObject['pages'][1])
        ) {
            $arrayObject['pages'][1] = array_merge($arrayObject['pages'][1], $template);
        }

        return '';
    }

    /**
     * @param      ArrayObject<string, mixed>     $arrayObject         The cols
     * @param      bool                           $component    Component as value is prefered
     */
    private static function adminEntryListHeader(ArrayObject $arrayObject, bool $component = false): string
    {
        $value = (new Th())
            ->scope('col')
            ->text(__('Format'));

        $arrayObject['format'] = $component ? $value : $value->render();

        return '';
    }

    /**
     * @param      MetaRecord                     $metaRecord           The recordset
     * @param      ArrayObject<string, mixed>     $arrayObject         The cols
     * @param      bool                           $component    Component as value is prefered
     */
    public static function adminPostListHeader(MetaRecord $metaRecord, ArrayObject $arrayObject, bool $component = false): string
    {
        return self::adminEntryListHeader($arrayObject, $component);
    }

    /**
     * @param      MetaRecord                     $metaRecord           The recordset
     * @param      ArrayObject<string, mixed>     $arrayObject         The cols
     * @param      bool                           $component    Component as value is prefered
     */
    public static function adminPagesListHeader(MetaRecord $metaRecord, ArrayObject $arrayObject, bool $component = false): string
    {
        return self::adminEntryListHeader($arrayObject, $component);
    }

    /**
     * @param      MetaRecord                     $metaRecord           The recordset
     * @param      ArrayObject<string, mixed>     $arrayObject         The cols
     * @param      bool                           $component    Component as value is prefered
     */
    private static function adminEntryListValue(MetaRecord $metaRecord, ArrayObject $arrayObject, bool $component = false): string
    {
        $post_format = $metaRecord->strField('post_format');

        $value = (new Td())
            ->class('nowrap')
            ->items([
                self::getFormat($post_format),
            ]);

        $arrayObject['format'] = $component ? $value : $value->render();

        return '';
    }

    /**
     * @param      MetaRecord                     $metaRecord           The recordset
     * @param      ArrayObject<string, mixed>     $arrayObject         The cols
     * @param      bool                           $component    Component as value is prefered
     */
    public static function adminPostListValue(MetaRecord $metaRecord, ArrayObject $arrayObject, bool $component = false): string
    {
        return self::adminEntryListValue($metaRecord, $arrayObject, $component);
    }

    /**
     * @param      MetaRecord                     $metaRecord           The recordset
     * @param      ArrayObject<string, mixed>     $arrayObject         The cols
     * @param      bool                           $component    Component as value is prefered
     */
    public static function adminPagesListValue(MetaRecord $metaRecord, ArrayObject $arrayObject, bool $component = false): string
    {
        return self::adminEntryListValue($metaRecord, $arrayObject, $component);
    }

    private static function getFormat(string $format = ''): Img|None
    {
        $images = [
            'markdown' => App::backend()->page()->getPF(My::id() . '/img/markdown.svg'),
            'xhtml'    => App::backend()->page()->getPF(My::id() . '/img/xhtml.svg'),
            'wiki'     => App::backend()->page()->getPF(My::id() . '/img/wiki.svg'),
        ];
        if (array_key_exists($format, $images)) {
            $syntax = App::formater()->getFormaterName($format);

            return (new Img($images[$format]))
                ->class(['mark', 'mark-generic'])
                ->alt($syntax)
                ->title($syntax);
        }

        return (new None());
    }

    /**
     * Add an Markdown help ID.
     *
     * @param   ArrayObject<string, mixed>     $arrayObject     The blocks
     */
    public static function adminPageHelpBlock(ArrayObject $arrayObject): void
    {
        if (in_array('core_wiki', $arrayObject->getArrayCopy(), true)) {
            $arrayObject->append('markdown');
        }
    }
}
