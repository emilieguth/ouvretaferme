<?php
namespace fees;

/**
 * Le brouillon, le dépôt et la réouverture de la déclaration des honoraires (`DeclarationLib`). En brouillon, les tables
 * ne gardent que les choix de la structure ; le dépôt écrit la seule photo de ce qui est déposé, que la réouverture
 * garde.
 *
 * Le décor pose son propre exercice, en 2031, où la structure F1 n'en a aucun.
 *
 * Lancement : dev/test package=fees file=Declaration
 */
class DeclarationTest extends \account\AccountingTest {

	const int YEAR = 2031;

	// Un SIREN fictif, qui passe la clé de contrôle (`\structure\Structure::checkSiren()`)
	const string SIREN = '000000018';

	/** Une somme versée ne se déclare pas en négatif, le schéma n'ayant pas de borne basse. */
	public function testNegativeAmountRefused(): void {

		foreach(['-0.01' => TRUE, '0' => FALSE, '1500.50' => FALSE, '' => FALSE] as $amountDeclared => $isRefused) {

			$fw = new \FailWatch();

			new Amount()->build(['computedGroup', 'nature', 'amountDeclared'], [
				'computedGroup' => Amount::H,
				'nature' => Amount::H,
				'amountDeclared' => (string)$amountDeclared,
			]);

			$this->assertEquals($isRefused, $fw->has('Amount::amountDeclared.negative'), 'montant « '.$amountDeclared.' », lu : '.json_encode($fw->get()));

		}

	}

	public function testDraftKeepsNoAmount(): void {

		$eThirdParty = $this->createBeneficiary('Avocat', 3000.00);

		DeclarationLib::updateDsn(self::YEAR, $eThirdParty, TRUE);

		$eDeclaration = DeclarationLib::getByYear(self::YEAR);

		$this->assertEquals(Declaration::DRAFT, $eDeclaration['status'], 'la déclaration naît au premier choix, en brouillon');
		$this->assertEquals(0, Amount::model()->count(), 'aucun montant gardé en brouillon sans choix de nature');
		$this->assertEquals(3000.00, BeneficiaryLib::getByYear(self::YEAR)['beneficiaries'][$eThirdParty['id']]['total'], 'le calcul fait foi');
		$this->assertTrue(BeneficiaryLib::getByYear(self::YEAR)['beneficiaries'][$eThirdParty['id']]['dsn'], 'le choix se lit avec le calcul');

	}

	public function testDeclareWritesTheSnapshot(): void {

		$eThirdParty = $this->createBeneficiary('Avocat', 3000.00, [
			'type' => \thirdParty\ThirdParty::NATURAL,
			'lastName' => 'DE LA FONTAINE-SAINT-MARTIN DU GARD',
			'firstNames' => 'Jean-Baptiste Marie Joseph',
			'legalCity' => 'SAINT-AMANT-TALLENDE-SUR-ALLIER',
		]);

		DeclarationLib::declare(self::YEAR);

		$eDeclaration = DeclarationLib::getByYear(self::YEAR);
		$snapshot = DeclarationLib::getSnapshot($eDeclaration);

		$this->assertEquals(Declaration::DECLARED, $eDeclaration['status'], 'déclarée');
		$this->assertEquals(FeesSetting::SNAPSHOT_VERSION, $snapshot['version'], 'la photo porte sa version');
		$this->assertEquals('DE LA FONTAINE-SAINT-MARTIN DU', $snapshot['beneficiaries'][0]['lastName'], 'le nom coupé à 30');
		$this->assertEquals('Jean-Baptiste Marie ', $snapshot['beneficiaries'][0]['firstNames'], 'les prénoms coupés à 20');
		$this->assertEquals('SAINT-AMANT-TALLENDE-SUR-A', $snapshot['beneficiaries'][0]['city'], 'la commune coupée à 26');
		$this->assertEquals([Amount::H => ['computed' => 3000.00, 'declared' => 3000.00]], $snapshot['beneficiaries'][0]['amounts'], 'le montant calculé et le montant déposé');

		// La fiche change après le dépôt : la photo ne bouge pas
		$eThirdParty['lastName'] = 'MARTIN';
		\thirdParty\ThirdPartyLib::update($eThirdParty, ['lastName']);

		$this->assertEquals('DE LA FONTAINE-SAINT-MARTIN DU', DeclarationLib::getSnapshot(DeclarationLib::getByYear(self::YEAR))['beneficiaries'][0]['lastName'], 'le relevé déposé se lit dans la photo');

	}

