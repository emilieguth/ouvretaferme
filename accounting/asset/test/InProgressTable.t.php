<?php
namespace asset;

/**
 * Le tableau des immobilisations en cours, onglet du registre.
 *
 * Elles ne s'amortissent pas, mais elles figurent au bilan en 23x : ce tableau est ce à quoi le
 * solde de ces comptes se compare. Il n'était qu'une liste plate — ni date, ni sous-total, ni
 * total — et il fallait additionner à la main pour se rapprocher de la balance.
 *
 * Lancement : dev/test package=asset file=InProgressTable
 */
class InProgressTableTest extends AssetFixtureTest {

	private function line(string $accountLabel, string $description, float $value, ?string $acquisitionDate = '2025-03-31'): array {

		return [
			'id' => abs(crc32($description)),
			'accountLabel' => $accountLabel,
			'accountDescription' => 'Constructions en cours',
			'description' => $description,
			'acquisitionDate' => $acquisitionDate,
			'acquisitionValue' => $value,
			// La confirmation de suppression de la ligne lit les écritures liées et l'origine de la fiche,
			// le menu le droit de la supprimer, que la page pose
			'asset' => new Asset([
				'cOperationAsset' => new \Collection(),
				'assetInProgress' => new Asset(),
				'canDelete' => TRUE,
			]),
		];

	}

	/**
	 * Une immobilisation en cours posée comme l'onglet la lit : la page décide du lien « Supprimer » sur
	 * la fiche que `AssetLib::getInProgressByFinancialYear()` rend, et non sur l'élément construit ici.
	 */
	private function createInProgress(string $description): Asset {

		$eAsset = self::asset(\financialYear\FinancialYearLib::getCurrentOpenFinancialYear(), [
			'accountNumber' => '231',
			'accountLabel' => '23100000',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'description' => $description,
		]);

		return AssetLib::getInProgressByFinancialYear()->find(fn($e) => $e->is($eAsset))->first();

	}

	/**
	 * Le registre ne propose « Supprimer » sur une immobilisation en cours que si la fiche le permet,
	 * comme sa fiche : une dotation enregistrée la retient (`Asset::acceptUpdateAll()`).
	 */
	public function testDeleteFollowsTheAsset(): void {

		if($this->assertDecorPresent($this->getUser()->notEmpty(), 'un membre de la structure '.static::STRUCTURE.', auteur de la fiche') === FALSE) {
			return;
		}

		// Le droit de supprimer est celui de l'utilisateur connecté, qu'aucune session ne pose en ligne de commande
		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = $this->createInProgress('TEST en cours supprimable');

		$this->assertEquals(TRUE, $eAsset->assertDelete(), 'une immobilisation en cours sans dotation se supprime');

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		// Une dotation sur une immobilisation en cours ne vient d'aucun geste du produit : elle se pose ici
		// pour éprouver la garde, qui la refuse quelle que soit la fiche
		$eAmortization = new Amortization([
			'asset' => $eAsset,
			'amount' => 100.0,
			'type' => Amortization::ECONOMIC,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
		]);

		Amortization::model()->insert($eAmortization);

		$this->assertEquals(FALSE, $eAsset->assertDelete(), 'une dotation enregistrée la retient');

	}

	/**
	 * Le registre montre ses onglets dès qu'une immobilisation en cours existe, même sans immobilisation
	 * ni subvention : c'est ce compte qui le décide (page `amortization.p.php`).
	 */
	public function testCountInProgress(): void {

		if($this->assertDecorPresent($this->getUser()->notEmpty(), 'un membre de la structure '.static::STRUCTURE.', auteur de la fiche') === FALSE) {
			return;
		}

		$before = AssetLib::countInProgress();

		$this->createInProgress('TEST en cours comptée');

		$this->assertEquals($before + 1, AssetLib::countInProgress(), 'l\'immobilisation en cours est comptée');

	}

