<?php
namespace cash;

/**
 * Un mode de règlement désactivé ne se propose plus à la création d'un cahier de caisse, et ne s'y
 * accepte plus.
 *
 * Lot 5g du chantier cahier-de-caisse-sumup, sur un défaut relevé en recette : « Carte bancaire
 * par SumUp » désactivé dans les moyens de règlement apparaissait quand même au formulaire de
 * création. Deux causes, et ce fichier tient les deux :
 *
 * - `MethodLib::getForCash()` filtrait sur `fqn` et jamais sur `status` ;
 * - `Register::properties()` validait `paymentMethod` contre la collection `cPaymentMethod` que la
 *   page posait sur l'élément, donc contre ce que l'appelant avait préparé. La règle recalcule
 *   désormais sa propre collection. `testTheRuleIgnoresWhatTheCallerPrepared()` est le contrôle de
 *   cette autoportance : il éprouve les deux verdicts sans collection posée, puis avec une
 *   collection mensongère, qui ne doit plus rien pouvoir faire passer.
 *
 * Tout le décor est monté dans la transaction : aucune ligne n'est empruntée à la dev, dont le
 * script `sumupMethod` a déjà nettoyé les modes manuels. Seule la structure de référence est
 * empruntée, et la classe de base échoue en la nommant si elle manque.
 *
 * Lancement : dev/test package=cash file=RegisterMethodInactive
 */
class RegisterMethodInactiveTest extends \account\AccountingTest {

	private const FAIL = 'cash\Register::paymentMethod.check';

	public function setUp(): void {

		parent::setUp();

		\structure\Structure::setConnected($this->eStructure);

	}