	public function testDeclareRefusedWithoutNature(): void {

		$eThirdParty = $this->createBeneficiary('Administrateur', 3000.00, account: '65300000');

		$fw = new \FailWatch();

		DeclarationLib::declare(self::YEAR);

		$this->assertTrue($fw->has('Declaration::nature.missing'), 'un 653 sans nature refuse le dépôt');
		$this->assertEquals(Declaration::DRAFT, DeclarationLib::getByYear(self::YEAR)['status'], 'la déclaration reste en brouillon');

		$fw = new \FailWatch();

		DeclarationLib::updateAmount(self::YEAR, $eThirdParty, new Amount(['computedGroup' => Amount::UNPROPOSED, 'nature' => Amount::JP]), 'nature');
		DeclarationLib::declare(self::YEAR);

		$this->assertTrue($fw->ok(), 'la nature choisie, le dépôt passe');
		$this->assertEquals([Amount::JP => ['computed' => 3000.00, 'declared' => 3000.00]], DeclarationLib::getSnapshot(DeclarationLib::getByYear(self::YEAR))['beneficiaries'][0]['amounts'], 'déposé en jetons de présence');

	}

	public function testOneAmountByComputedGroup(): void {

		$eThirdParty = $this->createBeneficiary('Administrateur', 3000.00, account: '65300000');

		DeclarationLib::updateAmount(self::YEAR, $eThirdParty, new Amount(['computedGroup' => Amount::UNPROPOSED, 'nature' => Amount::JP]), 'nature');

		$eBeneficiary = Beneficiary::model()->select(['id'])->get();

		try {
			// Hors AmountLib et hors build() : c'est la clé unique de la table que le cas éprouve
			$eAmount = new Amount(['beneficiary' => $eBeneficiary, 'computedGroup' => Amount::UNPROPOSED, 'nature' => Amount::AR, 'amountDeclared' => NULL]);
			Amount::model()->insert($eAmount);
			$this->assertTrue(FALSE, 'une seconde ligne du même groupe est refusée par la clé');
		} catch(\DuplicateException) {
			$this->assertTrue(TRUE, 'une seconde ligne du même groupe est refusée par la clé');
		}

		DeclarationLib::updateAmount(self::YEAR, $eThirdParty, new Amount(['computedGroup' => Amount::UNPROPOSED, 'nature' => Amount::AR]), 'nature');
		DeclarationLib::updateAmount(self::YEAR, $eThirdParty, new Amount(['computedGroup' => Amount::UNPROPOSED, 'amountDeclared' => 2500.00]), 'amountDeclared');

		$this->assertEquals([[Amount::AR, 2500.00]], Amount::model()->select(['nature', 'amountDeclared'])->getCollection()->makeArray(fn(Amount $eAmount) => [$eAmount['nature'], $eAmount['amountDeclared']]), 'le choix se remplace, une propriété à la fois');

		DeclarationLib::updateAmount(self::YEAR, $eThirdParty, new Amount(['computedGroup' => Amount::UNPROPOSED, 'nature' => Amount::JP]), 'nature');

		$this->assertEquals([[Amount::JP, 2500.00]], Amount::model()->select(['nature', 'amountDeclared'])->getCollection()->makeArray(fn(Amount $eAmount) => [$eAmount['nature'], $eAmount['amountDeclared']]), 'changer la nature garde le montant déclaré');

	}

