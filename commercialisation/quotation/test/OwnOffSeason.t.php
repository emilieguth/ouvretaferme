<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Une cotation hors saison reste dans les relevés de la structure qui y a un prix en cours
 * (`ReferenceLib::getByDate()`, paramètre `$quotationsOwned`).
 *
 * La saisie est ouverte toute l'année (`QuotationSetting::SEASON_FILTER`), la publication
 * suit la saison. Signalé le 19/09/2026 : une fève renseignée en septembre n'apparaissait ni
 * dans le comparateur ni sous « Mes prix », alors que 183 prix de fève étaient en cours et
 * qu'aucun arrêté ne la publiait, sa saison allant d'avril à juillet.
 *
 * Un arrêté daté du 1ᵉʳ janvier 2000 ne publie rien : aucune cotation n'y est retenue au titre
 * de la publication nationale, seule la saison et le prix propre décident.
 *
 * La cotation est une cotation de base hors saison en janvier, posée dans la transaction quand la base
 * n'en porte aucune (`QuotationBaseFixture`).
 *
 * Lancement : dev/test package=quotation file=OwnOffSeason
 */
class OwnOffSeasonTest extends \dev\TransactionTest {

	use QuotationBaseFixture;

	private const DATE = '2000-01-01';

	protected function getTransactionModel(): \ModuleModel {
		return Quotation::model();
	}

	private function getQuotationOffSeason(): Quotation {

		return $this->getQuotationBaseActive(fn(Quotation $eQuotation) => (
			(array)$eQuotation['seasonMonths'] !== [] and
			in_array(1, (array)$eQuotation['seasonMonths'], TRUE) === FALSE
		), [4, 5, 6, 7]);

	}

	public function testOwnPriceKeepsOffSeasonQuotation(): void {

		$eQuotation = $this->getQuotationOffSeason();

		$cQuotation = ResultLib::getByDate(self::DATE);
		$this->assertFalse($cQuotation->offsetExists($eQuotation['id']), 'hors saison et sans prix propre, la cotation ne figure pas');

		$cQuotation = ResultLib::getByDate(self::DATE, [], [$eQuotation['id']]);
		$this->assertTrue($cQuotation->offsetExists($eQuotation['id']), 'hors saison avec un prix propre, la cotation figure');

		ResultLib::addTableData($cQuotation, self::DATE);
		$this->assertTrue($cQuotation[$eQuotation['id']]['offSeason'], 'elle figure comme hors saison, dans le repli du tableau');
		$this->assertEquals(NULL, $cQuotation[$eQuotation['id']]['resultPrivate'], 'et sans prix publié');

	}

}
?>
