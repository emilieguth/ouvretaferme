<?php
namespace asset;

/**
 * L'affectation d'une immobilisation à l'activité annexe (bout 5 du chantier multi-activités) : ce qui
 * s'écrit, ce qui se refuse, ce que l'ouverture d'un exercice recopie, et ce que la suppression d'une fiche
 * ou d'un exercice emporte.
 *
 * Le décor se monte sur F1 dans la transaction de la méthode, par celui des éditions du micro : l'exercice
 * 2026 de F1 est ouvert, 2025 est clos, et 2027 suit 2026. Chaque cas fait de 2026 l'exercice d'une EARL au
 * réel qui déclare une activité annexe, et y range un sous-compte que le plan de F1 n'a pas : une catégorie
 * ne se propose que si un compte y est rangé.
 *
 * Lancement : dev/test package=asset file=Ancillary
 */
class AncillaryTest extends \journal\MicroBookFixtureTest {

	const YEAR = 2026;
	const DESCRIPTION = 'Écriture du décor des affectations à l\'activité annexe';

	const CLASS_SALES = '70795';
	const CLASS_FURNISHED_CLASSIFIED = '70796';

	/**
	 * Une affectation par fiche et par exercice (B5-2) : une seconde saisie remplace la première, et
	 * « Non, activité agricole » retire la ligne en laissant l'élément sans id (B5-3).
	 */
	public function testASecondChoiceReplacesTheFirst(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		$eAsset = $this->createAsset($eFinancialYear);

		$this->assertTrue($this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '30')->notEmpty(), 'la fiche est affectée');

		$eAncillary = AncillaryLib::getByAsset($eAsset, $eFinancialYear);
		$this->assertEquals([\account\Account::COMMERCIAL_SALES, 30.0], [$eAncillary['incomeCategory'], $eAncillary['partPercent']], 'à la catégorie et à la part saisies');

