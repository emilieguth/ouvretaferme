<?php
namespace payment;

/**
 * Wero est un mode de règlement fourni par défaut (décidé le 2026-12-08) : un virement instantané, qui se rapproche en
 * banque et n'entre dans aucun cahier de caisse (`MethodLib::BANK`), qui ne paie pas un fournisseur
 * (`MethodLib::PURCHASE`), et dont la structure saisit à l'écran seulement un numéro de téléphone facultatif, de la
 * même forme que le téléphone d'un client ou de la structure (`Method::phone.format`), et composé comme un numéro
 * français ou international (`Method::phone.number`).
 *
 * Les modes se posent dans une transaction annulée à la fin du test.
 *
 * Lancement : dev/test package=payment file=MethodWero
 */
class MethodWeroTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return Method::model();
	}

	public function testLists(): void {

		$this->assertTrue(in_array(MethodLib::WERO, MethodLib::BANK, TRUE), 'Wero se rapproche en banque');
		$this->assertFalse(in_array(MethodLib::WERO, MethodLib::PURCHASE, TRUE), 'Wero ne paie pas un fournisseur');
		$this->assertFalse(new Method(['fqn' => MethodLib::WERO, 'status' => Method::ACTIVE])->acceptPurchase(), 'un mode Wero actif ne se propose pas pour un achat');
		$this->assertEquals('phone', MethodUi::getIcon(new Method(['fqn' => MethodLib::WERO])), 'Wero a son icône, sans quoi la page des modes lève');

	}

	public function testPropertiesUpdate(): void {

		$getProperties = fn(?string $fqn, ?string $origin = NULL) => MethodLib::getPropertiesUpdate($origin)(new Method([
			'fqn' => $fqn,
			'structure' => new \structure\Structure(['id' => self::STRUCTURE]),
			'cardProvider' => NULL,
		]));

		$this->assertTrue(in_array('phone', $getProperties(MethodLib::WERO), TRUE), 'le numéro se saisit sur le mode Wero');
		$this->assertFalse(in_array('name', $getProperties(MethodLib::WERO), TRUE), 'le mode Wero ne se renomme pas');
		$this->assertFalse(in_array('phone', $getProperties(MethodLib::WERO, 'api'), TRUE), 'l\'API n\'écrit pas le numéro');
		$this->assertFalse(in_array('phone', $getProperties(MethodLib::TRANSFER), TRUE), 'un autre mode fourni n\'a pas de numéro');
		$this->assertFalse(in_array('phone', $getProperties(NULL), TRUE), 'un mode créé par la structure n\'a pas de numéro');

	}

	public function testPhoneFormat(): void {

		foreach(['06 12 34 56 78' => '06 12 34 56 78', '+33 6 12 34 56 78' => '+33 6 12 34 56 78', '0612345678' => '0612345678', '' => NULL] as $phone => $expected) {

			$eMethod = new Method(['fqn' => MethodLib::WERO, 'structure' => new \structure\Structure(['id' => self::STRUCTURE])]);

			$fw = new \FailWatch();
			$eMethod->build(['phone'], ['phone' => (string)$phone]);

			$this->assertTrue($fw->ok(), 'le numéro « '.$phone.' » est accepté, lu : '.json_encode($fw->get()));
			$this->assertEquals($expected, $eMethod['phone'], 'le numéro « '.$phone.' » s\'enregistre tel quel');

		}

		foreach(['06.12.34.56.78', 'au 06 12 34 56 78', '06-12-34-56-78'] as $phone) {

			$eMethod = new Method(['fqn' => MethodLib::WERO, 'structure' => new \structure\Structure(['id' => self::STRUCTURE])]);

			$fw = new \FailWatch();
			$eMethod->build(['phone'], ['phone' => $phone]);

			$this->assertTrue($fw->has('Method::phone.format'), 'le numéro « '.$phone.' » est refusé, lu : '.json_encode($fw->get()));

		}

		foreach(['0666666666666666' => 'seize chiffres', '+3361234' => 'trop court', '6 12 34 56 78' => 'sans le 0'] as $phone => $reason) {

			$eMethod = new Method(['fqn' => MethodLib::WERO, 'structure' => new \structure\Structure(['id' => self::STRUCTURE])]);

			$fw = new \FailWatch();
			$eMethod->build(['phone'], ['phone' => (string)$phone]);

			$this->assertTrue($fw->has('Method::phone.number'), 'le numéro « '.$phone.' » est refusé, '.$reason.', lu : '.json_encode($fw->get()));

		}

	}

	public function testPhoneShown(): void {

		$this->assertEquals('06 12 34 56 78', MethodUi::getPhone(new Method(['fqn' => MethodLib::WERO, 'phone' => '06 12 34 56 78'])), 'le numéro Wero se montre');
		$this->assertEquals(NULL, MethodUi::getPhone(new Method(['fqn' => MethodLib::WERO, 'phone' => NULL])), 'un Wero sans numéro ne montre rien');
		$this->assertEquals(NULL, MethodUi::getPhone(new Method(['fqn' => MethodLib::TRANSFER, 'phone' => '06 12 34 56 78'])), 'un numéro posé sur un autre mode ne se montre pas');

		$this->assertEquals('Wero · 06 12 34 56 78', MethodUi::getNameWithPhone(new Method(['fqn' => MethodLib::WERO, 'name' => 'Wero', 'phone' => '06 12 34 56 78'])), 'le numéro suit le nom, sur la même ligne');
		$this->assertEquals('Wero', MethodUi::getNameWithPhone(new Method(['fqn' => MethodLib::WERO, 'name' => 'Wero', 'phone' => NULL])), 'un Wero sans numéro garde son nom seul');
		$this->assertEquals('Bons &amp; co', MethodUi::getNameWithPhone(new Method(['fqn' => NULL, 'name' => 'Bons & co', 'phone' => NULL])), 'le nom saisi par la structure s\'échappe');

	}

	public function testNameInSentence(): void {

		$this->assertEquals('Wero', MethodUi::getNameInSentence(new Method(['fqn' => MethodLib::WERO, 'name' => 'Wero'])), 'Wero garde sa capitale au fil d\'une phrase');
		$this->assertEquals(MethodUi::getOnlineCardText(), MethodUi::getNameInSentence(new Method(['fqn' => MethodLib::ONLINE_CARD, 'name' => 'Carte bancaire par Stripe'])), 'la carte en ligne garde la marque Stripe');
		$this->assertEquals('virement bancaire', MethodUi::getNameInSentence(new Method(['fqn' => MethodLib::TRANSFER, 'name' => 'Virement bancaire'])), 'un mode fourni prend une minuscule');
		$this->assertEquals('CB', MethodUi::getNameInSentence(new Method(['fqn' => NULL, 'name' => 'CB'])), 'un sigle créé par la structure garde ses capitales');
		$this->assertEquals('chèque vacances', MethodUi::getNameInSentence(new Method(['fqn' => NULL, 'name' => 'Chèque vacances'])), 'un nom commun créé par la structure prend une minuscule');
		$this->assertEquals('B&amp;B', MethodUi::getNameInSentence(new Method(['fqn' => NULL, 'name' => 'B&B'])), 'le nom saisi par la structure s\'échappe');

	}

	public function testCreatedWero(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure de référence') === FALSE) {
			return;
		}

		$create = function(string $name, string $status = Method::ACTIVE) use($eStructure): Method {

			// Un nom qu'une structure a saisi, posé tel quel : `build()` ne juge que sa longueur, que ces noms tiennent
			$eMethod = new Method(['structure' => $eStructure, 'fqn' => NULL, 'name' => $name, 'online' => FALSE, 'status' => $status]);
			MethodLib::create($eMethod);

			return $eMethod;

		};

		$eMethodAccent = $create('Wéro 06 12 34 56 78');
		$eMethodUpper = $create('Paiement WERO');
		$eMethodInactive = $create('wero', Method::INACTIVE);
		$eMethodWord = $create('Werotel');
		$eMethodDeleted = $create('Wero', Method::DELETED);

		$methods = MethodLib::getCreatedWero()->getIds();

		$this->assertTrue(in_array($eMethodAccent['id'], $methods, TRUE), 'un nom accentué est un Wero');
		$this->assertTrue(in_array($eMethodUpper['id'], $methods, TRUE), 'un nom en capitales est un Wero');
		$this->assertTrue(in_array($eMethodInactive['id'], $methods, TRUE), 'un Wero désactivé reste à ranger');
		$this->assertFalse(in_array($eMethodWord['id'], $methods, TRUE), 'un mot qui commence par wero n\'est pas un Wero');
		$this->assertFalse(in_array($eMethodDeleted['id'], $methods, TRUE), 'un Wero supprimé ne compte pas');

	}

	/**
	 * La reprise garde un mode Wero sur lequel un cahier de caisse est ouvert, ou qu'un cahier reçoit, et range les
	 * autres (décidé le 2026-12-09) ; les trois autres arrêts arrêtent toujours, cahier ou non.
	 *
	 * Le mode Wero fourni de la structure se retire dans la transaction : sans lui, le mode créé n'a que son cahier pour
	 * l'écarter du rangement.
	 */
	public function testCreatedWeroGuarded(): void {

		$eStructure = $this->getStructureWithoutReference();

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->hasAccounting(), 'la structure de référence, avec sa comptabilité') === FALSE) {
			return;
		}

		$eMethod = $this->createWero($eStructure, 'Wero');
		$this->assertEquals(['verdict' => MethodLib::WERO_SORT, 'registers' => []], $this->getPlan($eMethod), 'un mode Wero sans cahier se range');

		$eRegister = $this->createRegister($eMethod);
		$this->assertEquals(['verdict' => MethodLib::WERO_GUARD, 'registers' => [$eRegister['id']]], $this->getPlan($eMethod), 'un cahier ouvert sur le mode le garde, sans arrêter la reprise');

	}

	public function testCreatedWeroGuardedWhenReceived(): void {

		$eStructure = $this->getStructureWithoutReference();

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->hasAccounting(), 'la structure de référence, avec sa comptabilité') === FALSE) {
			return;
		}

		$eMethodCard = new Method(['structure' => $eStructure, 'fqn' => NULL, 'name' => 'Carte du terminal', 'online' => FALSE, 'status' => Method::ACTIVE]);
		MethodLib::create($eMethodCard);

		$eRegister = $this->createRegister($eMethodCard);

		$eMethod = $this->createWero($eStructure, 'wero');

		// Le cahier « Carte bancaire » reçoit aussi les règlements du mode
		\cash\RegisterMethodLib::create(new \cash\RegisterMethod(['register' => $eRegister, 'paymentMethod' => $eMethod]));

		$this->assertEquals(['verdict' => MethodLib::WERO_GUARD, 'registers' => [$eRegister['id']]], $this->getPlan($eMethod), 'un mode qu\'un cahier reçoit est gardé');

	}

	public function testCreatedWeroStops(): void {

		$eStructure = $this->getStructureWithoutReference();

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->hasAccounting(), 'la structure de référence, avec sa comptabilité') === FALSE) {
			return;
		}

		$eMethod = $this->createWero($eStructure, 'Wero 1234');

		$this->assertEquals(['verdict' => MethodLib::WERO_STOP, 'registers' => []], $this->getPlan($eMethod), 'des chiffres sans numéro arrêtent la reprise');

		$eRegister = $this->createRegister($eMethod);

		$this->assertEquals(['verdict' => MethodLib::WERO_STOP, 'registers' => [$eRegister['id']]], $this->getPlan($eMethod), 'un cahier n\'écarte pas un autre arrêt');
		$this->assertEquals(['des chiffres sans numéro de téléphone lisible', 'cahiers de caisse '.$eRegister['id']], $this->getPlanOf($eMethod)['problems'], 'l\'arrêt nomme aussi le cahier');

	}

	public function testCreatedWeroStopsWithReference(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->hasAccounting() and MethodLib::getByFqn($eStructure, MethodLib::WERO)->notEmpty(), 'la structure de référence, avec sa comptabilité et le mode Wero fourni') === FALSE) {
			return;
		}

		$eMethod = $this->createWero($eStructure, 'Wero');
		$eRegister = $this->createRegister($eMethod);

		$this->assertEquals(['verdict' => MethodLib::WERO_STOP, 'registers' => [$eRegister['id']]], $this->getPlan($eMethod), 'une structure qui a déjà le mode fourni arrête la reprise, cahier ou non');

	}

	private function getStructureWithoutReference(): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($eStructure->notEmpty()) {

			// Retiré dans la transaction : `MethodLib::delete()` le refuserait s'il avait des règlements, et la reprise
			// compte même un mode fourni supprimé
			Method::model()
				->whereStructure($eStructure)
				->whereFqn(MethodLib::WERO)
				->delete();

		}

		return $eStructure;

	}

	private function createWero(\structure\Structure $eStructure, string $name): Method {

		$eMethod = new Method(['structure' => $eStructure, 'fqn' => NULL, 'name' => $name, 'online' => FALSE, 'status' => Method::ACTIVE]);
		MethodLib::create($eMethod);

		return $eMethod;

	}

	private function createRegister(Method $eMethod): \cash\Register {

		// Le cahier vit dans la base de la structure du mode : branchée ici, le décor ne dépend pas de la base qu'un appel
		// précédent a laissée branchée
		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($eMethod['structure']), migrate: FALSE);

		// Écrit en direct : `RegisterLib::create()` ouvre aussi le compte du cahier dans l'exercice de la structure
		// connectée, et la reprise ne lit du cahier que son mode
		$eRegister = new \cash\Register(['paymentMethod' => $eMethod]);
		\cash\Register::model()->insert($eRegister);

		return $eRegister;

	}

	private function getPlanOf(Method $eMethod): array {

		foreach(MethodLib::getCreatedWeroPlan() as $plan) {
			if($plan['eMethod']->is($eMethod)) {
				return $plan;
			}
		}

		return [];

	}

	private function getPlan(Method $eMethod): array {

		$plan = $this->getPlanOf($eMethod);

		return ($plan === []) ? [] : ['verdict' => $plan['verdict'], 'registers' => $plan['registers']];

	}

	public function testBankAndCash(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure de référence') === FALSE) {
			return;
		}

		$eMethod = MethodLib::getByFqn($eStructure, MethodLib::WERO);

		if($eMethod->empty()) {
			$eMethod = new Method(['structure' => $eStructure, 'fqn' => MethodLib::WERO, 'name' => 'Wero', 'online' => FALSE, 'status' => Method::ACTIVE]);
			MethodLib::create($eMethod);
		} else if($eMethod['status'] !== Method::ACTIVE) {
			$eMethod['status'] = Method::ACTIVE;
			MethodLib::update($eMethod, ['status']);
		}

		$this->assertTrue(MethodLib::getForBank($eStructure)->offsetExists($eMethod['id']), 'Wero se rapproche en banque');
		$this->assertFalse(MethodLib::getForCash($eStructure)->offsetExists($eMethod['id']), 'aucun cahier de caisse ne tient Wero');
		$this->assertFalse(MethodLib::getForPurchase($eStructure)->offsetExists($eMethod['id']), 'Wero ne se propose pas pour un achat');

		$cMethod = MethodLib::getByStructure($eStructure, NULL, FALSE);

		$this->assertTrue(\bank\MethodLib::getByText('VIR INST JEAN MARTIN WERO', $cMethod)->is($eMethod), 'un libellé bancaire Wero propose Wero et non le virement');
		$this->assertEquals(MethodLib::TRANSFER, \bank\MethodLib::getByText('VIR SEPA JEAN MARTIN', $cMethod)['fqn'], 'un virement reste un virement');

	}

}
?>
