<?php

namespace JATSParser\TemplateHandler\PDF;

use DOMDocument;

abstract class PDFProcessingService
{
  /** Filas a partir de las cuales una tabla puede cortarse entre páginas */
  private const MAX_UNBROKEN_ROWS = 25;

  public static function citeToLink($node, $dom, $xpath, $config)
  {
    $rawHref = urldecode($node->getAttribute('href'));
    $rawHref = str_replace('#', '', $rawHref);
    $refs = array_values(array_filter(preg_split('/\s+/', trim($rawHref))));

    if (empty($refs)) {
      return;
    }

    $rawText = trim($node->textContent);
    $prefix = '';
    $suffix = '';

    if (substr($rawText, 0, 1) === '[' && substr($rawText, -1) === ']') {
      $prefix = '[';
      $suffix = ']';
      $cleanText = trim($rawText, '[]');
    } elseif (substr($rawText, 0, 1) === '(' && substr($rawText, -1) === ')') {
      $prefix = '(';
      $suffix = ')';
      $cleanText = trim($rawText, '()');
    } else {
      $cleanText = $rawText;
    }

    // Determine text separator: ';' for APA/author-year, ',' for numeric.
    // If there is only one ref, never split the text: the comma in APA "Autor, Año"
    // is part of a single citation, not a delimiter between multiple citations.
    if (count($refs) === 1) {
      $textParts = [$cleanText];
      $delim = '; ';
    } elseif (strpos($cleanText, ';') !== false) {
      $textParts = array_map('trim', explode(';', $cleanText));
      $delim = '; ';
    } elseif (strpos($cleanText, ',') !== false) {
      $textParts = array_map('trim', explode(',', $cleanText));
      $delim = ', ';
    } else {
      $textParts = [$cleanText];
      $delim = '; ';
    }

    $fragment = $dom->createDocumentFragment();

    if ($prefix !== '') {
      $fragment->appendChild($dom->createTextNode($prefix));
    }

    if (count($textParts) === count($refs)) {
      for ($i = 0; $i < count($refs); $i++) {
        $anchorNode = $dom->createElement('a');
        $anchorNode->setAttribute('name', 'citation_' . $refs[$i]);
        $anchorNode->setAttribute('id', 'citation_' . $refs[$i]);
        $fragment->appendChild($anchorNode);

        $newNode = $dom->createElement('a', $textParts[$i]);
        $newNode->setAttribute('href', '#' . $refs[$i]);
        $newNode->setAttribute('class', 'citation-link');
        $fragment->appendChild($newNode);

        if ($i < count($refs) - 1) {
          $fragment->appendChild($dom->createTextNode($delim));
        }
      }
    } else {
      // Create anchor tags for all reference IDs so return arrows in bibliography work
      for ($i = 0; $i < count($refs); $i++) {
        $anchorNode = $dom->createElement('a');
        $anchorNode->setAttribute('name', 'citation_' . $refs[$i]);
        $anchorNode->setAttribute('id', 'citation_' . $refs[$i]);
        $fragment->appendChild($anchorNode);
      }

      if (count($textParts) > 1) {
        for ($i = 0; $i < count($textParts); $i++) {
          $refId = isset($refs[$i]) ? $refs[$i] : $refs[count($refs) - 1];
          $newNode = $dom->createElement('a', $textParts[$i]);
          $newNode->setAttribute('href', '#' . $refId);
          $newNode->setAttribute('class', 'citation-link');
          $fragment->appendChild($newNode);

          if ($i < count($textParts) - 1) {
            $fragment->appendChild($dom->createTextNode($delim));
          }
        }
      } else {
        // Fallback for single text block mapped to multiple refs
        for ($i = 0; $i < count($refs); $i++) {
          $newNode = $dom->createElement('a', $cleanText);
          $newNode->setAttribute('href', '#' . $refs[$i]);
          $newNode->setAttribute('class', 'citation-link');
          $fragment->appendChild($newNode);
          if ($i < count($refs) - 1) {
            $fragment->appendChild($dom->createTextNode($delim));
          }
        }
      }
    }

    if ($suffix !== '') {
      $fragment->appendChild($dom->createTextNode($suffix));
    }

    $node->parentNode->replaceChild($fragment, $node);
  }