	/** Un autre montant déposé garde le montant calculé à côté de lui dans la photo, que la vue déposée affiche dessous. */
	public function testSnapshotKeepsTheComputedAmount(): void {

		$eThirdParty = $this->createBeneficiary('Avocat', 3000.00);

		DeclarationLib::updateAmount(self::YEAR, $eThirdParty, new Amount(['computedGroup' => Amount::H, 'amountDeclared' => 2800.00]), 'amountDeclared');
		DeclarationLib::declare(self::YEAR);

		$snapshot = DeclarationLib::getSnapshot(DeclarationLib::getByYear(self::YEAR));

		$this->assertEquals([Amount::H => ['computed' => 3000.00, 'declared' => 2800.00]], $snapshot['beneficiaries'][0]['amounts'], 'le montant déposé et le montant calculé, chacun le sien');

	}

	/** Un autre montant sur un compte qui propose sa nature la prend ; sur un compte qui n'en propose pas, il attend qu'elle soit choisie. */
	public function testAmountDeclaredWithoutChoice(): void {

		$eThirdPartyLawyer = $this->createBeneficiary('Avocat', 3000.00);

		DeclarationLib::updateAmount(self::YEAR, $eThirdPartyLawyer, new Amount(['computedGroup' => Amount::H, 'amountDeclared' => 2800.00]), 'amountDeclared');

		$this->assertEquals([[Amount::H, 2800.00]], Amount::model()->select(['nature', 'amountDeclared'])->getCollection()->makeArray(fn(Amount $eAmount) => [$eAmount['nature'], $eAmount['amountDeclared']]), 'le 6226 prend la nature Honoraires');

		$eThirdPartyAdministrator = $this->createBeneficiary('Administrateur', 3000.00, account: '65300000');

		$fw = new \FailWatch();

		DeclarationLib::updateAmount(self::YEAR, $eThirdPartyAdministrator, new Amount(['computedGroup' => Amount::UNPROPOSED, 'amountDeclared' => 2800.00]), 'amountDeclared');

		$this->assertTrue($fw->has('Amount::nature.missing'), 'un 653 sans nature refuse un autre montant');
		$this->assertFalse(Beneficiary::model()->whereThirdParty($eThirdPartyAdministrator)->exists(), 'le refus n\'écrit pas le bénéficiaire');
		$this->assertEquals(1, Amount::model()->count(), 'ni son montant');

	}

	/** L'année se lit de la première que le schéma connaît jusqu'à l'année en cours, et s'ouvre sur l'année civile d'avant. */
	public function testYears(): void {

		$this->setClock('2027-03-15 10:00:00');

		$this->assertEquals([2025, 2026, 2027], DeclarationLib::getYears(), 'de 2025 à l\'année en cours');
		$this->assertEquals(2026, DeclarationLib::getDefaultYear(), 'l\'année qui se déclare');

		$this->setClock('2025-06-01 10:00:00');

		$this->assertEquals(2025, DeclarationLib::getDefaultYear(), 'jamais avant la première année couverte');

	}

	public function testChoiceOfABeneficiaryOutOfTheReport(): void {

		$eThirdPartyRetained = $this->createBeneficiary('Avocat', 3000.00);
		$eThirdPartyBelow = $this->createBeneficiary('Notaire', 1000.00);

		DeclarationLib::updateDsn(self::YEAR, $eThirdPartyBelow, TRUE);

		$this->assertTrue(Beneficiary::model()->whereThirdParty($eThirdPartyBelow)->exists(), 'en brouillon, le choix d\'un tiers sous le seuil reste en base');

		DeclarationLib::declare(self::YEAR);

		$this->assertFalse(Beneficiary::model()->whereThirdParty($eThirdPartyBelow)->exists(), 'le dépôt efface le choix d\'un tiers sorti du relevé');
		$this->assertEquals([$eThirdPartyRetained['id']], array_column(DeclarationLib::getSnapshot(DeclarationLib::getByYear(self::YEAR))['beneficiaries'], 'thirdParty'), 'seul le bénéficiaire retenu est déposé');

	}

