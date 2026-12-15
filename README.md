# Plugin pour Dotclear 2

[![Release](https://img.shields.io/github/v/release/franck-paul/legacyMarkdown)](https://github.com/franck-paul/legacyMarkdown/releases)
[![Date](https://img.shields.io/github/release-date/franck-paul/legacyMarkdown)](https://github.com/franck-paul/legacyMarkdown/releases)
[![Issues](https://img.shields.io/github/issues/franck-paul/legacyMarkdown)](https://github.com/franck-paul/legacyMarkdown/issues)
[![License](https://img.shields.io/github/license/franck-paul/legacyMarkdown)](https://github.com/franck-paul/legacyMarkdown/blob/main/LICENSE)

## Présentation

Ajoute la syntaxe Markdown à Dotclear pour rédiger les billets et convertir leur contenu en HTML.

----

Basé sur la [bibliothèque de Michel Fortin](https://github.com/michelf/php-markdown/).

----

Convertir du Markdown en HTML :

```language-php
use Dotclear\Plugin\legacyMarkdown\Helper as Markdown;

$markdown = '### Quick, to the Batpoles!';
$html = Markdown::convert($markdown);   // <h3>Quick, to the Batpoles!</h3>
```

ou :

```language-php
$markdown = '### Quick, to the Batpoles!';
$html = \Dotclear\Plugin\legacyMarkdown\Helper::convert($markdown);   // <h3>Quick, to the Batpoles!</h3>
```

----

Convertir du HTML en Markdown (syntaxe Markdown standard uniquement) :

```language-php
use Dotclear\Plugin\legacyMarkdown\Helper as Markdown;

$html = '<h3>Quick, to the Batpoles!</h3>';
$markdown = Markdown::fromHTML($html);  // ### Quick, to the Batpoles!
```

ou :

```language-php
$html = '<h3>Quick, to the Batpoles!</h3>';
$markdown = \Dotclear\Plugin\legacyMarkdown\Helper::fromHTML($html);    // ### Quick, to the Batpoles!
```

----

Convertir du Wiki en Markdown (syntaxe Markdown Extra) :

```language-php
use Dotclear\Plugin\legacyMarkdown\Helper as Markdown;

$html = '### Quick, to the Batpoles!';
$markdown = Markdown::fromWiki($html);  // ### Quick, to the Batpoles!
```

ou :

```language-php
$html = '### Quick, to the Batpoles!';
$markdown = \Dotclear\Plugin\legacyMarkdown\Helper::fromWiki($html);    // ### Quick, to the Batpoles!
```

----

Remarques :

- Depuis la version 3.0, le plugin a été renommé de `formatting-markdown` en `legacyMarkdown`.
- Lors de l’installation de la version 3.0 ou ultérieure, l’ancien plugin est désactivé s’il est installé et actif.