  public static function footnoteToLink($node, $dom)
  {
    $rawHref = urldecode($node->getAttribute('href'));
    $rawHref = str_replace(['#', 'fn-'], '', $rawHref);
    $refs = array_values(array_filter(preg_split('/\s+/', trim($rawHref))));

    if (empty($refs)) {
      return;
    }

    $rawText = trim($node->textContent);
    $numbers = array_map('trim', explode(',', $rawText));

    $fragment = $dom->createDocumentFragment();

    for ($i = 0; $i < count($numbers); $i++) {
      $refId = isset($refs[$i]) ? $refs[$i] : $refs[count($refs) - 1];

      $anchorNode = $dom->createElement('a');
      $anchorNode->setAttribute('name', 'citation_' . $refId);
      $anchorNode->setAttribute('id', 'citation_' . $refId);
      $fragment->appendChild($anchorNode);

      $sup = $dom->createElement('sup');
      $newNode = $dom->createElement('a', $numbers[$i]);
      $newNode->setAttribute('href', '#' . $refId);
      $newNode->setAttribute('class', 'footnote-link');
      $sup->appendChild($newNode);
      $fragment->appendChild($sup);

      if ($i < count($numbers) - 1) {
        $fragment->appendChild($dom->createElement('sup', ','));
      }
    }

    $node->parentNode->replaceChild($fragment, $node);
  }

  public static function setReferencesAnchors($referencesAPA, $referencesNodes)
  { # Creo el HTML para las references
    $references = [];
    for ($i = 0; $i < count($referencesNodes); $i++) {
      $id = $referencesNodes[$i]->getAttribute('id');

      $tempDom = new DOMDocument();
      $tempNode = $tempDom->importNode($referencesNodes[$i], true);
      $tempDom->appendChild($tempNode);

      $references[$i] = ["id" => $id, "text" => $tempDom->saveHTML()];
    }
    return $references;
  }

  public static function setFootnotesAnchors($footnotesNodes)
  { # Creo el HTML para las footnotes
    $footnotes = [];
    for ($i = 0; $i < count($footnotesNodes); $i++) {
      $id = str_replace('fn-', '', $footnotesNodes[$i]->getAttribute('id'));

      $tempDom = new DOMDocument();
      $tempNode = $tempDom->importNode($footnotesNodes[$i], true);
      $tempDom->appendChild($tempNode);

      $footnotes[$i] = ["id" => $id, "text" => $tempDom->saveHTML()];
    }
    return $footnotes;
  }

  public static function processCitations($a, $dom, $type)
  { # Agrego las tags <a> vacías de las citas
    $id = $a->getAttribute('href');
    $id = trim($id, '#');
    $id = trim($id, 'fn-');
    $id = $type . $id;

    $newTag = $dom->createElement('a', '');
    $newTag->setAttribute('name', $id);
    $newTag->setAttribute('id', $id);

    if ($a->nextSibling) {
      $a->parentNode->insertBefore($newTag, $a->nextSibling);
    } else {
      $a->parentNode->appendChild($newTag);
    }
  }

