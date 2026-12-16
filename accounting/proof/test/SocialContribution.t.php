<?php
namespace proof;

/**
 * L'appel de cotisations sociales personnelles (chantier pieces-justificatives, lot cotisation-msa) :
 * - la lecture le dit charge, sans TVA, et le laisse autre document au moindre doute ;
 * - la nature fixe le sens, que la correction ne change plus ;
 * - l'associé cotisant ne se pose que lorsque son nom désigne un seul associé qui a un seul sous-compte 646 ;
 * - le compte proposé : celui de l'associé, sinon le compte habituel de l'organisme s'il n'est pas celui
 *   de quelqu'un d'autre, sinon le 646 pour un entrepreneur individuel, sinon aucun (décidé le 2026-11-13).
 *
 * Ce que la lecture rend et écrit s'éprouve avec elle, dans ses cas fermés : aucun cas d'ici ne lit une
 * pièce. Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=SocialContribution
 */
class SocialContributionTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	/** Une société de la liste des formes juridiques (`\cash\CashSetting::SOCIETY_LEGAL_CATEGORIES`). */
	const COMPANY = \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL;

	private ?int $legalCategoryInitial;

	/** Le dernier sous-compte 646 ouvert par le décor, chacun neuf sur l'exercice (`UNIQUE financialYear, class`). */
	private int $socialChargeLast;

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);
		$this->connectAuthor();

		// La structure du décor se connecte sans sa forme juridique, que les pages chargent (`AccountingTest::init()`)
		$this->legalCategoryInitial = \structure\StructureLib::getById($this->eStructure['id'])['legalCategory'];
		$this->socialChargeLast = 64690000 + random_int(0, 9000);

	}

	public function tearDown(): void {

		\structure\Structure::getConnected()['legalCategory'] = $this->legalCategoryInitial;

		parent::tearDown();

	}

	public function testTheAccountOfAnAssociate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setLegalCategory(self::COMPANY);

		$eThirdParty = $this->createAssociateWithSocialCharge('Jean Dupont'.uniqid(), 1);

		$this->assertEquals(\account\AccountLabelLib::pad((string)$this->socialChargeLast), $this->getAccountLabel($eThirdParty), 'le sous-compte de l\'associé reconnu');

		$this->createSocialCharge($eThirdParty);

		$this->assertEquals(NULL, $this->getAccountLabel($eThirdParty), 'un sous-compte qui n\'est plus unique : aucun');

	}

	public function testTheAccountWithoutAssociate(): void {

		$this->setLegalCategory(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS), $this->getAccountLabel(), 'un entrepreneur individuel, seul à cotiser : le 646');

		$this->setLegalCategory(self::COMPANY);

		$this->assertEquals(NULL, $this->getAccountLabel(), 'une société : aucun compte, le choix reste libre');

		$this->setLegalCategory(NULL);

		$this->assertEquals(NULL, $this->getAccountLabel(), 'une forme qui ne se lit pas : aucun compte');

		$eProof = new Proof(['nature' => Proof::INVOICE, 'associate' => new \thirdParty\ThirdParty(), 'thirdParty' => new \thirdParty\ThirdParty()]);

		$this->setLegalCategory(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$this->assertEquals(NULL, WritingLib::getAccountLabel($eProof, WritingLib::FULL, new \financialYear\FinancialYear()), 'une facture garde la règle du compte habituel');

	}

	/**
	 * Le compte habituel de l'organisme se propose, sauf s'il est le sous-compte ouvert à quelqu'un d'autre :
	 * la cotisation d'un associé que la lecture n'a pas reconnu n'irait pas au compte d'un autre.
	 */
	public function testTheHabitualAccountOfTheOrganism(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setLegalCategory(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$suffix = uniqid();

		$eThirdPartyOrganism = $this->createThirdParty('Caisse du décor '.$suffix);
		$class = $this->createSocialCharge($eThirdPartyOrganism);
		$this->createCharges($eThirdPartyOrganism, $class);

		$this->assertEquals(\account\AccountLabelLib::pad($class), $this->getAccountLabel(eThirdParty: $eThirdPartyOrganism), 'le compte habituel, ouvert à l\'organisme lui-même');

		$eThirdPartyOther = $this->createThirdParty('Caisse voisine du décor '.$suffix);
		$this->createAssociateWithSocialCharge('Jean Dupont'.$suffix, 1);
		$this->createCharges($eThirdPartyOther, (string)$this->socialChargeLast);

		$this->assertEquals(NULL, $this->getAccountLabel(eThirdParty: $eThirdPartyOther), 'le compte habituel ouvert à un associé : aucun');

	}

	/**
	 * Corrigé à la main depuis une facture, l'appel garde en base la TVA et la mention d'autoliquidation
	 * lues sous l'autre nature, que l'écriture ne reprend pas.
	 */
	public function testTheVatReadUnderAnotherNatureIsNotWritten(): void {

		$eProof = new Proof([
			'nature' => Proof::SOCIAL_CONTRIBUTION,
			'direction' => Proof::IN,
			'amount' => 1149.24,
			'vatByRate' => [['rate' => 20.0, 'base' => 957.70, 'amount' => 191.54]],
			'vatAutoLiquidation' => TRUE,
		]);

		$this->assertEquals([], WritingLib::getRates($eProof), 'aucune TVA à l\'écriture');

		$eProof['nature'] = Proof::INVOICE;

		$this->assertEquals(1, count(WritingLib::getRates($eProof)), 'la TVA revient avec la nature');

		$eProof['vatByRate'] = NULL;

		$this->assertTrue($eProof->isAutoLiquidated(), 'la mention revient avec la nature');

		$eProof['nature'] = Proof::SOCIAL_CONTRIBUTION;

		$this->assertFalse($eProof->isAutoLiquidated(), 'aucune autoliquidation');

	}

	/** Sans exercice : la forme de la structure décide du 646 (`SocietyLegalCategory` éprouve celle de l'exercice). */
	private function getAccountLabel(\thirdParty\ThirdParty $eAssociate = new \thirdParty\ThirdParty(), \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): ?string {

		$eProof = new Proof([
			'nature' => Proof::SOCIAL_CONTRIBUTION,
			'associate' => $eAssociate,
			'thirdParty' => $eThirdParty,
		]);

		return WritingLib::getAccountLabel($eProof, WritingLib::FULL, new \financialYear\FinancialYear());

	}

	private function setLegalCategory(?int $category): void {
		\structure\Structure::getConnected()['legalCategory'] = $category;
	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name]);

		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, requis et unique, que le suffixe du décor rend unique.

		return $eThirdParty;

	}

	/** Un associé, par son compte courant, et ses `$socialCharges` sous-comptes 646. */
	private function createAssociateWithSocialCharge(string $name, int $socialCharges): \thirdParty\ThirdParty {

		$eThirdParty = $this->createThirdParty($name);

		\account\AccountLib::getOrCreateAssociate($eThirdParty, $this->getFinancialYear());

		for($i = 0; $i < $socialCharges; $i++) {
			$this->createSocialCharge($eThirdParty);
		}

		return $eThirdParty;

	}

	/** Un sous-compte 646 neuf, ouvert au tiers ; rend sa classe. */
	private function createSocialCharge(\thirdParty\ThirdParty $eThirdParty): string {

		$this->socialChargeLast++;

		// Sans build() : il vérifierait la classe et le libellé, que le décor tire neufs ; le tiers du compte ne
		// se pose pas par le formulaire du plan, il se pose ici comme un compte courant d'associé
		\account\AccountLib::create(new \account\Account([
			'financialYear' => $this->getFinancialYear(),
			'class' => (string)$this->socialChargeLast,
			'description' => 'Cotisations du décor',
			'thirdParty' => $eThirdParty,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
		]));

		return (string)$this->socialChargeLast;

	}

	/** Les écritures de charge qui font de `$class` le compte habituel du tiers, posées par le chemin du formulaire de saisie. */
	private function createCharges(\thirdParty\ThirdParty $eThirdParty, string $class): void {

		$_POST['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY)['id'];

		for($i = 0; $i < \bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN; $i++) {

			$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
				'financialYear' => $this->getFinancialYear()['id'],
				'date' => [0 => $this->getFinancialYear()['startDate']],
				'accountNumber' => [0 => $class],
				'accountLabel' => [0 => \account\AccountLabelLib::pad($class)],
				'description' => [0 => 'Cotisation du décor'],
				'document' => [0 => ''],
				'thirdParty' => [0 => $eThirdParty['id']],
				'type' => [0 => \journal\Operation::DEBIT],
				'amount' => [0 => 10.0],
				'vatRate' => [0 => 0.0],
				'vatValue' => [0 => 0.0],
			]);

			if($cOperation->empty()) {
				throw new \Exception('la saisie du décor a échoué sur le compte '.$class);
			}

		}

		$_POST = [];

	}

}
?>