	private function render(array $lines): string {

		return new AmortizationUi()->getInProgressTable(\structure\Structure::getConnected(), $lines);

	}

	/**
	 * Le parc d'une structure, celui du dossier de cabinet qui a servi de référence :
	 * 574,67 € sur un compte, 1 196,03 € sur l'autre, 1 770,70 € en tout.
	 */
	public function testSubtotalsAndTotal(): void {

		$h = $this->render([
			$this->line('23100000', 'scierie bois du perigord', 120.00),
			$this->line('23100000', 'scierie bois du périgord', 229.90),
			$this->line('23100000', 'matos hangar', 224.77),
			$this->line('23100001', 'matos chambre chaude', 393.04),
			$this->line('23100001', 'matos chambre chaude 2', 633.98),
			$this->line('23100001', 'matos chambre chaude 3', 127.75),
			$this->line('23100001', 'matos chambre chaude 4', 41.26),
		]);

		$this->assertEquals(TRUE, str_contains($h, \util\TextUi::money(574.67)), 'le sous-total du premier compte');
		$this->assertEquals(TRUE, str_contains($h, \util\TextUi::money(1196.03)), 'celui du second');
		$this->assertEquals(TRUE, str_contains($h, \util\TextUi::money(1770.70)), 'et le total général');

	}

	/**
	 * L'attribut `post-id` ouvrait sans guillemet : la suppression postait un id illisible.
	 */
	public function testActionPostIdIsQuoted(): void {

		$h = $this->render([$this->line('23100000', 'matos hangar', 224.77)]);

		// L'ancien code écrivait `post-id=1"` : pas de guillemet ouvrant, un guillemet fermant orphelin.
		$this->assertEquals(1, preg_match('/post-id="[0-9]+"/', $h), 'l\'attribut est quoté des deux côtés');

	}

	/**
	 * Les chiffres de tête du document. Une immobilisation en cours n'a aucun amortissement, mais
	 * elle vaut sa valeur brute au bilan : elle ne déplace que la valeur nette, et c'est celle-là
	 * qu'un lecteur rapproche de l'actif.
	 */
	public function testInProgressMovesOnlyTheNetValue(): void {

		$asset = [
			'grossValueDiminution' => 0,
			'economic' => ['endFinancialYearValue' => 2067.33, 'currentFinancialYearAmortization' => 0.0],
			'netFinancialValue' => 21363.37,
		];

		$inProgress = [
			'grossValueDiminution' => 0,
			'economic' => ['endFinancialYearValue' => 0, 'currentFinancialYearAmortization' => 0],
			'netFinancialValue' => 1770.70,
		];

		$alone = AmortizationUi::getPdfFigures([$asset]);
		$together = AmortizationUi::getPdfFigures([$asset, $inProgress]);

		$this->assertEquals($alone[0][0], $together[0][0], 'le cumul d\'amortissement ne bouge pas');
		$this->assertEquals($alone[1][0], $together[1][0], 'la dotation non plus');

		$this->assertEquals(\util\TextUi::money(21363.37, precision: 0), $alone[2][0], 'la valeur nette sans les en-cours');
		$this->assertEquals(\util\TextUi::money(23134.07, precision: 0), $together[2][0], 'et avec, celle du bilan');

	}

	/**
	 * Une fiche sans date d'acquisition laisse la cellule vide plutôt que d'imprimer une date fausse.
	 */
	public function testUndatedLineLeavesTheCellEmpty(): void {

		$hDated = $this->render([$this->line('23100000', 'matos hangar', 224.77)]);
		$h = $this->render([$this->line('23100000', 'matos hangar', 224.77, NULL)]);

		$this->assertEquals(1, preg_match('#[0-9]{2}/[0-9]{2}/[0-9]{4}#', $hDated), 'une fiche datée imprime sa date');
		$this->assertEquals(0, preg_match('#[0-9]{2}/[0-9]{2}/[0-9]{4}#', $h), 'une fiche sans date n\'en imprime aucune');

	}

}
?>