	public function testReopenKeepsTheSnapshot(): void {

		$eThirdParty = $this->createBeneficiary('Avocat', 3000.00);

		$fw = new \FailWatch();

		DeclarationLib::reopen(self::YEAR);

		$this->assertTrue($fw->has('Declaration::status.draft'), 'une déclaration qui n\'existe pas encore ne se rouvre pas');

		DeclarationLib::updateDsn(self::YEAR, $eThirdParty, FALSE);

		$fw = new \FailWatch();

		DeclarationLib::reopen(self::YEAR);

		$this->assertTrue($fw->has('Declaration::status.draft'), 'un brouillon ne se rouvre pas');

		DeclarationLib::declare(self::YEAR);

		$fw = new \FailWatch();

		DeclarationLib::declare(self::YEAR);
		DeclarationLib::updateDsn(self::YEAR, $eThirdParty, TRUE);

		$this->assertEquals(['Declaration::status.declared', 'Declaration::status.declared'], array_column($fw->get(), 1), 'une déclaration déposée ne se redépose ni ne change');
		$this->assertFalse(BeneficiaryLib::getByYear(self::YEAR)['beneficiaries'][$eThirdParty['id']]['dsn'], 'le choix refusé n\'est pas écrit');

		$fw = new \FailWatch();

		DeclarationLib::reopen(self::YEAR);

		$eDeclaration = DeclarationLib::getByYear(self::YEAR);

		$this->assertTrue($fw->ok(), 'une déclaration déposée se rouvre');
		$this->assertEquals(Declaration::DRAFT, $eDeclaration['status'], 'le calcul refait foi');
		$this->assertEquals(3000.00, DeclarationLib::getSnapshot($eDeclaration)['beneficiaries'][0]['amounts'][Amount::H]['declared'], 'la photo du dépôt reste');
		$this->assertEquals([History::DECLARE, History::REOPEN], History::model()->select(['action'])->sort(['id' => SORT_ASC])->getColumn('action'), 'l\'historique porte les deux gestes');

	}

	/**
	 * Une fiche que l'annuaire n'a pas su compléter est écartée 24 h, mais pas une fiche que la fin du temps de la
	 * requête web a coupée : geo.api.gouv.fr s'arrête avec l'annuaire, et la fiche reste au geste suivant. Chaque
	 * appel reçoit ici une réponse lue, pour que seule la fin du temps décide.
	 */
	public function testDirectoryTimeCutDoesNotSetAside(): void {

		$eThirdParty = $this->createBeneficiary('Avocat', 3000.00, ['siren' => self::SIREN, 'legalPostcode' => '63450', 'legalCity' => 'Tallende']);
		$key = DeclarationLib::getDirectoryFailedKey($eThirdParty);

		$asked = 0;
		$isOpen = TRUE;

		\thirdParty\ThirdPartyLib::$directoryOpen = function() use(&$isOpen): bool {
			return $isOpen;
		};

		$directory = fn(array $params): ?string => json_encode(['results' => []]);

		try {

			// Le temps se termine pendant l'appel à geo.api.gouv.fr
			$place = function(array $arguments) use(&$asked, &$isOpen): ?array {
				$asked++;
				$isOpen = FALSE;
				return [];
			};

			$this->assertEquals(0, DeclarationLib::completeFromDirectory(self::YEAR, $directory, $place), 'rien de complété');
			$this->assertEquals(1, $asked, 'la commune a été demandée');
			$this->assertFalse(\Cache::redis()->get($key), 'coupée par le temps, la fiche n\'est pas écartée');

			// Le temps est déjà passé : aucune fiche n'est demandée
			DeclarationLib::completeFromDirectory(self::YEAR, $directory, $place);

			$this->assertEquals(1, $asked, 'aucun appel après la fin du temps');
			$this->assertFalse(\Cache::redis()->get($key), 'toujours pas écartée');

			// L'annuaire et geo.api.gouv.fr répondent, sans rien donner : la fiche est écartée
			$isOpen = TRUE;

			DeclarationLib::completeFromDirectory(self::YEAR, $directory, fn(array $arguments): ?array => []);

			$this->assertTrue(\Cache::redis()->get($key) !== FALSE, 'l\'annuaire a répondu sans rien donner, la fiche est écartée');

		} finally {
			\thirdParty\ThirdPartyLib::$directoryOpen = NULL;
			\Cache::redis()->delete($key);
		}

	}

