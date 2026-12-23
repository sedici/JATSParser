<?php

namespace JATSParser\TemplateHandler\PDF;

use JATSParser\TemplateHandler\PDF\PDFCreationService;
use Mpdf\Mpdf;
use JATSParser\Body\Document;
use JATSParser\HTML\Document as HTMLDocument;
use JATSParser\HTML\Formula;
use APP\facades\Repo;
use JATSParser\TemplateHandler\OutputStrategy;

class PDFOutputStrategy implements OutputStrategy {

  public static function generateOutput($plugin, $fileMgr, $journalId, $localeKey, $fileId, $htmlString, $configuration, $metadata, $ojsConfiguration)
  {
    libxml_use_internal_errors(true);

    $selectedTemplate = !empty($ojsConfiguration['selected_template']) && $ojsConfiguration['selected_template'] !== 'plugins.generic.jatsParser.pdf.empty.template'
      ? $ojsConfiguration['selected_template']
      : 'UNLP';

		$privateTemplatesDir = $fileMgr->getBasePath() . "/journals/$journalId/jatsParser_templates";
		$publicTemplatesDir = $plugin->getPluginPath() . "/templates/SUMARC";

		$cacheDir = function_exists('app') && method_exists(app(), 'basePath')
			? app()->basePath('cache/t_compile')
			: (is_dir('/var/www/html/cache/t_compile') ? '/var/www/html/cache/t_compile' : sys_get_temp_dir());
		
		$publicTemplateManager = new \Smarty(); # Con esta instancia se pueden settear las rutas que se desee de Smarty, así no usamos la global de OJS.
		$publicTemplateManager->setTemplateDir($publicTemplatesDir); # La ruta es .../jatsParser/templates
		$publicTemplateManager->setCompileDir($cacheDir);

		$privateTemplateManager = new \Smarty();
		$privateTemplateManager->setTemplateDir($privateTemplatesDir);
		$privateTemplateManager->setCompileDir($cacheDir);

		$pdfCreationService = new PDFCreationService($publicTemplateManager, $privateTemplateManager);

		$tempDir = sys_get_temp_dir() . '/mpdf';

		$pdf = new Mpdf([ # Sacar los márgenes de la config de OJS (cuando exista)
			'mode' => 'utf-8',
			'PDFA' => true,
			'PDFAauto' => true,
			'tempDir' => $tempDir,
			'margin_top' => $ojsConfiguration['margin_top'] ?? 25,
			'margin_bottom' => $ojsConfiguration['margin_bottom'] ?? 30,
			'margin_left' => $ojsConfiguration['margin_left'] ?? 25,
			'margin_right' => $ojsConfiguration['margin_right'] ?? 25,
		]); # Versión 8.1.3. Los genero así para que la salida sea un PDF/A válido
		
		//$pdf->SetAnchor2Bookmark(1);

		$submissionFile = Repo::submissionFile()->get($fileId);
		$xmlPath = $fileMgr->getBasePath() . DIRECTORY_SEPARATOR . $submissionFile->getData('path');
		$jatsDocument = new Document($xmlPath);
		if (method_exists($configuration, 'setXmlFilePath')) {
			$configuration->setXmlFilePath($xmlPath);
		}
		$citeProc = new HTMLDocument($jatsDocument);
		$dom = new \DOMDocument('1.0', 'utf-8');
		$htmlHead = "<!DOCTYPE html><head><meta http-equiv='Content-Type' content='text/html'; charset=utf-8/></head>";
		$dom->loadHTML($htmlHead . $htmlString);
		// mPDF typesets neither TeX nor MathML: the formulas are drawn as vector images
		Formula::prepareForPrint($dom, dirname(__DIR__, 4) . '/vendor/mpdf/mpdf/ttfonts/FreeSerif.ttf');
		$xpath = new \DOMXPath($dom);

		$citationStyle = $plugin->getCitationStyle(\DAORegistry::getDAO('JournalDAO')->getById($journalId));
		$citeProc->setReferences($citationStyle, str_replace('_', '-', $localeKey), false);

    $result = $pdfCreationService->buildPDF($pdf, $htmlString, $xpath, $dom, $citeProc, $configuration, $metadata, $selectedTemplate, $ojsConfiguration);
    libxml_use_internal_errors(false);
    return $result;
  }

}