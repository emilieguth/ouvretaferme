<?php
namespace selling;

/**
 * La déclaration d'un client en autoconsommation sur sa fiche : les refus de `accountingNature` et de
 * `accountingAccountNumber`, éprouvés au build() qui les porte, le point de passage que l'API emprunte aussi.
 *
 * Le décor est celui de F1 : un associé, son compte courant, un client rattaché à lui et un client sans
 * tiers, posés par setUp() dans la transaction de AccountingTest, comme le demande son préambule : « un test
 * pose l'état sur lequel il porte, il ne le cherche pas ».
 *
 * Lancement : dev/test package=selling file=SelfConsumptionNature
 */
class SelfConsumptionNatureTest extends \account\AccountingTest {

	/** Le compte courant d'associé que setUp() ouvre, et le produit d'autoconsommation du plan agricole. */
	const ACCOUNT_ASSOCIATE = '45511';
	const ACCOUNT_PRODUCT = '73';

	/** Compte du plan agricole, étranger aux comptes courants d'associés. */
	const ACCOUNT_FOREIGN = '5121';

	private \structure\Structure $eStructureFull;
	private \user\User $eUserInitial;

	/** Le client rattaché à l'associé. */
	private Customer $eCustomer;

	/** Un client que rien ne rattache à un tiers. */
	private Customer $eCustomerWithoutThirdParty;