	/**
	 * Le mémo de MethodLib est effacé par ses écritures, mais pas par le rollback du test : une
	 * méthode qui a créé des modes en laisserait la trace à la suivante.
	 */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache($this->eStructure);

	}

	private function createMethod(string $name, string $status, ?string $fqn = NULL): \payment\Method {

		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => $fqn,
			'name' => $name,
			'online' => FALSE,
			'status' => $status,
		]);

		\payment\MethodLib::create($eMethod);

		return $eMethod;

	}

	/**
	 * Le verdict de la règle seule, sans rien d'autre de construit : `paymentMethod` est la seule
	 * propriété bâtie, donc un refus ne peut venir que d'elle.
	 */
	private function accepts(\payment\Method $eMethod, array $properties = []): bool {

		$eRegister = new Register($properties);

		$fw = new \FailWatch();

		$eRegister->build(['paymentMethod'], ['paymentMethod' => $eMethod['id']]);

		if($fw->ok()) {
			return TRUE;
		}

		$this->assertEquals(self::FAIL, $fw->getLast(), 'le refus porte bien sur le moyen de règlement');

		return FALSE;

	}

	public function testAnInactiveMethodIsNotOffered(): void {

		$eMethodActive = $this->createMethod('RegisterMethodInactive actif', \payment\Method::ACTIVE);
		$eMethodInactive = $this->createMethod('RegisterMethodInactive éteint', \payment\Method::INACTIVE);

		$cMethod = RegisterLib::getPaymentMethods($this->eStructure);

		$this->assertTrue($cMethod->offsetExists($eMethodActive['id']), 'le mode actif est proposé à la création');
		$this->assertFalse($cMethod->offsetExists($eMethodInactive['id']), 'le mode désactivé ne l\'est pas');

		$cMethodForCash = \payment\MethodLib::getForCash($this->eStructure);

		$this->assertTrue($cMethodForCash->offsetExists($eMethodActive['id']), 'getForCash() rend le mode actif');
		$this->assertFalse($cMethodForCash->offsetExists($eMethodInactive['id']), 'et pas le mode désactivé');

	}

	public function testAnInactiveMethodIsRefused(): void {

		$eMethodActive = $this->createMethod('RegisterMethodInactive actif', \payment\Method::ACTIVE);
		$eMethodInactive = $this->createMethod('RegisterMethodInactive éteint', \payment\Method::INACTIVE);

		$cMethod = RegisterLib::getPaymentMethods($this->eStructure);

		$this->assertTrue($this->accepts($eMethodActive, ['cPaymentMethod' => $cMethod]), 'le mode actif est accepté');
		$this->assertFalse($this->accepts($eMethodInactive, ['cPaymentMethod' => $cMethod]), 'le mode désactivé est refusé');

	}

	/**
	 * Le contrôle de l'autoportance, dans les deux sens. Un seul sens ne prouverait rien : une règle
	 * qui rendrait TRUE sans regarder la valeur passerait la moitié acceptante.
	 */
	public function testTheRuleIgnoresWhatTheCallerPrepared(): void {

		$eMethodActive = $this->createMethod('RegisterMethodInactive actif', \payment\Method::ACTIVE);
		$eMethodInactive = $this->createMethod('RegisterMethodInactive éteint', \payment\Method::INACTIVE);

		$this->assertTrue($this->accepts($eMethodActive), 'sans cPaymentMethod posé, le mode actif reste accepté');
		$this->assertFalse($this->accepts($eMethodInactive), 'sans cPaymentMethod posé, le mode désactivé reste refusé');

		// Une collection qui contient le mode éteint : c'est ce qu'une page pouvait poser, et c'est
		// ce que la règle ne doit plus jamais croire.
		$cMethodAll = \payment\MethodLib::getByStructure($this->eStructure, NULL, onlyActive: FALSE);

		$this->assertTrue($cMethodAll->offsetExists($eMethodInactive['id']), 'la collection mensongère contient bien le mode éteint');
		$this->assertFalse($this->accepts($eMethodInactive, ['cPaymentMethod' => $cMethodAll]), 'et elle ne le fait pas passer');

	}

	/**
	 * Le virement n'est pas monté ici : `UNIQUE (structure, fqn)` interdit un second mode du même
	 * `fqn`, et la structure de référence porte déjà le sien.
	 */
	public function testABankMethodIsRefused(): void {

		$eMethodTransfer = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		if($eMethodTransfer->empty() or $eMethodTransfer['status'] !== \payment\Method::ACTIVE) {
			$this->assertFail('décor : la structure #'.static::STRUCTURE.' doit porter un mode « '.\payment\MethodLib::TRANSFER.' » actif');
			return;
		}

		$this->assertFalse($this->accepts($eMethodTransfer), 'un mode bancaire actif reste hors du périmètre de la caisse');

	}

	/**
	 * `deferred()` borne la collection à une structure : un mode d'une autre structure n'y entre
	 * jamais, quel que soit son statut. La règle s'en remet à cette borne plutôt que de la refaire.
	 */
	public function testAMethodOfAnotherStructureIsRefused(): void {

		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$eMethodOther = \payment\Method::model()
			->select(\payment\Method::getSelection())
			->whereStructure($eStructureOther)
			->whereStatus(\payment\Method::ACTIVE)
			->get();

		if($eMethodOther->empty()) {
			$this->assertFail('décor : la structure #'.\structure\FixtureLib::F2.' doit porter un mode actif');
			return;
		}

		$this->assertFalse($this->accepts($eMethodOther), 'un mode actif d\'une autre structure est refusé');

	}

	/**
	 * Le périmètre que la règle recalcule est celui de `RegisterLib::getPaymentMethods()`, et non
	 * celui de `MethodLib::getForCash()` : la réservation d'un mode par un cahier actif en fait
	 * partie, et devient opposable à tout appelant, l'API comprise. Elle ne porte que sur
	 * `online-card` et `sumup-card` ; les espèces, le chèque, la carte et les modes libres restent
	 * proposés à un second cahier.
	 */
	public function testAMethodReservedByAnotherRegisterIsRefused(): void {

		$eMethodStripe = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::ONLINE_CARD);

		if($eMethodStripe->empty() or $eMethodStripe['status'] !== \payment\Method::ACTIVE) {
			$this->assertFail('décor : la structure #'.static::STRUCTURE.' doit porter un mode « '.\payment\MethodLib::ONLINE_CARD.' » actif');
			return;
		}

		foreach(RegisterLib::getActive()->find(fn($e) => $e['paymentMethod']->is($eMethodStripe)) as $eRegisterExisting) {
			$eRegisterExisting['status'] = Register::INACTIVE;
			RegisterLib::update($eRegisterExisting, ['status']);
		}

		// La réservation seule est éprouvée : la banque importée lève l'autre refus d'un cahier Stripe
		RegisterFixtureTest::createCashflow(\bank\Cashflow::CREDIT, 12.0, 'VIR DECOR RESERVATION');

		$this->assertTrue($this->accepts($eMethodStripe), 'sans cahier actif dessus, le mode est accepté');

		$eRegister = new Register([
			'paymentMethod' => $eMethodStripe,
			'color' => '#000000',
			'hasAccounts' => FALSE,
			'accountNumber' => NULL,
			'bankAccountNumber' => NULL,
		]);

		RegisterLib::create($eRegister);

		$this->assertFalse($this->accepts($eMethodStripe), 'un cahier actif le réserve, un second ne peut plus le prendre');

	}

	/**
	 * Le refus était inatteignable depuis le formulaire, donc son message n'existait pas et le
	 * `match` d'AlertUi tombait sur `default => null`. Il est atteignable depuis ce lot.
	 */
	public function testTheRefusalHasAMessage(): void {

		$this->assertTrue(AlertUi::getError('Register::paymentMethod.check') !== NULL, 'le refus du mode de règlement porte un message');

	}

	/**
	 * Le geste « Ouvrir mon cahier de caisse » de l'onboarding ne laisse aucun choix de moyen : il
	 * crée sur les espèces. Éteintes, il n'a plus rien à proposer.
	 */
	public function testTheOnboardingGestureFollowsTheCashMethod(): void {

		$eMethodCash = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);

		if($eMethodCash->empty()) {
			$this->assertFail('décor : la structure #'.static::STRUCTURE.' doit porter un mode « '.\payment\MethodLib::CASH.' »');
			return;
		}

		foreach(RegisterLib::getActive()->find(fn($e) => $e['paymentMethod']->is($eMethodCash)) as $eRegisterExisting) {
			$eRegisterExisting['status'] = Register::INACTIVE;
			RegisterLib::update($eRegisterExisting, ['status']);
		}

		$eMethodCash['status'] = \payment\Method::ACTIVE;
		\payment\MethodLib::update($eMethodCash, ['status']);

		$this->assertTrue(\company\OnboardingLib::acceptRegister($this->eStructure), 'espèces actives : le geste se propose');

		$eMethodCash['status'] = \payment\Method::INACTIVE;
		\payment\MethodLib::update($eMethodCash, ['status']);

		$this->assertFalse(\company\OnboardingLib::acceptRegister($this->eStructure), 'espèces éteintes : le geste ne se propose plus');

	}

	/**
	 * Le geste du produit en entier, et non la seule règle : la liste réelle des propriétés du Lib,
	 * l'origine `create` que pose ModulePage, puis l'écriture. `accepts()` ne construit que
	 * `paymentMethod` — il ne dirait rien si une autre propriété faisait tomber le formulaire, ni si
	 * un cahier partait en base malgré le refus.
	 */
	public function testTheCreateGestureWritesNothingOnAnInactiveMethod(): void {

		$eMethodActive = $this->createMethod('RegisterMethodInactive actif', \payment\Method::ACTIVE);
		$eMethodInactive = $this->createMethod('RegisterMethodInactive éteint', \payment\Method::INACTIVE);

		$countBefore = Register::model()->count();

		$this->assertFalse($this->createLikeThePage($eMethodInactive), 'le mode désactivé est refusé par le geste de création');
		$this->assertEquals($countBefore, Register::model()->count(), 'et aucun cahier n\'est écrit');

		$this->assertTrue($this->createLikeThePage($eMethodActive), 'le mode actif passe le même geste');
		$this->assertEquals($countBefore + 1, Register::model()->count(), 'et le cahier est écrit');

	}

	/**
	 * `RegisterLib::getPropertiesUpdate()` ne porte pas `paymentMethod` : la règle ne se rejoue donc
	 * jamais sur un cahier déjà ouvert, et éteindre le mode après coup ne le condamne pas.
	 */
	public function testAnExistingRegisterSurvivesItsMethodBeingTurnedOff(): void {

		$eMethod = $this->createMethod('RegisterMethodInactive actif', \payment\Method::ACTIVE);

		$this->assertTrue($this->createLikeThePage($eMethod), 'le cahier s\'ouvre sur un mode actif');

		$eMethod['status'] = \payment\Method::INACTIVE;
		\payment\MethodLib::update($eMethod, ['status']);

		$eRegister = RegisterLib::getActive()->find(fn($e) => $e['paymentMethod']->is($eMethod))->first();

		$this->assertTrue($eRegister !== NULL, 'le cahier reste actif et se lit');

		$fw = new \FailWatch();

		$propertiesUpdate = RegisterLib::getPropertiesUpdate();

		$eRegister->build($propertiesUpdate($eRegister), [
			'color' => '#123456',
			'hasAccounts' => FALSE,
			'accountNumber' => NULL,
			'bankAccountNumber' => NULL,
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), 'et il se modifie encore, le mode éteint n\'étant pas reconstruit');

	}

	/**
	 * La séquence de ModulePage::doCreate() : la liste du Lib, l'origine `create`, puis l'écriture
	 * seulement si rien n'a échoué.
	 */
	private function createLikeThePage(\payment\Method $eMethod): bool {

		$eRegister = new Register();

		$fw = new \FailWatch();

		$eRegister->build(RegisterLib::getPropertiesCreate()($eRegister), [
			'color' => '#ab12cd',
			'hasAccounts' => FALSE,
			'accountNumber' => NULL,
			'bankAccountNumber' => NULL,
			'paymentMethod' => $eMethod['id']
		], new \PropertyList('create'));

		if($fw->ok()) {

			RegisterLib::create($eRegister);

			return TRUE;

		}

		$this->assertEquals(self::FAIL, $fw->getLast(), 'le refus du geste porte bien sur le moyen de règlement');

		return FALSE;

	}

}
?>
