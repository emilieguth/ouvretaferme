<?php
namespace journal;

/**
 * Rediriger vers le filtre « immobilisation sans fiche » seulement quand il sait retrouver l'écriture.
 *
 * Après une saisie, la page renvoie au livre journal avec needsAsset=1 pour que l'utilisateur crée
 * la fiche qui manque. Le filtre, lui, ne retient que les classes 2 et 13, hors amortissements et
 * immobilisations en cours, et hors écritures verrouillées (OperationLib::getWithoutAsset()).
 * Toute condition de redirection écrite séparément finit par en diverger : mesuré le 2026-09-08 sur
 * un achat au compte 60000000, que acceptAttachAsset() déclare rattachable au titre du rattrapage
 * « immobilisation passée en charge », et que le filtre ne peut pas contenir. L'écran affichait
 * « aucune écriture ne correspond » sur une modification qui venait de réussir.
 *
 * Le test porte donc sur l'accord des deux, pas sur une liste de comptes : ce que
 * containsWithoutAsset() annonce doit être exactement ce que le filtre affiche.
 *
 * Il fixe aussi le geste offert sur chaque écriture du filtre : créer la fiche au débit et pour une
 * subvention, seulement rattacher un avoir, sur un exercice ouvert comme sur un exercice clos.
 *
 * Lancement : dev/test package=journal file=NeedsAssetRedirect
 */
class NeedsAssetRedirectTest extends \account\AccountingTest {

	/** Un compte d'immobilisation, celui que le filtre retient. */
	const ACCOUNT_ASSET = '215';
	const LABEL_ASSET = '21540000';

	/** Un compte d'achat : rattachable à une fiche par rattrapage, jamais affiché par le filtre. */
	const ACCOUNT_BUY = '601';
	const LABEL_BUY = '60110000';

	/** Une immobilisation en cours : classe 2, mais explicitement écartée du filtre. */
	const ACCOUNT_IN_PROGRESS = '231';
	const LABEL_IN_PROGRESS = '23100000';

	/** Une subvention d'investissement : reçue au crédit, sa fiche naît là. */
	const LABEL_GRANT = '13100000';

	/** Une écriture d'immobilisation sans fiche : le cas pour lequel la redirection existe. */
	public function testAssetOperationIsAnnouncedAndFound(): void {

		$cOperation = $this->createOperation(self::ACCOUNT_ASSET, self::LABEL_ASSET);

		$this->assertEquals(TRUE, OperationLib::containsWithoutAsset($cOperation), 'la redirection annonce le filtre');
		$this->assertEquals(TRUE, $this->isFiltered($cOperation), 'et le filtre la contient');

	}

	/**
	 * Le cas du 2026-09-08 : l'achat que acceptAttachAsset() accepte au titre du rattrapage.
	 * Sans l'accord des deux, la modification redirigeait sur un filtre vide.
	 */
	public function testBuyOperationIsNeitherAnnouncedNorFound(): void {

		$cOperation = $this->createOperation(self::ACCOUNT_BUY, self::LABEL_BUY);

		$this->assertEquals(TRUE, $cOperation->first()->acceptAttachAsset(), 'un achat reste rattachable à une fiche');
		$this->assertEquals(FALSE, OperationLib::containsWithoutAsset($cOperation), 'mais la redirection ne l\'annonce pas');
		$this->assertEquals(FALSE, $this->isFiltered($cOperation), 'puisque le filtre ne la contient pas');

	}

	/** Une immobilisation en cours n'attend pas de fiche : les deux doivent la taire. */
	public function testInProgressOperationIsNeitherAnnouncedNorFound(): void {

		$cOperation = $this->createOperation(self::ACCOUNT_IN_PROGRESS, self::LABEL_IN_PROGRESS);

		$this->assertEquals(FALSE, OperationLib::containsWithoutAsset($cOperation), 'la redirection se tait');
		$this->assertEquals(FALSE, $this->isFiltered($cOperation), 'et le filtre aussi');

	}

	/** Le contrôle sait échouer : une écriture d'immobilisation existe bien dans l'exercice testé. */
	public function testTheFilterIsNotEmptyByAccident(): void {

		$cOperation = $this->createOperation(self::ACCOUNT_ASSET, self::LABEL_ASSET);

		$cOperationWithoutAsset = OperationLib::getWithoutAsset($this->eFinancialYear());

		$this->assertEquals(TRUE, $cOperationWithoutAsset->count() > 0, 'le filtre rend quelque chose');
		$this->assertEquals(FALSE, OperationLib::containsWithoutAsset(new \Collection()), 'et un groupe vide n\'annonce rien');

	}