	public function init(): void {

		parent::init();

		$this->eStructureFull = \structure\StructureLib::getById(static::STRUCTURE);

	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy est un SPECIAL(user), lu sur l'utilisateur connecté
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

		$eThirdParty = $this->createThirdParty();

		// getAssociates() lit le plan du dernier exercice, la garde de la fiche celui du dernier exercice
		// ouvert : le compte courant s'ouvre sur les deux quand ils diffèrent.
		foreach([\financialYear\FinancialYearLib::getLastOpen(), \financialYear\FinancialYearLib::getLastFinancialYear()] as $eFinancialYearAccount) {
			$this->openAssociateAccount($eFinancialYearAccount, $eThirdParty);
		}

		$this->eCustomer = $this->createCustomer('Associé', $eThirdParty);
		$this->eCustomerWithoutThirdParty = $this->createCustomer('Sans tiers', new \thirdParty\ThirdParty());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/** Un hash tiré au sort ne doit pas pouvoir se faire passer pour une écriture d'autoconsommation. */
	public function testHashLetterCannotCollideWithARandomHash(): void {

		$letter = \journal\JournalSetting::HASH_LETTER_SELF_CONSUMPTION;

		$this->assertEquals(1, mb_strlen($letter), 'une seule lettre');
		$this->assertFalse(ctype_xdigit($letter), 'la lettre est hors de [0-9a-f]');

	}

	public function testNatureIsRefusedWithoutThirdPartyOrAccount(): void {

		$eCustomer = CustomerLib::getById($this->eCustomer['id']);

		$this->assertTrue($eCustomer['thirdParty']->notEmpty(), 'le client de référence a un tiers');

		$fails = $this->build($eCustomer, [
			'accountingNature' => Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => '',
		]);

		$this->assertEquals(['Customer::accountingAccountNumber.required'], $fails, 'une nature sans compte est refusée');

		$fails = $this->build($eCustomer, [
			'accountingNature' => Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => self::ACCOUNT_ASSOCIATE,
		]);

		$this->assertEquals([], $fails, 'la même déclaration complète passe');

	}

	/**
	 * Le point de clôture « Autoconsommation » relève les clients que rend getSelfConsumptionByStructure() : un
	 * client ignoré en comptabilité le quitte, malgré sa nature.
	 */
	public function testIgnoredCustomerLeavesTheSelfConsumptionCustomers(): void {

		$eCustomer = CustomerLib::getById($this->eCustomer['id']);

		$eCustomer['accountingNature'] = Customer::SELF_CONSUMPTION;
		$eCustomer['accountingAccountNumber'] = self::ACCOUNT_ASSOCIATE;
		$eCustomer['accountingIgnoredAt'] = NULL;

		// Sans build() : la nature est posée telle que la fiche l'enregistre, le cas n'éprouve que la lecture
		Customer::model()->update($eCustomer, $eCustomer->extracts(['accountingNature', 'accountingAccountNumber', 'accountingIgnoredAt']));

		$this->assertTrue(CustomerLib::getSelfConsumptionByStructure($this->eStructureFull)->offsetExists($eCustomer['id']), 'le client déclaré est relevé');

		$eCustomer['accountingIgnoredAt'] = Customer::model()->now();

		// Sans build() : ignorer un client passe par la roue de « Règlements sans trace », que le cas n'a pas à traverser
		Customer::model()->update($eCustomer, $eCustomer->extracts(['accountingIgnoredAt']));

		$this->assertFalse(CustomerLib::getSelfConsumptionByStructure($this->eStructureFull)->offsetExists($eCustomer['id']), 'le client ignoré ne l\'est plus');

	}

	public function testNatureIsRefusedWhenTheCustomerHasNoThirdParty(): void {

		$eCustomer = CustomerLib::getById($this->eCustomerWithoutThirdParty['id']);

		$this->assertTrue($eCustomer['thirdParty']->empty(), 'le client posé n\'a aucun tiers');

		$fails = $this->build($eCustomer, [
			'accountingNature' => Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => self::ACCOUNT_ASSOCIATE,
		]);

		$this->assertEquals(['Customer::accountingNature.thirdParty'], $fails, 'une nature sans tiers est refusée');

	}

	/**
	 * La vente ordinaire est une réponse, pas une absence de réponse : la valeur vide passe, et le compte que la
	 * nature gouverne repart avec elle.
	 *
	 * Le formulaire masque le compte sans le retirer du document, et l'entreprise individuelle poste son compte en
	 * dur : la valeur arrive donc renseignée alors que la nature est vide. Elle est postée ici telle qu'elle l'est
	 * dans ce cas.
	 */
	public function testOrdinarySaleIsAcceptedAndClearsTheNature(): void {

		$eCustomer = CustomerLib::getById($this->eCustomer['id']);

		$fails = $this->build($eCustomer, [
			'accountingNature' => '',
			'accountingAccountNumber' => self::ACCOUNT_ASSOCIATE,
		]);

		$this->assertEquals([], $fails, 'la vente ordinaire ne déclenche aucun refus');
		$this->assertEquals(NULL, $eCustomer['accountingNature'], 'la nature revient à NULL');
		$this->assertEquals(NULL, $eCustomer['accountingAccountNumber'], 'le compte de contrepartie repart avec elle');

	}

	/**
	 * Le retour à « Vente » ne se laisse pas bloquer par une valeur périmée, quelle qu'elle soit.
	 *
	 * Le cas se produit d'un geste ordinaire : choisir un compte, se raviser, recocher « Vente ». Le champ reste
	 * dans le document et part avec le formulaire. Tant que la remise à NULL se faisait après le contrôle de
	 * schéma, une valeur hors bornes était refusée avant que la remise s'exécute, et le message se posait sur un
	 * champ que l'écran venait de masquer : à l'écran, rien.
	 *
	 * Les deux valeurs éprouvées ne sont pas refusées au même rang : le compte trop long l'est par le contrôle de
	 * schéma du cadriciel, le compte étranger au plan par une règle du module qui vient après. La remise doit
	 * passer devant les deux.
	 */
	public function testStaleInvalidValuesDoNotBlockTheReturnToOrdinarySale(): void {

		$eCustomer = CustomerLib::getById($this->eCustomer['id']);

		$tooLong = str_repeat('9', 300);

		foreach([$tooLong, self::ACCOUNT_FOREIGN] as $class) {

			$fails = $this->build($eCustomer, [
				'accountingNature' => '',
				'accountingAccountNumber' => $class,
			]);

			$this->assertEquals([], $fails, 'un compte périmé ne bloque pas le retour à la vente');
			$this->assertEquals(NULL, $eCustomer['accountingAccountNumber'], 'il est effacé, pas refusé');

		}

		// Le contrôle sait trouver : avec une nature, les deux valeurs sont bien refusées, chacune à son rang.
		$fails = $this->build($eCustomer, [
			'accountingNature' => Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => $tooLong,
		]);

		$this->assertEquals(['Customer::accountingAccountNumber.check'], $fails, 'le contrôle de schéma refuse le compte trop long');

		$fails = $this->build($eCustomer, [
			'accountingNature' => Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => self::ACCOUNT_FOREIGN,
		]);

		$this->assertEquals(['Customer::accountingAccountNumber.associate'], $fails, 'la règle du module refuse le compte étranger');

	}

	public function testUnknownNatureIsRefused(): void {

		$eCustomer = CustomerLib::getById($this->eCustomer['id']);

		$fails = $this->build($eCustomer, [
			'accountingNature' => 'autoconsommation',
			'accountingAccountNumber' => self::ACCOUNT_ASSOCIATE,
		]);

		$this->assertEquals(['Customer::accountingNature.check'], $fails, 'une valeur d\'enum inconnue est refusée');

	}

	/**
	 * Sans compte de produit, la nature n'a pas de contrepartie à créditer. L'écran n'offre alors pas la section,
	 * mais un POST se contourne.
	 *
	 * Le compte est désactivé par le model et non par AccountLib::update() : `acceptUpdateStatus()` se réduit à
	 * `custom`, et le 73 vient du plan générique, donc le Lib retirerait `status` de la liste des propriétés à
	 * écrire. La mémoïsation du plan est purgée des deux côtés de la bascule, le rollback de AccountingTest ne
	 * défaisant que la base.
	 */
	public function testNatureIsRefusedWithoutProductAccount(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		$eCustomer = CustomerLib::getById($this->eCustomer['id']);

		$eAccountProduct = \account\AccountLib::askByClass(self::ACCOUNT_PRODUCT, eFinancialYear: $eFinancialYear);

		$this->assertTrue($eAccountProduct->notEmpty(), 'le plan de la structure a le compte de produit');

		try {

			\account\Account::model()->update($eAccountProduct, ['status' => \account\Account::INACTIVE]);

			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

			$fails = $this->build($eCustomer, [
				'accountingNature' => Customer::SELF_CONSUMPTION,
				'accountingAccountNumber' => self::ACCOUNT_ASSOCIATE,
			]);

			$this->assertEquals(['Customer::accountingNature.product'], $fails, 'sans compte de produit actif, la nature est refusée');

		} finally {

			\account\Account::model()->update($eAccountProduct, ['status' => \account\Account::ACTIVE]);

			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

		}

		$fails = $this->build($eCustomer, [
			'accountingNature' => Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => self::ACCOUNT_ASSOCIATE,
		]);

		$this->assertEquals([], $fails, 'le contrôle sait ne pas trouver : le compte réactivé, la même déclaration passe');

	}

	/**
	 * Sans exercice, on ne devine pas le plan comptable de la structure.
	 *
	 * askByClass() retomberait sur le plan générique, dont le défaut est l'agricole, qui a un 73 : 129 structures
	 * du parc ont la comptabilité activée sans aucun exercice, et répondre depuis ce plan-là leur ouvrirait une
	 * fonctionnalité que rien ne pourrait honorer.
	 */
	public function testNoFinancialYearMeansNoProductAccount(): void {

		$eCustomer = CustomerLib::getById($this->eCustomer['id']);

		$this->assertTrue(
			CustomerLib::getSelfConsumptionProductAccount($eCustomer, new \financialYear\FinancialYear())->empty(),
			'aucun exercice, aucun compte de produit'
		);

		$this->assertFalse(
			CustomerLib::getSelfConsumptionProductAccount($eCustomer, \financialYear\FinancialYearLib::getLastOpen())->empty(),
			'contrôle : sur l\'exercice ouvert de la structure, le compte est bien trouvé'
		);

	}

	// -------------------------------------------------------------------------

	/**
	 * Construit les deux propriétés de la déclaration et rend les noms des refus.
	 *
	 * Le littéral doit rester dans l'ordre du Lib, dont dépend `accountingAccountNumber.prepare` ;
	 * c'est SelfConsumptionRights::testNatureIsBuiltBeforeItsCounterpartAccount() qui tient les deux
	 * synchrones. Appeler la closure du Lib ici demanderait un membre administrateur connecté, que
	 * `assertSelfConsumption()` exige et que les refus de la fiche n'ont pas à monter.
	 */
	private function build(Customer $eCustomer, array $input): array {

		$fw = new \FailWatch();

		$eCustomer->build(['accountingNature', 'accountingAccountNumber'], $input, new \PropertyList('update'));

		return array_map(fn($fail) => $fail[1], $fw->get());

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Associé du décor '.uniqid()]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function openAssociateAccount(\financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdParty): void {

		if(\account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass(self::ACCOUNT_ASSOCIATE)
			->exists()) {
			return;
		}

		// build() est écarté : le numéro est imposé, quand le formulaire d'un compte d'associé prend le
		// suivant libre, et c'est ce numéro que les refus éprouvent
		\account\AccountLib::create(new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => self::ACCOUNT_ASSOCIATE,
			'description' => 'Compte courant '.$eThirdParty['name'],
			'thirdParty' => $eThirdParty,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
		]));

		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

	}

	private function createCustomer(string $name, \thirdParty\ThirdParty $eThirdParty): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructureFull,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'name' => 'Autoconsommation '.$name.' '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => $name,
			'email' => 'self-consumption-nature-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			'thirdParty' => $eThirdParty,
		]);

		// build() est écarté : le rattachement à un tiers ne se poste pas sur la fiche client, il est le
		// décor que les refus de la nature éprouvent
		CustomerLib::create($eCustomer);

		return CustomerLib::getById($eCustomer['id']);

	}

}
?>
