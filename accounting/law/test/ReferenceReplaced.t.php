<?php
namespace law;

/**
 * `ReferenceLib::getReplaced()`, sur un registre et des citations synthétiques : le registre réel
 * bouge à chaque relecture, et la sentinelle qui lit `\Clock` ne peut éprouver qu'un côté de la date.
 *
 * Lancement : dev/test package=law file=ReferenceReplaced
 */
class ReferenceReplacedTest extends \Test {

	private const REFERENCES = [
		'CGI 286' => ['version' => 'LEGIARTI000054337091', 'replacedBy' => ['CIBS L216-40'], 'replacedAt' => '2027-01-01', 'checkedAt' => '2026-10-05'],
		'CGI 286-I' => ['article' => 'CGI 286'],
		'CGI 293 B' => ['version' => 'LEGIARTI000048837061', 'replacedBy' => ['CIBS L233-3', 'CIBS L233-21'], 'replacedAt' => '2028-07-01', 'checkedAt' => NULL],
		'CGI 298 bis' => ['version' => 'LEGIARTI000044873402', 'checkedAt' => NULL],
	];

	private const CITATIONS = [
		'CGI 286' => ['accounting/cash/ui/Cash.u.php', 'accounting/vat/ui/Ca3_2025.u.php', 'accounting/vat/ui/Ca3_2027.u.php'],
		'CGI 286-I' => ['main/presentation/ui/Legal.u.php'],
		'LEGIARTI000054337091' => ['accounting/cash/view/index.v.php'],
		'CGI 293 B' => ['commercialisation/selling/ui/Pdf.u.php'],
		'CGI 298 bis' => ['accounting/financialYear/module/FinancialYear.e.php'],
	];

	public function testNothingBeforeTheDate(): void {

		$this->setClock('2026-12-31 23:59:59');

		$this->assertEquals([], ReferenceLib::getReplaced(self::CITATIONS, \Clock::date(), self::REFERENCES), 'la veille du 2027-01-01, aucune citation n\'est encore à reprendre');

	}

	public function testCitationsFromTheDate(): void {

		$this->setClock('2027-01-01 00:00:00');

		$replaced = ReferenceLib::getReplaced(self::CITATIONS, \Clock::date(), self::REFERENCES);

		$this->assertEquals(['CGI 286', 'CGI 286-I', 'LEGIARTI000054337091'], array_keys($replaced), 'au 2027-01-01, l\'entrée datée, son renvoi et sa version citée sont rendus ; 293 B attend le 2028-07-01, 298 bis n\'a pas de date');

		$this->assertEquals([
			'replacedBy' => ['CIBS L216-40'],
			'replacedAt' => '2027-01-01',
			'files' => ['accounting/cash/ui/Cash.u.php', 'accounting/vat/ui/Ca3_2027.u.php'],
		], $replaced['CGI 286'], 'le formulaire millésimé 2025 garde son texte, celui de 2027 non');

		$this->assertEquals(['CIBS L216-40'], $replaced['CGI 286-I']['replacedBy'], 'un renvoi suit l\'entrée vers laquelle il renvoie');
		$this->assertEquals(['main/presentation/ui/Legal.u.php'], $replaced['CGI 286-I']['files']);

		$this->assertEquals(['CIBS L216-40'], $replaced['LEGIARTI000054337091']['replacedBy'], 'un lien LEGIARTI hérite de l\'entrée dont il est la version');
		$this->assertEquals(['accounting/cash/view/index.v.php'], $replaced['LEGIARTI000054337091']['files']);

	}

	public function testInvoiceMentionsLater(): void {

		$this->setClock('2028-07-01 08:00:00');

		$replaced = ReferenceLib::getReplaced(self::CITATIONS, \Clock::date(), self::REFERENCES);

		$this->assertEquals(['CIBS L233-3', 'CIBS L233-21'], $replaced['CGI 293 B']['replacedBy'] ?? NULL, 'au 2028-07-01, la mention de facture est à reprendre à son tour');
		$this->assertFalse(isset($replaced['CGI 298 bis']), 'une entrée sans replacedAt n\'est jamais rendue');

	}

	public function testOnlyOldFormsLeft(): void {

		$this->setClock('2027-06-01 12:00:00');

		$citations = ['CGI 286' => ['accounting/vat/ui/Ca3_2025.u.php', 'accounting/vat/ui/Ca3_2026.u.php']];

		$this->assertEquals([], ReferenceLib::getReplaced($citations, \Clock::date(), self::REFERENCES), 'une citation que seuls des formulaires d\'avant le millésime portent n\'est pas à reprendre');

	}

}
?>