		$this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '50');

		$this->assertEquals(1, Ancillary::model()->whereAsset($eAsset)->count(), 'une seule ligne pour l\'exercice');
		$this->assertEquals(50.0, AncillaryLib::getByAsset($eAsset, $eFinancialYear)['partPercent'], 'la seconde saisie a remplacé la première');

		$eAncillary = $this->affect($eAsset, $eFinancialYear, NULL, NULL);

		$this->assertFalse($eAncillary->offsetExists('id'), '« Non » laisse l\'élément sans id, et la page affiche le retrait');
		$this->assertTrue(AncillaryLib::getByAsset($eAsset, $eFinancialYear)->empty(), 'la fiche revient à l\'activité agricole');

	}

	/**
	 * La catégorie doit avoir un compte rangé sur l'exercice, et la part tenir entre ses bornes. Une
	 * catégorie que la fiche porte déjà reste proposée quand ses comptes ont disparu, marquée comme plus déclarée (CL-07).
	 */
	public function testTheCategoryMustBeDeclared(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		$eAsset = $this->createAsset($eFinancialYear);

		$this->assertEquals([\account\Account::COMMERCIAL_SALES => FALSE], AncillaryLib::getCategories($eFinancialYear, new Ancillary()), 'seule la catégorie rangée est proposée');

		$this->assertEquals(['Ancillary::incomeCategory.declared'], $this->getErrors($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SERVICES, '30'), 'une catégorie sans compte rangé est refusée');
		$this->assertEquals(['Ancillary::partPercent.check'], $this->getErrors($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '0'), 'une part nulle est refusée');
		$this->assertEquals(['Ancillary::partPercent.check'], $this->getErrors($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '100.01'), 'une part de plus de 100 % est refusée');
		$this->assertEquals([], $this->getErrors($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '100'), '100 % est admis');

		$this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '30');

		// Sans build() : le rangement d'un compte se retire au formulaire du plan, que le bout 1 éprouve ; le
		// décor ne veut que l'état d'une catégorie qui n'a plus de compte
		\account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass(self::CLASS_SALES)
			->update(['incomeCategory' => NULL]);

		$this->forget();

		$eAncillaryExisting = AncillaryLib::getByAsset($eAsset, $eFinancialYear);

		$this->assertEquals([\account\Account::COMMERCIAL_SALES => TRUE], AncillaryLib::getCategories($eFinancialYear, $eAncillaryExisting), 'la catégorie de la fiche reste proposée, marquée comme plus déclarée');
		$this->assertEquals([], AncillaryLib::getCategories($eFinancialYear, new Ancillary()), 'et une autre fiche ne la voit plus');
		$this->assertEquals([], $this->getErrors($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '40'), 'enregistrer sans y toucher garde la catégorie');

		$panel = new AncillaryUi()->create($this->eStructure, $eAsset, $this->getCreateElement($eAsset, $eFinancialYear), AncillaryLib::getCategories($eFinancialYear, $eAncillaryExisting));
		$this->assertTrue($panel->body !== '', 'le panneau se rend');

	}

	/** Le mobilier de chambres d'hôtes s'affecte à leur catégorie, que l'immobilisation enregistre telle quelle. */
	public function testTheFurnishedClassifiedCategoryIsRecorded(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		$this->createAccount(self::CLASS_FURNISHED_CLASSIFIED, $eFinancialYear, \account\Account::COMMERCIAL_FURNISHED_CLASSIFIED);
		$eAsset = $this->createAsset($eFinancialYear);

		$this->assertEquals([], $this->getErrors($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_FURNISHED_CLASSIFIED, '60'), 'la catégorie est admise');

		$this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_FURNISHED_CLASSIFIED, '60');
		$this->forget();

		$this->assertEquals(\account\Account::COMMERCIAL_FURNISHED_CLASSIFIED, AncillaryLib::getByAsset($eAsset, $eFinancialYear)['incomeCategory'], 'et enregistrée');

	}

	/**
	 * Le geste s'écrit sur un exercice ouvert, dans la population du résultat de l'activité annexe, pour une
	 * fiche qui dote sur l'exercice (B5-5, B5-10). Une requête directe hors de ce cadre est refusée.
	 */
	public function testWhoCanBeAffected(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		$eAsset = $this->createAsset($eFinancialYear);

		$this->assertTrue($this->getCreateElement($eAsset, $eFinancialYear)->acceptCreate(), 'exercice ouvert, dans la population : accepté');

		$this->assertFalse($this->getCreateElement($eAsset, $this->financialYearByYear('2025'))->acceptCreate(), 'un exercice clos est figé');

		$this->setAncillaryActivity(FALSE);
		$this->assertFalse($this->getCreateElement($eAsset, $this->getFinancialYear())->acceptCreate(), 'sans activité annexe déclarée : refusé');
		$this->setAncillaryActivity(TRUE);

		// Sans build() : la sortie d'une fiche passe par la cession, dont le décor ne veut que la date
		Asset::model()->update($eAsset, ['endedDate' => '2025-12-31']);

		$this->assertFalse($this->getCreateElement(AssetLib::getById($eAsset['id']), $this->getFinancialYear())->acceptCreate(), 'une fiche sortie avant l\'exercice n\'y dote plus');

		// Sans build() : même raison, une cession en cours d'exercice cette fois
		Asset::model()->update($eAsset, ['endedDate' => '2026-06-30']);

		$this->assertTrue($this->getCreateElement(AssetLib::getById($eAsset['id']), $this->getFinancialYear())->acceptCreate(), 'une fiche cédée en cours d\'exercice dote jusqu\'à sa cession (CL-04)');

		// Sans build() : le décor ne veut qu'une mise en service postérieure à l'exercice, sans refaire le plan
		Asset::model()->update($eAsset, ['startDate' => '2027-01-01', 'endedDate' => NULL]);

		$this->assertFalse($this->getCreateElement(AssetLib::getById($eAsset['id']), $this->getFinancialYear())->acceptCreate(), 'une fiche mise en service après l\'exercice n\'y dote pas encore');

	}

	/**
	 * L'ouverture d'un exercice recopie les affectations du précédent (B5-4, CL-06), sans structure connectée
	 * puisque l'import et la reprise ouvrent leurs exercices en ligne de commande (condition C2 de
	 * l'architecte). L'auteur reste celui de l'affectation d'origine, et une fiche sortie avant le nouvel
	 * exercice n'est pas recopiée.
	 */
	public function testTheNextExerciseCopiesTheAffectations(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearNext = $this->financialYearByYear('2027');

		$eAsset = $this->createAsset($eFinancialYear);
		$eAssetEnded = $this->createAsset($eFinancialYear);

		$this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '30');
		$this->affect($eAssetEnded, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '60');

		// Sans build() : la sortie d'une fiche passe par la cession, dont le décor ne veut que la date
		Asset::model()->update($eAssetEnded, ['endedDate' => '2026-06-30']);

		$eStructure = \structure\Structure::getConnected();
		\structure\Structure::resetConnected();

		try {
			AncillaryLib::duplicateForFinancialYear($eFinancialYearNext);
		} finally {
			\structure\Structure::setConnected($eStructure);
		}

		$eAncillary = AncillaryLib::getByAsset($eAsset, $eFinancialYearNext);

		$this->assertTrue($eAncillary->notEmpty(), 'l\'affectation est recopiée');
		$this->assertEquals([\account\Account::COMMERCIAL_SALES, 30.0], [$eAncillary['incomeCategory'], $eAncillary['partPercent']], 'avec sa catégorie et sa part');
		$this->assertEquals(AncillaryLib::getByAsset($eAsset, $eFinancialYear)['createdBy']['id'], $eAncillary['createdBy']['id'], 'et son auteur d\'origine');
		$this->assertTrue(AncillaryLib::getByAsset($eAssetEnded, $eFinancialYearNext)->empty(), 'la fiche sortie en 2026 ne l\'est pas');
		$this->assertTrue(AncillaryLib::getByAsset($eAssetEnded, $eFinancialYear)->notEmpty(), 'et garde sa part sur 2026');

		$eFinancialYearPrevious = $this->financialYearByYear('2025');

		AncillaryLib::duplicateForFinancialYear($eFinancialYearPrevious);
		$this->assertEquals(0, Ancillary::model()->whereFinancialYear($eFinancialYearPrevious)->count(), 'sans affectation sur l\'exercice précédent, rien n\'est recopié');

	}

	/**
	 * Une cession partielle : la part cédée garde son affectation, puisqu'elle dote jusqu'à la cession
	 * (CL-04), et la part conservée reçoit la même sur l'exercice ouvert, avec l'auteur d'origine.
	 */
	public function testAPartialDisposalCopiesTheAffectationToTheKeptAsset(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		[$eAsset, $eAssetKept] = $this->disposePartially($eFinancialYear);

		$this->assertTrue($eAssetKept->notEmpty(), 'la cession partielle crée la part conservée');

		$eAncillaryKept = AncillaryLib::getByAsset($eAssetKept, $eFinancialYear);

		$this->assertTrue($eAncillaryKept->notEmpty(), 'la part conservée est affectée sur l\'exercice ouvert');
		$this->assertEquals([\account\Account::COMMERCIAL_SALES, 30.0], [$eAncillaryKept['incomeCategory'], $eAncillaryKept['partPercent']], 'avec la même catégorie et la même part');
		$this->assertEquals($this->getUser()['id'], $eAncillaryKept['createdBy']['id'], 'et le même auteur');
		$this->assertTrue(AncillaryLib::getByAsset($eAsset, $eFinancialYear)->notEmpty(), 'la part cédée garde la sienne');

		// La dotation de la période, telle que le compte de résultat l'ajoute sur un exercice ouvert, en 30/360 :
		// part cédée, 180 / 5 ans = 36 €/an, sur 179 jours jusqu'au 30 juin, 36 × 179 / 360 = 17,90 ;
		// part conservée, 420 / 5 ans = 84 €/an : son plan part de la cession, 84 × 181 / 360 = 42,23, et la
		// période d'avant, enregistrée au nom du bien entier, lui revient, 84 × 179 / 360 = 41,77 ; 84 € sur
		// l'année ; à 30 %, 5,37 + 25,20 = 30,57
		$result = \overview\AncillaryResultLib::getResult($this->getFinancialYear());

		$this->assertEquals([17.9, 84.0], array_column($result['assets'], 'amortization'), 'la part cédée jusqu\'à la cession, la part conservée sur son plan');
		$this->assertEquals([5.37, 25.2], array_column($result['assets'], 'amount'), 'à 30 %, fiche par fiche');
		$this->assertEquals(30.57, $result['assetsTotal'], 'sans compter deux fois le bien scindé');

	}

	/**
	 * La même cession partielle, l'exercice clos : la dotation enregistrée sur la fiche cédée est celle du bien
	 * entier, et se ramène à la part sortie comme dans le registre.
	 */
	public function testAPartialDisposalOnAClosedExerciseReadsTheDisposedShare(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		[$eAsset, $eAssetKept] = $this->disposePartially($eFinancialYear);

		$this->assertEquals([59.67], Amortization::model()->whereAsset($eAsset)->whereFinancialYear($eFinancialYear)->getColumn('amount'), 'la cession enregistre la dotation du bien entier, 120 × 179 / 360');

		// Sans build() : une dotation ne s'enregistre qu'à la clôture, que le décor ne joue pas ; il ne veut que
		// la ligne qu'elle laisserait sur la part conservée, son plan depuis la cession, 84 × 181 / 360 = 42,23
		$eAmortization = new Amortization([
			'asset' => $eAssetKept,
			'financialYear' => $eFinancialYear,
			'type' => Amortization::ECONOMIC,
			'amount' => 42.23,
			'date' => $eFinancialYear['endDate'],
		]);

		Amortization::model()->insert($eAmortization);

		// La clôture passe d'ordinaire par ClosingLib, qui écrit les à-nouveaux : le décor ne veut que l'état clos
		$this->updateFinancialYear($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2027-01-15']);

		$result = \overview\AncillaryResultLib::getResult($this->getFinancialYear());

		// 59,67 × 180 / 600 = 17,90 sur la part cédée ; 42,23 + 59,67 × 420 / 600 = 84 sur la part conservée ;
		// à 30 %, 5,37 + 25,20 = 30,57, comme sur l'exercice ouvert
		$this->assertFalse($result['isProvisional'], 'exercice clos');
		$this->assertEquals([17.9, 84.0], array_column($result['assets'], 'amortization'), 'la dotation du bien entier ramenée à la part sortie');
		$this->assertEquals(30.57, $result['assetsTotal'], 'la même part que sur l\'exercice ouvert');

	}

	/**
	 * Le registre de la part conservée, une fois sa clôture écrite par le produit (`amortize()`) : sa dotation de
	 * l'exercice est son année entière, 41,77 avant la cession et 42,23 après, soit 84, et l'antérieur ne prend pas
	 * de part de l'exercice. Avec la ligne de clôture sur le plan théorique, la part d'avant la cession tombait à
	 * 42,23 × 179 / 360 = 21,00 : 63,23 en dotation, 20,77 de trop dans l'antérieur.
	 */
	public function testTheKeptAssetRegisterAfterItsClosing(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		[, $eAssetKept] = $this->disposePartially($eFinancialYear);

		AmortizationLib::amortize($eFinancialYear, AssetLib::getById($eAssetKept['id']), endDate: NULL, eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), simulate: FALSE);

		$eAssetKept = AssetLib::getById($eAssetKept['id']);

		$this->assertEquals([42.23], $eAssetKept['cAmortization']->find(fn($e) => $e['type'] === Amortization::ECONOMIC)->getColumn('amount'), 'la clôture écrit le plan depuis la cession');

		$economic = AmortizationLib::getRegisterRow($eAssetKept, $eFinancialYear)['economic'];

		$this->assertEquals(
			// Née dans l'exercice de mise en service, la part conservée n'a aucun antérieur : son cumul repris, 41,77,
			// appartient tout entier à l'exercice
			[41.77, 84.0, 0.0, 84.0],
			[(float)$eAssetKept['economicAmortization'], $economic['currentFinancialYearAmortization'], $economic['startFinancialYearValue'], $economic['endFinancialYearValue']],
			'dotation de l\'année entière, antérieur sans la part de l\'exercice, fin inchangée'
		);

	}

	/** Une affectation part avec sa fiche et avec son exercice (condition C1 de l'architecte). */
	public function testDeletionsCarryTheAffectation(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearNext = $this->financialYearByYear('2027');

		$eAsset = $this->createAsset($eFinancialYear);
		$this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '30');

		AssetLib::delete(AssetLib::getById($eAsset['id']));
		$this->assertEquals(0, Ancillary::model()->whereAsset($eAsset)->count(), 'la suppression de la fiche emporte son affectation');

		$eAsset = $this->createAsset($eFinancialYear);
		$this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '30');

		AssetLib::deleteByIds([$eAsset['id']]);
		$this->assertEquals(0, Ancillary::model()->whereAsset($eAsset)->count(), 'la suppression en masse aussi');

		$eAsset = $this->createAsset($eFinancialYear);
		$this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '30');
		AncillaryLib::duplicateForFinancialYear($eFinancialYearNext);

		$this->assertEquals(1, Ancillary::model()->whereFinancialYear($eFinancialYearNext)->count(), 'l\'exercice 2027 porte l\'affectation recopiée');

		\financialYear\FinancialYearLib::delete($eFinancialYearNext);
		$this->forget();

		$this->assertEquals(0, Ancillary::model()->whereFinancialYear($eFinancialYearNext)->count(), 'la suppression de l\'exercice emporte ses affectations');
		$this->assertEquals(1, Ancillary::model()->whereFinancialYear($eFinancialYear)->count(), 'et laisse celles des autres');

	}

	/** Comme la page : « Non » arrive sans catégorie et ne construit rien, sinon la saisie passe par `build()`. */
	private function affect(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, ?string $incomeCategory, ?string $partPercent): Ancillary {

		$eAncillary = $this->getCreateElement($eAsset, $eFinancialYear);

		if($incomeCategory !== NULL) {

			$fw = new \FailWatch();

			$eAncillary->build(AncillaryLib::getPropertiesCreate(), ['incomeCategory' => $incomeCategory, 'partPercent' => $partPercent]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('affectation du décor refusée : '.json_encode($fw->get())));

		}

		$eAncillary['createdBy'] = $this->getUser();

		AncillaryLib::create($eAncillary);

		return $eAncillary;

	}

	/** Les fails que lèverait la saisie, sans rien écrire. */
	private function getErrors(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $incomeCategory, string $partPercent): array {

		$fw = new \FailWatch();

		$this->getCreateElement($eAsset, $eFinancialYear)->build(AncillaryLib::getPropertiesCreate(), ['incomeCategory' => $incomeCategory, 'partPercent' => $partPercent]);

		return array_map(fn(array $fail) => $fail[1], $fw->get());

	}

	/** L'élément que la page construit avant la saisie (`getCreateElement`). */
	private function getCreateElement(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): Ancillary {

		return new Ancillary([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'incomeCategory' => NULL,
			'partPercent' => NULL,
		]);

	}

	/**
	 * Une fiche de 600 € sur cinq ans, affectée à 30 %, dont 180 € sont vendus au 30 juin : rend la fiche cédée
	 * et la part conservée.
	 *
	 * @return array{Asset, Asset}
	 */
	private function disposePartially(\financialYear\FinancialYear $eFinancialYear): array {

		$eAsset = $this->createAsset($eFinancialYear);

		$this->affect($eAsset, $eFinancialYear, \account\Account::COMMERCIAL_SALES, '30');

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 180.0, [
			'disposalReason' => Asset::SALE,
			'endedDate' => '2026-06-30',
			'amountSold' => 100.0,
		], simulate: FALSE);

		$eAssetKept = Asset::model()
			->select(['id'])
			->whereSplitFrom($eAsset)
			->get();

		return [$eAsset, $eAssetKept];

	}

	private function createAsset(\financialYear\FinancialYear $eFinancialYear): Asset {

		return AssetFixtureTest::asset($eFinancialYear, ['value' => 600.0]);

	}

	private function getUser(): \user\User {

		return AssetFixtureTest::getUserByStructure($this->eStructure);

	}

	private function requireUser(): bool {

		return $this->assertTrue($this->getUser()->notEmpty(), 'la structure '.static::STRUCTURE.' a un membre, auteur des fiches posées');

	}

	/** Une EARL au réel imposée à l'impôt sur le revenu, qui déclare une activité annexe et y range un compte. */
	private function setCompany(): void {

		$this->setAncillaryActivity(TRUE);

		$this->updateFinancialYear($this->getFinancialYear(), [
			'legalCategory' => 6598,
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

		$this->createAccount(self::CLASS_SALES, $this->getFinancialYear(), \account\Account::COMMERCIAL_SALES);

	}

	private function getFinancialYear(): \financialYear\FinancialYear {

		return $this->financialYearByYear((string)self::YEAR);

	}

}
?>
