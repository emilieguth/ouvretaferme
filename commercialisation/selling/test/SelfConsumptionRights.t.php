<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Qui se voit proposer de déclarer un client en autoconsommation.
 *
 * La section « Comptabilité » de la fiche client est ouverte par canSelling(), et la déclaration
 * d'autoconsommation exige canManage(). Un membre vendeur non administrateur voyait donc une section
 * qu'il ne pouvait pas enregistrer. Ce test tient les deux moitiés : la section se ferme pour qui ne
 * peut pas écrire, et reste ouverte pour qui le peut.
 *
 * Depuis que les deux formulaires de la fiche n'en font qu'un, les deux propriétés passent par le
 * doUpdate principal, dont la paire de validation par défaut descend sur canWrite() : l'affichage ne
 * garde plus rien à lui seul, et c'est CustomerLib::getPropertiesUpdate() qui borne l'écriture. Les
 * trois derniers tests portent sur cette liste.
 *
 * Aucune écriture en base. Le membre connecté est injecté dans le cache de MemberLib par réflexion,
 * ce qui donne la vraie chaîne (Customer::canManage → Structure::canManage → getMember →
 * $eMember['role']['admin']) sans créer de rôle, donc sans toucher au cache Redis de RoleLib ni à la
 * session d'une autre fenêtre. Même procédé que structure/test/AccountingRights.
 *
 * Structure::canManage() lit le drapeau admin en direct et n'emprunte pas Member::isRole() ; c'est canWrite(), par
 * canSelling(), qui l'exerce ici.
 *
 * Lancement : dev/test package=selling file=SelfConsumptionRights
 */
class SelfConsumptionRightsTest extends \Test {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F5;

	protected \structure\Structure $eStructure;

	/** Un identifiant d'utilisateur par jeu de droits : MemberLib::$cMemberOnline est indexé par
	 * utilisateur, deux jeux portés par le même id se masqueraient l'un l'autre. */
	private int $userId = 910000;

	/** État à restaurer : ce test connecte des utilisateurs fictifs dans des caches de processus. */
	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	/** Statut du compte de produit avant que setProductAccountActive() n'y touche, restauré en finalize(). */
	private ?string $productAccountStatusInitial = NULL;

