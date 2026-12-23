# JATSParser

PHP library that reads JATS XML and renders it as HTML, PDF and EPUB. It is the library of [JATSParserPlugin](https://github.com/sedici/JATSParserPlugin), which is what you should install to use it in OJS.

This is the SEDICI fork of [Vitaliy-1/JATSParser](https://github.com/Vitaliy-1/JATSParser). It adds PDF output with mPDF and templates, EPUB output, formulas, epigraphs and more reference types.

## Requirements

- PHP 8.2 or later, with the `dom`, `gd`, `intl`, `mbstring`, `simplexml` and `zip` extensions.
- [Composer](https://getcomposer.org/).

## Installation

```bash
git clone -b migrate/to-ojs3-5 https://github.com/sedici/JATSParser.git
cd JATSParser
composer install
```

mPDF 8.1.3 declares support up to PHP 8.2. With a later version, add `--ignore-platform-req=php+` to the `composer install` command.

## Usage

Convert a JATS XML file to HTML:

```php
require 'vendor/autoload.php';

$article = new JATSParser\Body\Document('article.xml');
$html = new JATSParser\HTML\Document($article);
$html->setReferences('apa', 'en-US');

$html->saveAsValidHTMLFile('article.html', 'Title of the article');
```

`setReferences()` takes the name of a [CSL style](https://github.com/citation-style-language/styles) and a language. Only the body and the references are rendered: article metadata is expected to come from the calling application.

Convert TeX to MathML:

```php
echo JATSParser\Math\TexToMathml::convert('\frac{a}{b}');
```

It returns `null` if the formula has a command that is not supported.

PDF and EPUB output depends on OJS classes and on the templates of JATSParserPlugin, so it cannot be used separately.

## Structure

| Path in `src/JATSParser/` | Contents |
|---|---|
| `Body/`, `Back/` | Read the text and the references |
| `HTML/` | Writes HTML and formats references with [citeproc-php](https://github.com/seboettg/citeproc-php) |
| `Math/` | Converts TeX to MathML, and MathML to SVG for the PDF |
| `TemplateHandler/` | Creates the PDF with [mPDF](https://mpdf.github.io/), and the EPUB |

## Tests

```bash
php src/JATSParser/tests/test_math.php
php src/JATSParser/tests/test_body.php
```

## Part of SUMARC

[SUMARC](https://portalderevistas.unlp.edu.ar/sumarc) is the set of OJS plugins that [PREBI-SEDICI](https://prebi-sedici.unlp.edu.ar/) (Universidad Nacional de La Plata) uses to publish articles from a single JATS XML file. In OJS 3.5 that file is the JATS XML of the publication, and every plugin reads or writes it.

This library is the rendering library of [JATSParserPlugin](https://github.com/sedici/JATSParserPlugin).

| Plugin | Role |
|---|---|
| [docxConverter](https://github.com/sedici/docxConverter) | Converts the DOCX of a submission to JATS XML |
| [texture](https://github.com/sedici/texture) | Edits the JATS XML in the browser |
| [XMLMetadataBuilder](https://github.com/sedici/XMLMetadataBuilder) | Writes the OJS metadata into the JATS XML |
| [JATSParserPlugin](https://github.com/sedici/JATSParserPlugin) | Produces the HTML, PDF and EPUB versions |
| scieloAdapter | Exports packages for SciELO (repository not public) |

## Support

Report problems in the [issue tracker](https://github.com/sedici/JATSParser/issues), with a JATS XML that reproduces them if possible.

## Credits and license

Created by Vitaliy Bezsheiko. This fork is maintained by PREBI-SEDICI, Universidad Nacional de La Plata.

Distributed under the GNU GPL v3. See [LICENSE](LICENSE).
