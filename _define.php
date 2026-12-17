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

if (isset($this) && is_object($this) && method_exists($this, 'registerModule') && isset($this->id) && is_string($this->id)) {
    $this->registerModule(
        'Markdown syntax',
        'Brings you markdown syntax for your entries',
        'Michel Fortin, Franck Paul and contributors',
        '12.2.1',
        [
            'date'     => '2026-12-17T09:45:57+0100',
            'requires' => [
                ['core', '2.40'],
                ['TemplateHelper'],
            ],
            'permissions' => 'My',
            'type'        => 'plugin',
            'priority'    => 1005,  // Must be higher than dcLegacyEditor/dcCKEditor priority (ie 1000)
            'settings'    => [
                'pref' => '#user-options.user_options_edition',
                'blog' => '#params.legacy_markdown',
            ],
            'details'    => 'https://open-time.net/?q=legacyMarkdown',
            'support'    => 'https://github.com/franck-paul/legacyMarkdown',
            'repository' => 'https://raw.githubusercontent.com/franck-paul/legacyMarkdown/main/dcstore.xml',
            'license'    => 'gpl2',
        ]
    );
}