  public static function processFootnotes($footnotesSection, $footnotes, $dom)
  {
    $listContainer = $dom->createElement('ul');
    foreach ($footnotes as $footnote) {
      $li = $dom->createElement('li');

      $newNode = $dom->createElement('a', '');
      $newNode->setAttribute('name', $footnote['id']);
      $newNode->setAttribute('id', $footnote['id']);
      $li->appendChild($newNode);

      $ref = $dom->createDocumentFragment();
      $ref->appendXML($footnote['text']);

      # Buscar el primer div dentro del fragmento y agregar la flecha 
      $tempDom = new \DOMDocument();
      $tempDom->loadHTML('<?xml encoding="utf-8" ?>' . $footnote['text']);
      $divs = $tempDom->getElementsByTagName('div');
      if ($divs->length > 0) {
        $div = $divs->item(0);

        // Evitar agregar la flecha si ya existe una con la clase "return-arrow"
        $hasReturnArrow = false;
        foreach ($div->getElementsByTagName('a') as $aNode) {
          if (strpos($aNode->getAttribute('class'), 'return-arrow') !== false) {
            $hasReturnArrow = true;
            break;
          }
        }

        if (!$hasReturnArrow) {
          $arrowLink = $tempDom->createElement('a', ' ↑');
          $arrowLink->setAttribute('href', '#citation_' . $footnote['id']);
          $div->appendChild($arrowLink);
        }

        $newHtml = '';
        foreach ($tempDom->getElementsByTagName('body')->item(0)->childNodes as $child) {
          $newHtml .= $tempDom->saveXML($child); # XML: appendXML() descarta las notas con <br>, <img> o entidades de HTML
        }
        $ref = $dom->createDocumentFragment();
        $ref->appendXML($newHtml);
      } else {
        # Si no hay div, agrega la flecha al final si no existe ya
        $hasReturnArrow = false;
        foreach ($tempDom->getElementsByTagName('a') as $aNode) {
          if (strpos($aNode->getAttribute('class'), 'return-arrow') !== false) {
            $hasReturnArrow = true;
            break;
          }
        }

        if (!$hasReturnArrow) {
          $arrowLink = $dom->createElement('a', ' ↑');
          $arrowLink->setAttribute('href', '#citation_' . $footnote['id']);
          $ref->appendChild($arrowLink);
        }
      }

      $li->appendChild($ref);
      $listContainer->appendChild($li);
    }

    if ($footnotesSection) $footnotesSection->appendChild($listContainer);
  }

  public static function processReferences($referencesSection, $references, $dom)
  {
    $listContainer = $dom->createElement('ul');
    foreach ($references as $reference) {
      # Si el texto ya es un <li> con la referencia, se parsea y agrega las flechitas
      if (preg_match('/^<li[^>]*>.*<\/li>$/s', trim($reference['text']))) {
        $tempDom = new \DOMDocument();
        $tempDom->loadHTML('<?xml encoding="utf-8" ?>' . $reference['text']);
        $liNodes = $tempDom->getElementsByTagName('li');
        if ($liNodes->length > 0) {
          $li = $liNodes->item(0);
          # <a> vacío para navegación interna, SI NO SE USA NO ANDAN LOS HREF
          $anchor = $tempDom->createElement('a', '');
          $anchor->setAttribute('name', $reference['id']);
          $anchor->setAttribute('id', $reference['id']);
          $li->insertBefore($anchor, $li->firstChild);

          // Evitar agregar la flecha si ya existe una con la clase "return-arrow"
          $hasReturnArrow = false;
          foreach ($li->getElementsByTagName('a') as $aNode) {
            if (strpos($aNode->getAttribute('class'), 'return-arrow') !== false) {
              $hasReturnArrow = true;
              break;
            }
          }

          if (!$hasReturnArrow) {
            $arrowLink = $tempDom->createElement('a', ' ↑');
            $arrowLink->setAttribute('href', '#citation_' . $reference['id']);
            $li->appendChild($arrowLink);
          }

          $importedLi = $dom->importNode($li, true);
          $listContainer->appendChild($importedLi);
          continue;
        }
      }
      # Si no es un <li>, usar el método anterior (nunca debería llegar a pasar, pero quien sabe)
      $li = $dom->createElement('li');
      $anchor = $dom->createElement('a', '');
      $anchor->setAttribute('name', $reference['id']);
      $anchor->setAttribute('id', $reference['id']);
      $li->appendChild($anchor);
      $ref = $dom->createDocumentFragment();
      $ref->appendXML($reference['text']);
      $li->appendChild($ref);

      // Evitar agregar la flecha si ya existe una con la clase "return-arrow"
      if (strpos($reference['text'], 'class="return-arrow"') === false && strpos($reference['text'], "class='return-arrow'") === false) {
        $arrowLink = $dom->createElement('a', ' ↑');
        $arrowLink->setAttribute('href', '#citation_' . $reference['id']);
        $li->appendChild($arrowLink);
      }

      $listContainer->appendChild($li);
    }
    if ($referencesSection) $referencesSection->appendChild($listContainer);
  }

