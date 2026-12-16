<?php
namespace asset;

/**
 * L'entrée d'import dans l'en-tête du registre des immobilisations.
 *
 * La page d'import renvoie au registre quand l'exercice sélectionné n'accepte pas l'ajout
 * (asset/page/csv.p.php) : une entrée proposée sur un exercice clos menait à un écran qui
 * n'aboutissait pas. Ce fichier prouve le rendu de l'en-tête et celui du registre vide
 * (AmortizationUi::getRegisterEmpty()) ; le renvoi de la page ne s'atteint pas d'un test et se
 * vérifie dans le navigateur.
 *
 * Lancement : dev/test package=asset file=HeaderImport
 */
class HeaderImportTest extends \account\AccountingTest {

	/** L'en-tête ne rend ses actions qu'à qui gère la comptabilité, et il n'y a personne de connecté en CLI. */
	public function setUp(): void {

		parent::setUp();

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		if($eMember->empty()) {
			throw new \Exception('Aucun administrateur en poste sur la structure #'.static::STRUCTURE);
		}

		\user\ConnectionLib::setOnline($eMember['user']);

	}

	/** L'en-tête du registre, sur une copie du dernier exercice portée au statut demandé. */
	private function render(string $status, int $nAsset): string {

		$eStructure = \structure\StructureLib::getById(\structure\Structure::getConnected()['id']);

		$eFinancialYear = clone \financialYear\FinancialYearLib::getLastFinancialYear();
		$eFinancialYear['status'] = $status;

		$eStructure['eFinancialYear'] = $eFinancialYear;
		$eFinancialYear['hasProjection'] = AmortizationLib::hasProjection($eFinancialYear);

		// Les droits se calculent comme dans la page du registre (`asset/page/amortization.p.php`)
		$canCreate = (new Asset()->canCreate() and $eFinancialYear->acceptUpdate());
		$create = ($canCreate and $nAsset > 0);
		$import = ($canCreate and $eFinancialYear->acceptAdd());

		return new HeaderUi()->getTitle($eStructure, 'assets', new \financialYear\Document(), $create, $import, $nAsset);

	}

	public function testOpenFinancialYearOffersImport(): void {

		$h = $this->render(\financialYear\FinancialYear::OPEN, 0);

		$this->assertEquals(0, mb_substr_count($h, '/asset/csv'), 'registre vide : l\'en-tête laisse l\'import à la bande');
		$this->assertEquals(0, mb_substr_count($h, '/asset/:create'), 'et la création aussi');

		$h = $this->render(\financialYear\FinancialYear::OPEN, 2);

		$this->assertEquals(1, mb_substr_count($h, '/asset/csv'), 'registre de deux fiches : le raccourci d\'import est dans la barre');
		$this->assertEquals(1, mb_substr_count($h, '/asset/:create'), 'à côté de la création');

	}

	public function testRegisterEmptyCarriesTheGestures(): void {

		$eStructure = \structure\StructureLib::getById(\structure\Structure::getConnected()['id']);
		// L'écran lit la tenue de l'année sur la structure, où StructureLib::load() la pose pour une page.
		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$h = new AmortizationUi()->getRegisterEmpty($eStructure, TRUE, TRUE);

		$this->assertEquals(1, mb_substr_count($h, '/asset/csv'), 'registre vide et droit de créer : l\'import est proposé');

		$h = new AmortizationUi()->getRegisterEmpty($eStructure, TRUE, FALSE);

		$this->assertEquals(0, mb_substr_count($h, '/asset/csv'), 'exercice clos : pas d\'import');
		$this->assertEquals(1, mb_substr_count($h, '/asset/:create'), 'la création reste proposée');

		$h = new AmortizationUi()->getRegisterEmpty($eStructure, FALSE, FALSE);

		$this->assertEquals(0, mb_substr_count($h, '/asset/:create'), 'sans droit de créer : pas de création');

	}

	/** Le renvoi vers les écritures sans fiche ouvre le livre-journal sur le filtre que la page lit. */
	public function testOperationMissingAssetLinksToTheFilter(): void {

		$eStructure = \structure\StructureLib::getById(\structure\Structure::getConnected()['id']);

		// La page pose l'exercice affiché sur la structure ; le filtre needsAsset est celui de la comptabilité complète
		$eStructure['eFinancialYear'] = new \financialYear\FinancialYear(['accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);

		$hMissing = new AmortizationUi()->getOperationMissingAsset($eStructure, 2);

		$this->assertTrue(str_contains($hMissing, 'needsAsset=1'), 'le livre-journal s\'ouvre filtré sur needsAsset');

	}

	public function testClosedFinancialYearHidesImport(): void {

		$h = $this->render(\financialYear\FinancialYear::CLOSE, 2);

		$this->assertEquals(0, mb_substr_count($h, '/asset/csv'), 'registre de deux fiches, exercice clos : pas de raccourci d\'import');
		$this->assertEquals(1, mb_substr_count($h, '/asset/:create'), 'la création reste proposée');

	}

}
?>
