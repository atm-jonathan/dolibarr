<?php
/* Copyright (C) 2026		Jonathan Lescaut			<jonathan.lescaut@atm-consulting.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    test/phpunit/DocGenericProposalOdtTest.php
 * \ingroup propale
 * \brief   PHPUnit test for the steps specific to the proposal ODT generator.
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/comm/propal/class/propal.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/companybankaccount.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/class/html.form.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/modules/propale/doc/doc_generic_proposal_odt.modules.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

$langs->load("main");


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class DocGenericProposalOdtTest extends CommonClassTest
{
	/**
	 * @var string	Output and temporary directory of the generated documents
	 */
	private $workDir;

	/**
	 * @var array<string,mixed>	Proposal module directories and constants changed by a test, restored in tearDown()
	 */
	private $saved = [];

	/**
	 * Point the proposal module directories to a private work directory.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf;

		parent::setUp();

		$this->workDir = sys_get_temp_dir().'/dolibarr-phpunit-proposal-odt-'.getmypid();
		dol_mkdir($this->workDir);

		$this->saved = [
			'multidir_output' => $conf->propal->multidir_output ?? null,
			'multidir_temp' => $conf->propal->multidir_temp ?? null,
			'dir_output' => $conf->propal->dir_output ?? null,
			'dir_temp' => $conf->propal->dir_temp ?? null,
			'MAIN_PROPAL_CHOOSE_ODT_DOCUMENT' => $conf->global->MAIN_PROPAL_CHOOSE_ODT_DOCUMENT ?? null,
			'PROPALE_ADDON_PDF_ODT_PATH' => $conf->global->PROPALE_ADDON_PDF_ODT_PATH ?? null,
		];
		$conf->propal->multidir_output = [$conf->entity => $this->workDir];
		$conf->propal->multidir_temp = [$conf->entity => $this->workDir.'/temp'];
		$conf->propal->dir_output = $this->workDir;
		$conf->propal->dir_temp = $this->workDir.'/temp';
		$conf->global->PROPALE_ADDON_PDF_ODT_PATH = DOL_DOCUMENT_ROOT.'/install/doctemplates/proposals';
	}

	/**
	 * Restore the proposal module directories and constants, remove the work directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		$conf->propal->multidir_output = $this->saved['multidir_output'];
		$conf->propal->multidir_temp = $this->saved['multidir_temp'];
		$conf->propal->dir_output = $this->saved['dir_output'];
		$conf->propal->dir_temp = $this->saved['dir_temp'];
		foreach (['MAIN_PROPAL_CHOOSE_ODT_DOCUMENT', 'PROPALE_ADDON_PDF_ODT_PATH'] as $constant) {
			if ($this->saved[$constant] === null) {
				unset($conf->global->$constant);
			} else {
				$conf->global->$constant = $this->saved[$constant];
			}
		}

		dol_delete_dir_recursive($this->workDir);

		parent::tearDown();
	}

	/**
	 * @return void
	 */
	public function testExtraSubstitutionHasDefaultBankAccountOfThirdparty()
	{
		global $db, $user, $langs;

		$thirdparty = new Societe($db);
		$thirdparty->name = 'PHPUNIT ODT PROPOSAL';
		$thirdparty->client = 1;
		$thirdparty->code_client = -1;
		$this->assertGreaterThan(0, $thirdparty->create($user), (string) $thirdparty->error);

		$account = new CompanyBankAccount($db);
		$account->socid = $thirdparty->id;
		$account->label = 'PHPUNIT';
		$account->iban = 'FR7630006000011234567890189';
		$account->bic = 'AGRIFRPP';
		$account->default_rib = 1;
		$this->assertGreaterThan(0, $account->create($user), (string) $account->error);
		$this->assertGreaterThan(0, $account->update($user), (string) $account->error);

		$proposal = new Propal($db);
		$proposal->initAsSpecimen();
		$proposal->thirdparty = $thirdparty;

		$method = new ReflectionMethod(doc_generic_proposal_odt::class, 'getOdtExtraSubstitutionArray');
		if (PHP_VERSION_ID < 80100) {
			$method->setAccessible(true);
		}
		$substitution = $method->invoke(new doc_generic_proposal_odt($db), $proposal, $langs);

		$this->assertSame('FR7630006000011234567890189', $substitution['company_default_bank_iban']);
		$this->assertSame('AGRIFRPP', $substitution['company_default_bank_bic']);
	}

	/**
	 * @return void
	 */
	public function testSetupShowsDefaultModelSelectsOnlyWhenEnabled()
	{
		global $db, $conf, $langs;

		$generator = new doc_generic_proposal_odt($db);

		$conf->global->MAIN_PROPAL_CHOOSE_ODT_DOCUMENT = 0;
		$html = $generator->info($langs);
		$this->assertStringNotContainsString('name="param2"', $html);
		$this->assertStringNotContainsString('name="value2"', $html);

		$conf->global->MAIN_PROPAL_CHOOSE_ODT_DOCUMENT = 1;
		$html = $generator->info($langs);
		$this->assertStringContainsString('name="param4" value="PROPALE_ADDON_PDF_ODT_CLOSED"', $html);
		$this->assertStringContainsString('name="value4"', $html);
	}

	/**
	 * @return void
	 */
	public function testWriteFileGeneratesSpecimen()
	{
		global $db, $langs;

		$proposal = new Propal($db);
		$proposal->initAsSpecimen();
		$generator = new doc_generic_proposal_odt($db);

		// A specimen has no entity: the temporary directory must still be resolved.
		$result = $generator->write_file($proposal, $langs, DOL_DOCUMENT_ROOT.'/install/doctemplates/proposals/template_proposal.odt');

		$this->assertSame(1, $result, $generator->error);
		$this->assertFileExists($this->workDir.'/SPECIMEN_proposal.odt');
	}
}