  public static function replaceCitationsContent(\DOMXPath $xpath, $config)
  {
    $actualCitationStyle = $config->getCitationStyle();
    $cslDetectorPath = dirname(__DIR__, 5) . '/classes/components/forms/CitationStyles/Core/CslCategoryDetector.php';
    if (file_exists($cslDetectorPath)) {
      require_once $cslDetectorPath;
    }
    $supportedCitationStyles = $config::getSupportedCustomCitationStyles();
    $hasMultipleForms = class_exists('\\PKP\\components\\forms\\CitationStyles\\Core\\CslCategoryDetector')
      ? \PKP\components\forms\CitationStyles\Core\CslCategoryDetector::hasMultipleCitationForms((string)$actualCitationStyle)
      : ($supportedCitationStyles && in_array(strtolower($actualCitationStyle), $supportedCitationStyles));

    if ($hasMultipleForms) {
      $publicationId = $config->getPublicationId();
      $localeKey = $config->getLocaleKeyConfig();

      $customPublicationSettingsDAO = new \CustomPublicationSettingsDAO();
      $settings = $customPublicationSettingsDAO->getSetting($publicationId, 'jatsParser::citationTableData', $localeKey);

      $resolvedMap = [];

      // 1. Calculate complete map with default APA values from TableHTML if XML path is available
      $xmlPath = method_exists($config, 'getXmlFilePath') ? $config->getXmlFilePath() : null;
      if ($xmlPath && file_exists($xmlPath)) {
        require_once dirname(__DIR__, 5) . '/classes/components/forms/TableHTML.php';
        $publication = \APP\facades\Repo::publication()->get($publicationId);
        if ($publication) {
          $tableHTML = new \PKP\components\forms\TableHTML($actualCitationStyle, $xmlPath, $settings, $publication, $localeKey);
          if (method_exists($tableHTML, 'getResolvedCitationsMap')) {
            $resolvedMap = $tableHTML->getResolvedCitationsMap();
          }
        }
      }

      // 2. Overlay any directly saved custom citations from settings
      if ($settings && !empty($settings['fileId']) && is_array($settings['fileId'])) {
        foreach ($settings['fileId'] as $fileId => $xrefData) {
          if (is_array($xrefData)) {
            foreach ($xrefData as $xrefId => $citationText) {
              if ($citationText !== null && $citationText !== '') {
                $resolvedMap[$xrefId] = $citationText;
              }
            }
          }
        }
      }

      // 3. Replace citations content in DOM
      if (!empty($resolvedMap)) {
        $refs = $xpath->evaluate('//a[@href]');
        foreach ($refs as $ref) {
          $id = $ref->getAttribute('id');
          if (isset($resolvedMap[$id]) && $resolvedMap[$id] !== '') {
            $ref->nodeValue = $resolvedMap[$id];
          }
        }
      }
    }
  }

  public static function processExternalLinks(\DOMDocument $dom)
  {
    $xpath = new \DOMXPath($dom);
    $externalLinks = $xpath->evaluate('//ext-link');
    foreach ($externalLinks as $link) {
      $a = $dom->createElement('a', $link->textContent);
      if ($link->hasAttribute('xlink:href')) {
        $a->setAttribute('href', $link->getAttribute('xlink:href'));
      }
      $link->parentNode->replaceChild($a, $link);
    }

    return $dom->saveHTML();
  }

  public static function tableToLink($node, $dom, $xpath = null)
  {
    $tableId  = ltrim($node->getAttribute('href'), '#'); // e.g. "T1"
    $anchorId = 'citation_table_' . bin2hex(random_bytes(4)); // ID único por cita

    $anchorNode = $dom->createElement('a');
    $anchorNode->setAttribute('name', $anchorId);
    $anchorNode->setAttribute('id', $anchorId);

    if ($node->nextSibling) {
      $node->parentNode->insertBefore($anchorNode, $node->nextSibling);
    } else {
      $node->parentNode->appendChild($anchorNode);
    }

    $node->setAttribute('data-citation-anchor', $anchorId);
  }

