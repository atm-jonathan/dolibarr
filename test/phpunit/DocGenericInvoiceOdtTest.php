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
 * \file    test/phpunit/DocGenericInvoiceOdtTest.php
 * \ingroup facture
 * \brief   PHPUnit test for the steps specific to the invoice ODT generator.
 */

global $conf,$user,$langs,$db,$mysoc;
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/facture/class/facture.class.php';
require_once dirname(__FILE__).'/../../htdocs/comm/propal/class/propal.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/modules/facture/doc/doc_generic_invoice_odt.modules.php';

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
class DocGenericInvoiceOdtTest extends CommonClassTest
{
	/**
	 * @var string|null	Value of MAIN_ODT_AS_PDF_OMIT_TEMPLATE_NAME before the test, null when not set
	 */
	private $savedOmitTemplateName;

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();

		global $conf;

		$this->savedOmitTemplateName = $conf->global->MAIN_ODT_AS_PDF_OMIT_TEMPLATE_NAME ?? null;
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		if ($this->savedOmitTemplateName === null) {
			unset($conf->global->MAIN_ODT_AS_PDF_OMIT_TEMPLATE_NAME);
		} else {
			$conf->global->MAIN_ODT_AS_PDF_OMIT_TEMPLATE_NAME = $this->savedOmitTemplateName;
		}

		parent::tearDown();
	}

	/**
	 * Call a protected method of the generator.
	 *
	 * @param	string	$method		Method name
	 * @param	mixed	...$args	Arguments
	 * @return	mixed				Returned value
	 */
	private function callProtected(string $method, ...$args)
	{
		global $db;

		$reflection = new ReflectionMethod(doc_generic_invoice_odt::class, $method);
		if (PHP_VERSION_ID < 80100) {
			$reflection->setAccessible(true);
		}

		return $reflection->invoke(new doc_generic_invoice_odt($db), ...$args);
	}

	/**
	 * Return an invoice with one line per given product type.
	 *
	 * @param	array<int,int>	$productTypes	Product type of each line
	 * @param	string			$firstLineDesc	Description of the first line
	 * @return	Facture
	 */
	private function getInvoiceWithLines(array $productTypes, string $firstLineDesc = ''): Facture
	{
		global $db;

		$invoice = new Facture($db);
		foreach ($productTypes as $productType) {
			$line = new FactureLigne($db);
			$line->product_type = $productType;
			$line->desc = empty($invoice->lines) ? $firstLineDesc : '';
			$invoice->lines[] = $line;
		}

		return $invoice;
	}

	/**
	 * @return void
	 */
	public function testCategoryOfOperation()
	{
		$this->assertSame(0, $this->callProtected('getCategoryOfOperation', $this->getInvoiceWithLines([])));
		$this->assertSame(0, $this->callProtected('getCategoryOfOperation', $this->getInvoiceWithLines([Product::TYPE_PRODUCT, Product::TYPE_PRODUCT])));
		$this->assertSame(1, $this->callProtected('getCategoryOfOperation', $this->getInvoiceWithLines([Product::TYPE_SERVICE])));
		$this->assertSame(2, $this->callProtected('getCategoryOfOperation', $this->getInvoiceWithLines([Product::TYPE_SERVICE, Product::TYPE_PRODUCT])));
	}

	/**
	 * @return void
	 */
	public function testCategoryOfOperationIgnoresDepositLines()
	{
		$invoice = $this->getInvoiceWithLines([Product::TYPE_PRODUCT, Product::TYPE_SERVICE], '(DEPOSIT)');

		$this->assertSame(1, $this->callProtected('getCategoryOfOperation', $invoice));
	}

	/**
	 * @return void
	 */
	public function testFileNameOmitsTemplateNameWhenConfigured()
	{
		global $conf;

		$this->assertSame('FA01_invoice.odt', $this->callProtected('buildOdtFileName', 'FA01', 'template_invoice.odt'));

		$conf->global->MAIN_ODT_AS_PDF_OMIT_TEMPLATE_NAME = 1;
		$this->assertSame('FA01.odt', $this->callProtected('buildOdtFileName', 'FA01', 'template_invoice.odt'));
	}

	/**
	 * @return void
	 */
	public function testExtraSubstitutionHasKeysOfFirstLinkedProposal()
	{
		global $db, $langs;

		$proposal = new Propal($db);
		$proposal->initAsSpecimen();
		$proposal->ref = 'PR-PHPUNIT';
		$invoice = new Facture($db);
		$invoice->linkedObjects['propal'] = [99 => $proposal];

		$substitution = $this->callProtected('getOdtExtraSubstitutionArray', $invoice, $langs);

		$this->assertSame('PR-PHPUNIT', $substitution['propal_ref']);
		$this->assertSame([], $this->callProtected('getOdtExtraSubstitutionArray', new Facture($db), $langs));
	}
}