	/**
	 * Un annuaire qui ne répond pas n'a rien dit de la fiche : elle reste au geste suivant, que geo.api.gouv.fr ait
	 * échoué lui aussi ou rendu une liste vide. Le temps de la requête web court encore pendant tout le cas.
	 */
	public function testDirectoryFailureDoesNotSetAside(): void {

		$eThirdParty = $this->createBeneficiary('Avocat', 3000.00, ['siren' => self::SIREN, 'legalPostcode' => '63450', 'legalCity' => 'Tallende']);
		$key = DeclarationLib::getDirectoryFailedKey($eThirdParty);

		$asked = 0;

		\thirdParty\ThirdPartyLib::$directoryOpen = fn(): bool => TRUE;

		$directory = function(array $params) use(&$asked): ?string {
			$asked++;
			return NULL;
		};

		try {

			$this->assertEquals(0, DeclarationLib::completeFromDirectory(self::YEAR, $directory, fn(array $arguments): ?array => NULL), 'rien de complété');
			$this->assertTrue($asked > 0, 'l\'annuaire a été demandé');
			$this->assertFalse(\Cache::redis()->get($key), 'l\'annuaire et geo.api.gouv.fr sans réponse, la fiche n\'est pas écartée');

			DeclarationLib::completeFromDirectory(self::YEAR, $directory, fn(array $arguments): ?array => []);

			$this->assertFalse(\Cache::redis()->get($key), 'l\'annuaire sans réponse, la fiche n\'est pas écartée même quand geo.api.gouv.fr répond');

			DeclarationLib::completeFromDirectory(self::YEAR, fn(array $params): ?string => '<html>quota</html>', fn(array $arguments): ?array => []);

			$this->assertFalse(\Cache::redis()->get($key), 'une page qui n\'est pas une liste de résultats ne vaut pas une réponse');

		} finally {
			\thirdParty\ThirdPartyLib::$directoryOpen = NULL;
			\Cache::redis()->delete($key);
		}

	}

	/**
	 * Un bénéficiaire payé à la date de sa charge, sur un exercice de trésorerie de 2031. Hors des Lib et hors
	 * `build()` : `FinancialYearLib::create()` écrirait au journal de sécurité, et build() refuserait une écriture
	 * d'un exercice qui n'est pas celui du jour ; le relevé ne lit que le compte, le tiers, la date et le montant.
	 */
	private function createBeneficiary(string $name, float $amount, array $properties = [], string $account = '62260000'): \thirdParty\ThirdParty {

		$eFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereStartDate(self::YEAR.'-01-01')
			->get();

		if($eFinancialYear->empty()) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => self::YEAR.'-01-01',
				'endDate' => self::YEAR.'-12-31',
				'status' => \financialYear\FinancialYear::OPEN,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			] + \financialYear\FinancialYearLib::getLastFinancialYear()->extracts(['taxSystem', 'legalCategory']));

			\financialYear\FinancialYear::model()->insert($eFinancialYear);

		}

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name.' '.uniqid()] + $properties);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$eOperation = new \journal\Operation([
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'financialYear' => $eFinancialYear,
			'accountNumber' => rtrim($account, '0'),
			'accountLabel' => $account,
			'thirdParty' => $eThirdParty,
			'date' => self::YEAR.'-03-01',
			'description' => 'TEST '.$account,
			'amount' => $amount,
			'type' => \journal\Operation::DEBIT,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

	}

}
?>