  public static function addTableReturnArrows($dom, $xpath)
  {
    foreach ($xpath->query('//table[@id]') as $tableNode) {
      $tableId = $tableNode->getAttribute('id');

      // Ancla explícita para que mPDF pueda navegar hacia la tabla (ida)
      $tableAnchor = $dom->createElement('a');
      $tableAnchor->setAttribute('name', $tableId);
      $tableNode->parentNode->insertBefore($tableAnchor, $tableNode);

      $citations = $xpath->query('//a[@data-citation-anchor and @href="#' . $tableId . '"]');
      if ($citations->length === 0) continue;

      $caption = $xpath->query('.//caption', $tableNode)->item(0);
      if (!$caption) {
        $caption = $dom->createElement('caption');
        if ($tableNode->firstChild) {
          $tableNode->insertBefore($caption, $tableNode->firstChild);
        } else {
          $tableNode->appendChild($caption);
        }
      }

      $arrowContainer = $dom->createElement('span');
      $arrowContainer->setAttribute('class', 'table-return-arrows');
      $caption->appendChild($arrowContainer);

      // Usar solo la primera cita encontrada para la flecha de retorno
      $firstCitation = $citations->item(0);
      $anchorId = $firstCitation->getAttribute('data-citation-anchor');
      
      if ($anchorId) {
        $arrow = $dom->createElement('a');
        $arrow->appendChild($dom->createTextNode(' ↑'));
        $arrow->setAttribute('href', '#' . $anchorId);
        $arrow->setAttribute('class', 'return-arrow');
        $arrowContainer->appendChild($arrow);
      }
    }
  }

  public static function figureToLink($node, $dom, $xpath = null)
  {
    $figureId = ltrim($node->getAttribute('href'), '#'); // e.g. "F1"
    $anchorId = 'citation_figure_' . bin2hex(random_bytes(4)); // ID único por cita

    $anchorNode = $dom->createElement('a');
    $anchorNode->setAttribute('name', $anchorId);
    $anchorNode->setAttribute('id', $anchorId);

    if ($node->nextSibling) {
      $node->parentNode->insertBefore($anchorNode, $node->nextSibling);
    } else {
      $node->parentNode->appendChild($anchorNode);
    }

    $node->setAttribute('data-citation-anchor', $anchorId);
  }

  public static function addFigureReturnArrows($dom, $xpath)
  {
    foreach ($xpath->query('//figure[@id]') as $figureNode) {
      $figureId = $figureNode->getAttribute('id');

      // Ancla explícita para navegación de ida (mPDF)
      $figureAnchor = $dom->createElement('a');
      $figureAnchor->setAttribute('name', $figureId);
      $figureNode->parentNode->insertBefore($figureAnchor, $figureNode);

      $citations = $xpath->query('//a[@data-citation-anchor and @href="#' . $figureId . '"]');
      if ($citations->length === 0) continue;

      // Intentamos adjuntar la flecha directamente al título o al label, para que no quede al final de las notas
      $targetForArrow = $xpath->query('.//span[contains(@class, "title")]', $figureNode)->item(0);
      if (!$targetForArrow) {
        $targetForArrow = $xpath->query('.//span[contains(@class, "label")]', $figureNode)->item(0);
      }
      if (!$targetForArrow) {
        $targetForArrow = $xpath->query('.//p[contains(@class, "caption")]', $figureNode)->item(0);
      }
      if (!$targetForArrow) {
        $targetForArrow = $dom->createElement('p');
        $targetForArrow->setAttribute('class', 'caption');
        $figureNode->appendChild($targetForArrow);
      }

      $arrowContainer = $dom->createElement('span');
      $arrowContainer->setAttribute('class', 'figure-return-arrows');
      $targetForArrow->appendChild($arrowContainer);

      // En PDF usamos solo la primera cita encontrada para la flecha de retorno como fallback
      $firstCitation = $citations->item(0);
      $anchorId = $firstCitation->getAttribute('data-citation-anchor');
      
      if ($anchorId) {
        $arrow = $dom->createElement('a');
        $arrow->appendChild($dom->createTextNode(' ↑'));
        $arrow->setAttribute('href', '#' . $anchorId);
        $arrow->setAttribute('class', 'return-arrow');
        $arrowContainer->appendChild($arrow);
      }
    }
  }

