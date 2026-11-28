<?php
/* Copyright (C) 2010-2012 	Laurent Destailleur <eldy@users.sourceforge.net>
 * Copyright (C) 2012		Juanjo Menent		<jmenent@2byte.es>
 * Copyright (C) 2016		Charlie Benke		<charlie@patas-monkey.com>
 * Copyright (C) 2018-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024		MDW							<mdeweerd@users.noreply.github.com>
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
 *	\file       htdocs/core/modules/propale/doc/doc_generic_proposal_odt.modules.php
 *	\ingroup    societe
 *	\brief      File of class to build ODT documents for third parties
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/propale/modules_propale.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/doc.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/signature.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/commonodtgenerator.class.php';


/**
 *	Class to build documents using ODF templates generator
 */
class doc_generic_proposal_odt extends ModelePDFPropales
{
	use CommonOdtGenerator;

	/**
	 * @var array{0:int,1:int} Minimum version of PHP required by module.
	 * e.g.: PHP ≥ 7.0 = array(7, 0)
	 */
	public $phpmin = [7, 0];

	/**
	 * @var string Version, possible values are: 'development', 'experimental', 'dolibarr', 'dolibarr_deprecated' or a version string like 'x.y.z'''|'development'|'dolibarr'|'experimental' Dolibarr version of the loaded document
	 */
	public $version = 'dolibarr';


	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->initOdtGenerator($db, 'PROPALE_ADDON_PDF_ODT_PATH', 'Propal', 'propal', 'proposals');
		$this->odtFreeTextConst = 'PROPOSAL_FREE_TEXT';
		$this->odtExternalContactCode = 'CUSTOMER';
	}

	/**
	 *	Load the extrafields of the proposal.
	 *
	 *	@param	CommonObject	$object		Source object
	 *	@return	void
	 */
	protected function prepareOdtObject(CommonObject $object): void
	{
		$object->fetch_optionals();
	}

	/**
	 *	Add the IBAN and BIC of the default bank account of the thirdparty.
	 *
	 *	@param	CommonObject	$object			Source object
	 *	@param	Translate		$outputlangs	Output language
	 *	@return	array<string,mixed>				Substitution keys
	 */
	protected function getOdtExtraSubstitutionArray(CommonObject $object, Translate $outputlangs): array
	{
		include_once DOL_DOCUMENT_ROOT.'/societe/class/companybankaccount.class.php';

		$companybankaccount = new CompanyBankAccount($this->db);
		if (is_object($object->thirdparty)) {
			// @phan-suppress-next-line PhanPluginSuspiciousParamPosition
			$companybankaccount->fetch(0, '', $object->thirdparty->id);
		}

		return [
			'company_default_bank_iban' => $companybankaccount->iban,
			'company_default_bank_bic' => $companybankaccount->bic,
		];
	}

	/**
	 *	Tell whether a default template can be chosen for each status of the proposal.
	 *
	 *	@return	bool
	 */
	private function isOdtDefaultModelChoiceEnabled(): bool
	{
		return getDolGlobalInt('MAIN_PROPAL_CHOOSE_ODT_DOCUMENT') > 0;
	}

	/**
	 *	Return the hidden inputs of the default template constants, when they can be chosen.
	 *
	 *	@return	string	HTML
	 */
	protected function getOdtSetupExtraHiddenInputs(): string
	{
		if (!$this->isOdtDefaultModelChoiceEnabled()) {
			return '';
		}

		$html = '<input type="hidden" name="param2" value="PROPALE_ADDON_PDF_ODT_DEFAULT">';
		$html .= '<input type="hidden" name="param3" value="PROPALE_ADDON_PDF_ODT_TOBILL">';
		$html .= '<input type="hidden" name="param4" value="PROPALE_ADDON_PDF_ODT_CLOSED">';

		return $html;
	}

	/**
	 *	Return the selects of the default template for creation, to bill and closed proposals.
	 *
	 *	@param	Translate	$langs		Language object
	 *	@param	Form		$form		Form helper
	 *	@return	string					HTML
	 */
	protected function getOdtSetupExtraHtml(Translate $langs, Form $form): string
	{
		if (!$this->isOdtDefaultModelChoiceEnabled()) {
			return '';
		}

		$list = ModelePDFPropales::liste_modeles($this->db);
		$selects = [
			'value2' => ['DefaultModelPropalCreate', 'PROPALE_ADDON_PDF_ODT_DEFAULT'],
			'value3' => ['DefaultModelPropalToBill', 'PROPALE_ADDON_PDF_ODT_TOBILL'],
			'value4' => ['DefaultModelPropalClosed', 'PROPALE_ADDON_PDF_ODT_CLOSED'],
		];

		$html = '<table width="50%">';
		foreach ($selects as $htmlname => list($label, $const)) {
			$html .= '<tr>';
			$html .= '<td width="60%">'.$langs->trans($label).'</td>';
			$html .= '<td colspan="">';
			$html .= $form->selectarray($htmlname, $list, getDolGlobalString($const));
			$html .= "</td></tr>";
		}
		$html .= '</table>';

		return $html;
	}
}
