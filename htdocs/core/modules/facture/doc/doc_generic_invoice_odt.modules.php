<?php
/* Copyright (C) 2010-2012	Laurent Destailleur			<ely@users.sourceforge.net>
 * Copyright (C) 2012		Regis Houssin				<regis.houssin@inodbox.com>
 * Copyright (C) 2014		Marcos García				<marcosgdf@gmail.com>
 * Copyright (C) 2016		Charlie Benke				<charlie@patas-monkey.com>
 * Copyright (C) 2018-2026  Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2024		MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025		Alexandre Spangaro			<alexandre@inovea-conseil.com>
 * Copyright (C) 2026		Jonathan Lescaut			<jonathan.lescaut@atm-consulting.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */

/**
 *	\file       htdocs/core/modules/facture/doc/doc_generic_invoice_odt.modules.php
 *	\ingroup    societe
 *	\brief      File of class to build ODT documents for third parties
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/facture/modules_facture.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/doc.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/commonodtgenerator.class.php';


/**
 *	Class to build documents using ODF templates generator
 */
class doc_generic_invoice_odt extends ModelePDFFactures
{
	use CommonOdtGenerator {
		buildOdtFileBaseName as protected buildOdtFileBaseNameWithTemplateName;
	}

	/**
	 * Dolibarr version of the loaded document
	 * @var string Version, possible values are: 'development', 'experimental', 'dolibarr', 'dolibarr_deprecated' or a version string like 'x.y.z'''|'development'|'dolibarr'|'experimental'
	 */
	public $version = 'dolibarr';

	/**
	 * @var int		Position
	 */
	public $position = 70;


	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->initOdtGenerator($db, 'FACTURE_ADDON_PDF_ODT_PATH', 'Facture', 'facture', 'invoices');
		$this->odtFreeTextConst = 'INVOICE_FREE_TEXT';
		$this->odtExternalContactCode = 'BILLING';
		$this->name = "ODT/ODS templates";
		$this->option_modereg = 1;
		$this->option_condreg = 1;
	}

	/**
	 *	Return the ref alone when MAIN_ODT_AS_PDF_OMIT_TEMPLATE_NAME is set.
	 *
	 *	@param	string	$objectref		Sanitized object ref
	 *	@param	string	$templateName	Template file name
	 *	@return	string					File base name
	 */
	protected function buildOdtFileBaseName(string $objectref, string $templateName): string
	{
		if (getDolGlobalString('MAIN_ODT_AS_PDF_OMIT_TEMPLATE_NAME')) {
			return $objectref;
		}

		return $this->buildOdtFileBaseNameWithTemplateName($objectref, $templateName);
	}

	/**
	 *	Load the objects linked to the invoice, used for the propal_* keys.
	 *
	 *	@param	CommonObject	$object		Source object
	 *	@return	void
	 */
	protected function prepareOdtObject(CommonObject $object): void
	{
		$object->fetchObjectLinked(0, '', null, '');
	}

	/**
	 *	Add the propal_* keys of the first proposal linked to the invoice.
	 *
	 *	@param	CommonObject	$object			Source object
	 *	@param	Translate		$outputlangs	Output language
	 *	@return	array<string,mixed>				Substitution keys
	 */
	protected function getOdtExtraSubstitutionArray(CommonObject $object, Translate $outputlangs): array
	{
		if (empty($object->linkedObjects['propal']) || !is_array($object->linkedObjects['propal'])) {
			return [];
		}

		$proposal = array_values($object->linkedObjects['propal'])[0];

		return is_object($proposal) ? $this->get_substitutionarray_object($proposal, $outputlangs, 'propal') : [];
	}

	/**
	 *	Add the month and year keys of the invoice date and the category of operation.
	 *
	 *	@param	array<string,mixed>	$substitutionArray	Substitution array to complete
	 *	@param	CommonObject		$object				Source object
	 *	@param	Translate			$outputlangs		Output language
	 *	@return	void
	 */
	protected function completeOdtSubstitutionArray(array &$substitutionArray, CommonObject $object, Translate $outputlangs): void
	{
		'@phan-var-force Facture $object';

		$substitutionArray['object_PREVIOUS_MONTH'] = dol_print_date(dol_time_plus_duree($object->date, -1, 'm'), '%m');
		$substitutionArray['object_MONTH'] = dol_print_date($object->date, '%m');
		$substitutionArray['object_NEXT_MONTH'] = dol_print_date(dol_time_plus_duree($object->date, 1, 'm'), '%m');
		$substitutionArray['object_PREVIOUS_MONTH_TEXT'] = dol_print_date(dol_time_plus_duree($object->date, -1, 'm'), '%B');
		$substitutionArray['object_MONTH_TEXT'] = dol_print_date($object->date, '%B');
		$substitutionArray['object_NEXT_MONTH_TEXT'] = dol_print_date(dol_time_plus_duree($object->date, 1, 'm'), '%B');
		$substitutionArray['object_PREVIOUS_YEAR'] = dol_print_date(dol_time_plus_duree($object->date, -1, 'y'), '%Y');
		$substitutionArray['object_YEAR'] = dol_print_date($object->date, '%Y');
		$substitutionArray['object_NEXT_YEAR'] = dol_print_date(dol_time_plus_duree($object->date, 1, 'y'), '%Y');
		$substitutionArray['object_productorservice_operation'] = $outputlangs->transnoentities("MentionCategoryOfOperations".$this->getCategoryOfOperation($object));
	}

	/**
	 *	Return the category of operation of the invoice, deposit lines ignored.
	 *
	 *	@param	CommonObject	$object		Invoice
	 *	@return	int<0,2>					0 = products only or no line, 1 = services only, 2 = products and services
	 */
	protected function getCategoryOfOperation(CommonObject $object): int
	{
		$nbProduct = 0;
		$nbService = 0;
		foreach ((is_array($object->lines) ? $object->lines : []) as $line) {
			/** @var FactureLigne $line */
			if ($line->isDepositLine()) {
				continue;
			}
			if ($line->product_type == Product::TYPE_PRODUCT) {
				$nbProduct++;
			} elseif ($line->product_type == Product::TYPE_SERVICE) {
				$nbService++;
			}
			if ($nbProduct > 0 && $nbService > 0) {
				return 2;
			}
		}

		return ($nbProduct == 0 && $nbService > 0) ? 1 : 0;
	}
}