  /**
   * Encierra cada tabla y sus notas en <div class="table-block">, para que las plantillas puedan mantener el título, la
   * tabla y las notas en la misma página. Las tablas largas quedan afuera y se cortan entre páginas: si no, mPDF las
   * achica hasta que entran en una sola
   */
  public static function wrapTables(\DOMDocument $dom, \DOMXPath $xpath)
  {
    foreach (iterator_to_array($xpath->query('//table[not(contains(@class, "formula-table"))][not(ancestor::table)]')) as $table) {
      if ($xpath->query('.//tr', $table)->length > self::MAX_UNBROKEN_ROWS) {
        $table->setAttribute('style', 'page-break-inside: auto; ' . $table->getAttribute('style'));
        continue;
      }
      $block = $dom->createElement('div');
      $block->setAttribute('class', 'table-block');
      $notes = $table->nextSibling;
      $table->parentNode->insertBefore($block, $table);
      $block->appendChild($table);
      if ($notes instanceof \DOMElement && str_contains($notes->getAttribute('class'), 'table-notes')) {
        $block->appendChild($notes);
      }
    }
  }

  /**
   * Encierra los títulos seguidos (sección y subsección) con su primer párrafo en <div class="heading-block">. mPDF solo
   * mantiene un título junto al bloque siguiente, así que el primero podía quedar solo al pie de la página
   */
  public static function wrapHeadings(\DOMDocument $dom, \DOMXPath $xpath)
  {
    $isHeading = fn($node) => $node instanceof \DOMElement && preg_match('/^h[2-6]$/', $node->nodeName);
    $next = function ($node) {
      do { $node = $node->nextSibling; } while ($node instanceof \DOMText && trim($node->textContent) === '');
      return $node;
    };
    foreach (iterator_to_array($xpath->query('//h2|//h3|//h4|//h5')) as $heading) {
      if ($heading->parentNode->nodeName === 'div' && $heading->parentNode->getAttribute('class') === 'heading-block') continue;
      $nodes = [$heading];
      while ($isHeading($node = $next(end($nodes)))) $nodes[] = $node;
      if (count($nodes) < 2 || !$node instanceof \DOMElement || $node->nodeName !== 'p') continue;
      $nodes[] = $node;
      $block = $dom->createElement('div');
      $block->setAttribute('class', 'heading-block');
      $heading->parentNode->insertBefore($block, $heading);
      foreach ($nodes as $node) $block->appendChild($node);
    }
  }

  public static function setTablesClass($bodyXpath, $term)
  {
    // Las tablas que alinean el número de una fórmula no son tablas del artículo
    $items = $bodyXpath->query('//' . $term . '[not(ancestor-or-self::table[contains(@class, "formula-table")])]');

    foreach ($items as $item) {
      $item->setAttribute('class', 'table');
    }

    return $items;
  }

  private function setCustomMargins($filepath, $templateManager)
  {
    $html = $templateManager->fetch($filepath);

    $dom = new DOMDocument('1.0', 'utf-8');
    $dom->loadHTML($html);
    $xpath = new \DOMXPath($dom);

    $margins = ['top', 'bottom', 'left', 'right'];
    $marginValues = ['top' => '25mm', 'bottom' => '30mm', 'left' => '20mm', 'right' => '20mm'];

    foreach ($margins as $margin) {
      $query = "//margin-$margin";
      $nodes = $xpath->query($query);
      foreach ($nodes as $node) {
        $size = $node->getAttribute('size');
        if ($size) {
          $marginValues[$margin] = $size;
        }
        if ($node->parentNode) {
          $node->parentNode->removeChild($node);
        }
      }
    }

    $style = "<style>
          @page {
              margin-top: {$marginValues['top']};
              margin-bottom: {$marginValues['bottom']};
              margin-left: {$marginValues['left']};
              margin-right: {$marginValues['right']};
          }
      </style>";

    return $style;
  }

  public static function checkPageBreak($html, $pdf) {
    if((str_contains($html, '<pagebreak />')) || (str_contains($html, '<pagebreak/>'))) {
      $pdf->addPage();
    }
    
    if((str_contains($html, '<break />')) || (str_contains($html, '<break/>'))) {
      $html = str_replace('<break />', '<pagebreak />', $html);
      $html = str_replace('<break/>', '<pagebreak />', $html);
    }

    return $html;
  }
}