	/**
	 * Un avoir d'immobilisation ne fait pas naître de fiche : il baisse la valeur de celle qui existe déjà,
	 * en s'y rattachant. Créer depuis lui ferait naître une fiche d'un montant positif pris en valeur absolue.
	 */
	public function testAssetCreditOnlyAttaches(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$eFinancialYear = $this->eFinancialYear();
			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eOperation = $this->createLine($eFinancialYear, self::LABEL_ASSET, Operation::CREDIT);

			$this->assertEquals(FALSE, $eOperation->acceptCreateAsset(), $accountingMode.' : un avoir ne crée pas de fiche');
			$this->assertEquals(TRUE, $eOperation->acceptAttachAsset(), $accountingMode.' : il se rattache à la fiche existante');

		});

	}

	/** Le contrôle du précédent sait passer : au débit, l'écriture d'immobilisation porte l'acquisition. */
	public function testAssetDebitCreates(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$eFinancialYear = $this->eFinancialYear();
			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eOperation = $this->createLine($eFinancialYear, self::LABEL_ASSET, Operation::DEBIT);

			$this->assertEquals(TRUE, $eOperation->acceptCreateAsset(), $accountingMode.' : une acquisition crée sa fiche');

		});

	}

	/**
	 * La subvention d'investissement se reçoit au crédit, et sa fiche naît là. En recettes-dépenses,
	 * aucune subvention ne se rattache à une fiche (acceptAssetLink()) : le refus vient alors du régime.
	 */
	public function testGrantCreditCreates(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$eFinancialYear = $this->eFinancialYear();
			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eOperation = $this->createLine($eFinancialYear, self::LABEL_GRANT, Operation::CREDIT);

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => TRUE,
				\financialYear\FinancialYear::CASH_RECEIPTS => FALSE,
			};

			$this->assertEquals($expected, $eOperation->acceptCreateAsset(), $accountingMode.' : une subvention reçue au crédit');

		});

	}

	/**
	 * Une structure qui découvre l'année suivante un bien acheté sans fiche le rattrape depuis l'écriture
	 * de l'exercice clos : ni la création ni le rattachement ne regardent la clôture. Mesuré le 2026-10-22
	 * sur le parc de dev, neuf rattachements posés ainsi après la clôture (sur deux structures).
	 */
	public function testClosedFinancialYearStillCreatesAndAttaches(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$eFinancialYear = $this->findFinancialYearByYear('2025');

			$this->assertEquals(TRUE, $eFinancialYear->isClosed(), 'l\'exercice testé est clos');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eOperation = $this->createLine($eFinancialYear, self::LABEL_ASSET, Operation::DEBIT);

			$this->assertEquals(TRUE, $eOperation->acceptCreateAsset(), $accountingMode.' : la fiche se crée depuis un exercice clos');
			$this->assertEquals(TRUE, $eOperation->acceptAttachAsset(), $accountingMode.' : et l\'écriture s\'y rattache');

		});

	}

	/**
	 * Ce que le livre journal affiche réellement sous needsAsset=1, interrogé par le même chemin que
	 * l'écran : applySearch(), et non une requête réécrite pour le test.
	 */
	private function isFiltered(\Collection $cOperation): bool {

		$search = new \Search([
			'financialYear' => $this->eFinancialYear(),
			'needsAsset' => 1
		]);

		$operationIds = OperationLib::applySearch($search)
			->select(['id'])
			->getCollection()
			->getIds();

		return $cOperation->contains(fn($eOperation) => in_array($eOperation['id'], $operationIds));

	}

	private function eFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	/** Une écriture posée par le chemin du formulaire, celui qui mène aux redirections testées. */
	private function createOperation(string $accountNumber, string $accountLabel): \Collection {

		$eFinancialYear = $this->eFinancialYear();

		if(\account\AccountLib::askByClass($accountNumber, $eFinancialYear)->empty()) {
			throw new \Exception('Compte '.$accountNumber.' absent du plan de la structure de référence #'.static::STRUCTURE);
		}

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => $accountNumber],
			'accountLabel' => [0 => $accountLabel],
			'description' => [0 => 'TEST redirection needsAsset'],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 100.00],
			'vatRate' => [0 => 0.0],
			'vatValue' => [0 => 0.0],
		]);

		if($cOperation->empty()) {
			throw new \Exception('La saisie de référence a échoué sur le compte '.$accountNumber);
		}

		return OperationLib::getByHash($cOperation->first()['hash']);

	}

	/**
	 * Une écriture seule, au sens voulu et sur l'exercice voulu, relue comme l'écran la lit.
	 *
	 * Sans build() ni OperationLib::create() : tous deux refusent l'exercice clos que le test éprouve, alors que
	 * l'écriture testée est celle qu'on y a saisie avant la clôture. createCollection() est le chemin des
	 * générateurs et des imports, qui ne repose pas l'état de l'exercice ; il garde le contrôle de la date.
	 */
	private function createLine(\financialYear\FinancialYear $eFinancialYear, string $accountLabel, string $type): Operation {

		$eOperation = new Operation([
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => mb_substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD),
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'TEST sens de la création de fiche',
			'type' => $type,
			'amount' => 100.0,
		]);

		OperationLib::createCollection(new \Collection([$eOperation]));

		return OperationLib::getByHash($eOperation['hash'])->first();

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuse de changer la tenue d'un exercice qui porte des écritures, ou qui est clos
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		// Sans ConfigurationLib : la TVA se pose ici pour la matrice des régimes, pas comme un choix de la structure
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