	/** Catégorie juridique de la structure : un test la déplace pour éprouver l'EI. */
	private mixed $legalCategoryInitial;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure du décor #'.self::STRUCTURE.' introuvable : jouer structure/configure/fixtureAi');
		}

		$this->openStructure($this->eStructure);

		if($this->eStructure->hasAccounting() === FALSE) {
			throw new \Exception('La structure du décor #'.self::STRUCTURE.' n\'a pas la comptabilité : acceptAccountingNature() serait faux pour une raison étrangère au test');
		}

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();
		$this->legalCategoryInitial = $this->eStructure['legalCategory'];

	}

	/** Une page jouée par la méthode précédente a pu ouvrir une autre structure, ou n'en laisser aucune. */
	public function setUp(): void {
		$this->openStructure($this->eStructure);
	}

	/**
	 * Les caches sont des propriétés de processus, pas des lignes en base : la transaction ne les
	 * annule pas, et un utilisateur fictif laissé connecté suivrait les tests suivants du package.
	 */
	public function finalize(): void {

		$this->eStructure['legalCategory'] = $this->legalCategoryInitial;

		if($this->productAccountStatusInitial !== NULL) {
			$this->setProductAccountActive($this->productAccountStatusInitial === \account\Account::ACTIVE);
		}

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	private static function getMemberCache(): \ReflectionProperty {

		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');

		return $property;

	}

	/**
	 * Connecte un membre porteur du rôle demandé et rend un client de cette structure tel qu'il le voit.
	 *
	 * ⚠️ L'appel déplace l'utilisateur connecté, qui est global au processus : les éléments déjà rendus
	 * répondent eux aussi selon le dernier membre connecté. Une méthode de test qui compare deux rôles
	 * connecte, assère, reconnecte, assère — elle n'accumule pas deux connexions avant ses assertions.
	 */
	private function connectAs(string $accounting, bool $admin = FALSE, bool $selling = FALSE): Customer {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => $admin,
				'accounting' => $accounting,
				'selling' => $selling,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, $property->getValue() + [
			$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember]),
		]);

		// La destination est portée dès ici : les trois accept* comptables la lisent, un client de
		// test qui ne l'aurait pas ferait échouer isCollective() avant toute question de droit.
		return new Customer([
			'id' => 13,
			'structure' => $this->eStructure,
			'accountingIgnoredAt' => NULL,
			'type' => Customer::PRIVATE,
			'destination' => Customer::PRIVATE,
		]);

	}

	/**
	 * Le contrôle sait-il trouver ? L'état, seul, reste vrai pour le vendeur.
	 *
	 * C'est la moitié qui gouvernait l'affichage avant la correction : tant qu'elle rend TRUE, la
	 * section serait rendue à ce membre. Si cette assertion tombait, le test suivant passerait au vert
	 * pour une raison étrangère au droit.
	 */
	public function testStateAloneStaysTrueForSeller(): void {

		$eCustomer = $this->connectAs(\structure\Role::DENIED, selling: TRUE);

		$this->assertTrue($eCustomer->acceptAccountingNature(), 'vendeur : l\'élément accepte toujours une nature');

	}

	/** Le vendeur non administrateur ouvre la fiche, mais ne se voit pas proposer la nature comptable. */
	public function testSellerIsNotOfferedTheSection(): void {

		$eCustomer = $this->connectAs(\structure\Role::DENIED, selling: TRUE);

		$this->assertTrue($eCustomer->canWrite(), 'vendeur : ouvre bien la fiche client');
		$this->assertFalse($eCustomer->canManage(), 'vendeur : n\'administre pas');
		$this->assertFalse($eCustomer->assertAccountingNature(), 'vendeur : la section ne lui est pas proposée');

	}

	/** L'administrateur, lui, la garde : la correction ne ferme rien à qui pouvait déjà écrire. */
	public function testAdminKeepsTheSection(): void {

		$eCustomer = $this->connectAs(\structure\Role::DENIED, admin: TRUE, selling: TRUE);

		$this->assertTrue($eCustomer->canManage(), 'admin : administre');
		$this->assertTrue($eCustomer->assertAccountingNature(), 'admin : la section lui est proposée');

	}

	/**
	 * Le comptable non administrateur ne l'a pas non plus, et c'est le point à faire trancher.
	 *
	 * Il tient la comptabilité, donc il atteint la précomptabilité, dont le menu propose « Déclarer ce
	 * client en autoconsommation » et ouvre cette fiche. Le geste est annoncé par un écran qu'il a le
	 * droit de voir et refusé par une action qu'il n'a pas le droit de lancer.
	 */
	public function testAccountantIsNotOfferedTheSectionEither(): void {

		$eCustomer = $this->connectAs(\structure\Role::FULL);

		$this->assertTrue($eCustomer['structure']->canManageAccounting(), 'comptable : tient la comptabilité');
		$this->assertFalse($eCustomer->canManage(), 'comptable : n\'administre pas');
		$this->assertFalse($eCustomer->assertAccountingNature(), 'comptable : la section ne lui est pas proposée');

	}

	/** Un client écarté de la précomptabilité n'a pas de nature à déclarer, même pour l'administrateur. */
	public function testIgnoredCustomerHasNoNatureEvenForAdmin(): void {

		$eCustomer = $this->connectAs(\structure\Role::DENIED, admin: TRUE, selling: TRUE);
		$eCustomer['accountingIgnoredAt'] = new \Sql('NOW()');

		$this->assertFalse($eCustomer->acceptAccountingNature(), 'client écarté : l\'élément refuse une nature');
		$this->assertFalse($eCustomer->assertAccountingNature(), 'client écarté : la section n\'est pas proposée');

	}

	/**
	 * Un point de vente sort de la comptabilité client, dans les deux sens.
	 *
	 * Les trois accept* portent la règle chacun pour leur compte, et c'est par eux qu'elle se propage :
	 * assertAccountingNature() et assertSelfConsumption() descendent sur le premier, la liste de
	 * CustomerLib::getPropertiesUpdate() sur le premier et le troisième, et les trois routes d'écriture
	 * de preaccounting/page/import.p.php valident sur le deuxième.
	 *
	 * Le critère est la destination et non le type : les 2 461 points de vente du parc de dev sont
	 * tous de type « private », un test qui filtrerait sur le type ne verrait rien.
	 */
	public function testCollectiveIsOutOfAccounting(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);
		$eCustomer['destination'] = Customer::COLLECTIVE;

		$this->assertFalse($eCustomer->acceptAccountingNature(), 'point de vente : aucune nature à déclarer');
		$this->assertFalse($eCustomer->assertAccountingNature(), 'point de vente : la section ne lui est pas proposée');
		$this->assertFalse($eCustomer->assertSelfConsumption(), 'point de vente : la déclaration ne lui est pas offerte');
		$this->assertFalse($eCustomer->acceptAccountingIgnore(), 'point de vente : on ne peut pas l\'écarter');

		$eCustomer['accountingIgnoredAt'] = new \Sql('NOW()');
		$this->assertFalse($eCustomer->acceptAccountingRestore(), 'point de vente : on ne peut pas le rétablir');

	}

	/** Ce qu'un point de vente ne peut pas écrire, et le contrôle qui prouve qu'on n'a pas fermé plus large. */
	public function testCollectiveWritesNoAccountingProperty(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);
		$this->setProductAccountActive(TRUE);

		$eCustomer['destination'] = Customer::COLLECTIVE;
		$propertiesCollective = CustomerLib::getPropertiesUpdate()($eCustomer);

		foreach(array_merge(self::PROPERTIES, ['accountingIgnored']) as $property) {
			$this->assertFalse(in_array($property, $propertiesCollective), 'point de vente : '.$property.' n\'est pas construite');
		}

		$eCustomer['destination'] = Customer::PRIVATE;
		$propertiesPrivate = CustomerLib::getPropertiesUpdate()($eCustomer);

		foreach(self::PROPERTIES as $property) {
			$this->assertTrue(in_array($property, $propertiesPrivate), 'particulier : '.$property.' reste construite');
		}

	}

	/** Les deux propriétés de la déclaration, dans l'ordre où getPropertiesUpdate() les ajoute. */
	private const PROPERTIES = ['accountingNature', 'accountingAccountNumber'];

	/** Le compte courant d'associé que le décor de F5 porte à son plan (`FixtureLib`). */
	private const ASSOCIATE_ACCOUNT = '45511';

	/**
	 * La catégorie va sur l'élément comme Customer::getSelection() la calcule, et non par $_POST : le
	 * web la lit dans la requête, l'API sur le client, et c'est l'élément qui doit répondre aux deux.
	 * type et destination suivent, getCategory() les exigeant.
	 */
	private function connectAsForUpdate(bool $admin): Customer {

		$eCustomer = $this->connectAs(\structure\Role::DENIED, admin: $admin, selling: TRUE);

		$eCustomer['category'] = Customer::PRIVATE;
		$eCustomer['accountingNature'] = NULL;

		return $eCustomer;

	}

	/**
	 * Le compte de produit tel que assertSelfConsumption() le lit, posé par le test.
	 *
	 * Écrit dans la collection que AccountLib::deferred() mémoïse (statique de processus, et seule
	 * chose que askByClass() relit) plutôt qu'en base : ce test ne tient pas de transaction, et le
	 * plan comptable du décor est partagé avec les autres sessions, un compte désactivé s'y verrait
	 * partout.
	 */
	private function setProductAccountActive(bool $active): void {

		\structure\StructureLib::connectDatabase($this->eStructure);

		$cAccount = \account\AccountLib::deferred($this->eStructure, \financialYear\FinancialYearLib::getLastOpen());
		$eAccount = $cAccount[\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS];

		$this->productAccountStatusInitial ??= $eAccount['status'];

		$eAccount['status'] = $active ? \account\Account::ACTIVE : \account\Account::INACTIVE;

	}

	/**
	 * Le cas qui perdait des données : plus de compte de produit, et un client repassé en « Vente »
	 * qui garde le compte de contrepartie de sa déclaration précédente.
	 *
	 * L'écran fermait la section et l'écriture construisait quand même les deux propriétés : le
	 * formulaire ne les postait donc pas, « champ non posté » vaut NULL, et un enregistrement de la
	 * fiche effaçait le compte sans rien montrer ni rien refuser.
	 */
	public function testClosedSectionAlsoClosesTheWrite(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);
		$eCustomer['accountingAccountNumber'] = '45512';

		$this->setProductAccountActive(FALSE);

		$this->assertFalse($eCustomer->assertSelfConsumption(), 'sans compte de produit, la section n\'est pas offerte');

		$properties = CustomerLib::getPropertiesUpdate()($eCustomer);

		foreach(self::PROPERTIES as $property) {
			$this->assertFalse(in_array($property, $properties), $property.' n\'est pas construite, donc pas effacée');
		}

		$this->assertTrue(in_array('name', $properties), 'le reste de la fiche reste modifiable');

	}

	/** Le contrôle sait-il trouver ? Le compte de produit rendu actif rouvre les deux côtés d'un coup. */
	public function testProductAccountReopensBothSides(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);

		$this->setProductAccountActive(TRUE);

		$this->assertTrue($eCustomer->assertSelfConsumption(), 'avec le compte de produit, la section est offerte');

		$properties = CustomerLib::getPropertiesUpdate()($eCustomer);

		foreach(self::PROPERTIES as $property) {
			$this->assertTrue(in_array($property, $properties), $property.' est construite');
		}

	}

	/**
	 * Un client déjà déclaré garde sa fiche même sans compte de produit.
	 *
	 * C'est le terme qui répond avant la lecture du plan comptable : sa déclaration doit rester
	 * modifiable pour qu'il puisse être repassé en « Vente », et c'est l'alerte qui lui dit pourquoi.
	 */
	public function testDeclaredCustomerKeepsTheSectionWithoutProductAccount(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);
		$eCustomer['accountingNature'] = Customer::SELF_CONSUMPTION;

		$this->setProductAccountActive(FALSE);

		$this->assertTrue($eCustomer->assertSelfConsumption(), 'client déclaré : la section reste offerte');

	}

	/** Un POST forgé par un vendeur ne construit pas ce que la section ne lui propose pas. */
	public function testSellerDoesNotWriteTheNature(): void {

		$properties = CustomerLib::getPropertiesUpdate()($this->connectAsForUpdate(FALSE));

		foreach(self::PROPERTIES as $property) {
			$this->assertFalse(in_array($property, $properties), 'vendeur : '.$property.' n\'est pas construite');
		}

		$this->assertTrue(in_array('name', $properties), 'vendeur : le reste de la fiche lui reste modifiable');

	}

	/** Le contrôle sait-il trouver ? L'administrateur, lui, les écrit. */
	public function testAdminWritesTheNature(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);

		// Posé explicitement : setProductAccountActive() écrit dans une statique de processus que le
		// test précédent laisse telle quelle, un test qui la lit sans la poser dépendrait de son rang.
		$this->setProductAccountActive(TRUE);

		$properties = CustomerLib::getPropertiesUpdate()($eCustomer);

		foreach(self::PROPERTIES as $property) {
			$this->assertTrue(in_array($property, $properties), 'admin : '.$property.' est construite');
		}

	}

	/**
	 * Une entreprise individuelle enregistre bien sa déclaration.
	 *
	 * OWNER_S_ACCOUNT_CLASS est un **entier** (Account.s.php:44) là où sa voisine
	 * ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS est une chaîne, et une classe de compte arrive toujours en
	 * chaîne : la comparaison stricte était fausse quoi qu'il arrive, donc aucune entreprise
	 * individuelle ne pouvait déclarer un client, alors que l'écran lui annonçait ce compte-là.
	 *
	 * Le régime se pose sur l'élément plutôt que sur une seconde structure de dev : isIndividual() ne
	 * lit que legalCategory, et le parc de dev n'a donc pas à porter une entreprise individuelle pour
	 * que les deux branches soient éprouvées.
	 */
	public function testIndividualAcceptsTheOwnersAccountAndNothingElse(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);
		$owner = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;

		$this->eStructure['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

		$this->assertTrue(
			CustomerLib::acceptSelfConsumptionAccount($eCustomer, $owner),
			'entreprise individuelle : le compte de l\'exploitant '.$owner.' est accepté'
		);

		$this->assertFalse(
			CustomerLib::acceptSelfConsumptionAccount($eCustomer, self::ASSOCIATE_ACCOUNT),
			'entreprise individuelle : un compte courant d\'associé est refusé'
		);

	}

	/** Le contrôle sait-il trouver ? Hors entreprise individuelle, les deux réponses s'inversent. */
	public function testCompanyAcceptsTheAssociateAccountAndNotTheOwners(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);
		$owner = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;

		$this->eStructure['legalCategory'] = $this->legalCategoryInitial;

		$this->assertTrue(
			CustomerLib::acceptSelfConsumptionAccount($eCustomer, self::ASSOCIATE_ACCOUNT),
			'société : un compte courant d\'associé est accepté'
		);

		$this->assertFalse(
			CustomerLib::acceptSelfConsumptionAccount($eCustomer, $owner),
			'société : le compte de l\'exploitant '.$owner.' est refusé'
		);

	}

	/**
	 * Web et API construisent la même liste, y compris quand elle porte les deux propriétés.
	 *
	 * CustomerApi::testPropertiesUpdateMatchesWeb pose la même égalité, mais sans membre connecté :
	 * il ne l'éprouverait pas sur la branche qui les ajoute. Ici l'administrateur l'atteint.
	 */
	public function testWebAndApiBuildTheSameList(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);

		$this->setProductAccountActive(TRUE);

		$this->assertEquals(
			CustomerLib::getPropertiesUpdate()($eCustomer),
			CustomerLib::getPropertiesUpdate('api')($eCustomer)
		);

	}

	/**
	 * La nature est construite avant le compte qu'elle gouverne, et cet ordre est une contrainte.
	 *
	 * `Customer::accountingAccountNumber.prepare` efface le compte en lisant `$this['accountingNature']`,
	 * que `build()` n'a posée que si la nature précède : il boucle sur `$properties` dans l'ordre reçu
	 * (`framework/core/Data.php:1775`) et le « .set » du cadriciel n'écrit qu'à la fin de chaque rang.
	 * Interverties dans getPropertiesUpdate(), le compte périmé cesserait d'être effacé au retour à
	 * « Vente », en silence.
	 *
	 * Rien d'autre ne le remarquerait : testWebAndApiBuildTheSameList compare deux listes qui
	 * basculeraient ensemble, et le helper build() de SelfConsumptionNature écrit son
	 * propre littéral. C'est ce test qui tient les deux synchrones.
	 *
	 * `array_intersect` conserve l'ordre du premier tableau, donc celui du Lib.
	 */
	public function testNatureIsBuiltBeforeItsCounterpartAccount(): void {

		$eCustomer = $this->connectAsForUpdate(TRUE);

		$this->setProductAccountActive(TRUE);

		$properties = array_values(array_intersect(
			CustomerLib::getPropertiesUpdate()($eCustomer),
			self::PROPERTIES
		));

		$this->assertEquals(self::PROPERTIES, $properties, 'la nature vient avant le compte de contrepartie');

		$this->assertEquals(
			['accountingNature', 'accountingAccountNumber'],
			self::PROPERTIES,
			'et c\'est bien cet ordre-là que le callback attend'
		);

	}

}
?>
