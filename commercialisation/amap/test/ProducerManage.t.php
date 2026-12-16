<?php
namespace amap;

/**
 * L'autorisation de gérer les contrats d'un producteur en son nom (`Producer.manage`) : la demande du
 * bureau, la réponse de la structure qui livre, et ce que chaque état ouvre ou ferme à la composition
 * (`Contract::canCompose()`).
 *
 * Ce qui s'y prouve :
 * 1. une demande n'est pas un accord : ni le bureau ni le référent ne composent, le bureau n'accorde pas
 *    lui-même, et une seconde demande est refusée ; le courriel part à la structure ;
 * 2. la structure refuse une demande, l'accepte ou retire l'accord, et seul l'accord d'une demande
 *    prévient la personne qui l'a faite, ou l'AMAP si elle n'administre plus l'AMAP ou n'a plus de compte ;
 * 3. la structure accorde à tout moment, le lendemain d'un refus compris, le délai ne retenant que le
 *    bureau ;
 * 4. le retrait vaut dès la requête suivante ;
 * 5. un rattachement retiré ou une structure fermée referment le geste sous l'autorisation ;
 * 6. retirer le rattachement efface l'autorisation, et le réactiver ne la rend pas, mais un refus reste,
 *    avec le délai qui court sur lui, et une demande en cours garde sa date, sans quoi le bureau la
 *    renverrait aussitôt ;
 * 7. le bureau ne redemande qu'après 30 jours, après un refus comme après un retrait ;
 * 8. le bureau retire l'autorisation, ce qui prévient la structure et fait courir le délai ;
 * 9. le bureau annule une demande en attente sans prévenir personne, le délai courant depuis la demande ;
 * 10. le bureau relance une demande en attente une fois par jour, par le courriel de la demande, et le délai
 *     court depuis la relance ;
 * 11. un retrait, une annulation ou une relance partis d'une page restée ouverte rendent leur alerte sans rien
 *     écrire ;
 * 12. ces trois gestes sont au bureau de l'AMAP du rattachement seul ;
 * 13. la carte de la demande accepte ou refuse en un clic, sans confirmation à franchir, et seulement
 *     pour qui peut répondre.
 *
 * Le demandeur est `userEmployee`, passé administrateur de l'AMAP, et non `USER` : les cas de la
 * personne sortie du bureau et du compte fermé écrivent sur son compte, et celui de `USER` n'est pas
 * un compte de test.
 *
 * Décor : `ComposeFixtureTest`, l'autorisation non accordée, et l'AMAP sans adhérent (`seedAmapBlank()`), dont
 * le bureau ne doit rien pouvoir sur ce rattachement.
 *
 * Lancement : dev/test package=amap file=ProducerManage
 */
class ProducerManageTest extends ComposeFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testRequestIsNotAGrant(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(FALSE);

		$eProducer = $this->producer($eContract);
		$input = ['id' => $eProducer['id']];

		$this->connectAs(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/producer:doRequestManage', $input), 'la demande du bureau est refusée');

		$eProducerRead = $this->read($eProducer);

		$this->assertEquals(Producer::REQUESTED, $eProducerRead['manage'], 'la demande ne s\'écrit pas');
		$this->assertEquals(self::USER, $eProducerRead['manageRequestedBy']['id'], 'la demande ne garde pas qui l\'a faite');

		foreach([self::USER => 'bureau', $this->userEmployee => 'référent'] as $user => $actor) {

			$this->connectAs($user);

			$this->assertFalse(ContractLib::getById($eContract['id'])->canCompose(), 'le '.$actor.' compose sur une demande en attente');

		}

		$this->connectAs(self::USER);

		[$route, [$routeInput, $method, $right]] = ['doCreateProduct', $this->getComposeRoutes($eContract, $eContractProduct, $eProductFree)['doCreateProduct']];
		$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/contract:'.$route, $routeInput, $method), 'le bureau ajoute une ligne sur une demande en attente');

		$this->assertEquals([\NotAllowedAction::class, 'canUpdateManage'], $this->executePage('amap/producer:doUpdateManage', $input + ['manage' => Producer::GRANTED]), 'le bureau accorde lui-même sa demande');
		$this->assertEquals([\FailAction::class, 'Producer::manageRequest'], $this->executePage('amap/producer:doRequestManage', $input), 'une seconde demande, partie d\'une page restée ouverte, ne rend pas l\'alerte');

		// Le courriel, par le Lib que la route appelle : l'action de la route ne porte pas le rattachement.
		$this->reset($eProducer);

		$eProducerRead = $this->read($eProducer);
		ProducerLib::requestManage($eProducerRead);

		$eStructureFirst = \structure\StructureLib::getById($this->structureFirst);
		$eStructureAmap = \structure\StructureLib::getById($this->amap);

		$this->assertEquals(1, count($eProducerRead['mailsNotified']), 'la demande ne prévient pas la structure, ou la prévient deux fois');

		[$to, [, $text], $replyTo] = $eProducerRead['mailsNotified'][0];

		$this->assertEquals($eStructureFirst['legalEmail'], $to, 'la demande n\'est pas envoyée à l\'adresse de la structure');
		$this->assertEquals($eStructureAmap['legalEmail'], $replyTo, 'la réponse à la demande ne va pas à l\'AMAP');
		$this->assertTrue(str_contains($text, \Lime::getUrl().ProducerUi::urlDelivery($eStructureFirst, $eProducerRead)), 'la demande ne mène pas à l\'onglet Paramétrage de l\'AMAP');

	}

	public function testProducerAnswers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();

		$this->connectAs($this->userProducer);

		// Sans demande, ni refus ni demande écrite par la structure.
		foreach([Producer::REFUSED, Producer::REQUESTED] as $manage) {
			$this->assertEquals([\FailAction::class, 'Producer::manage.answer'], $this->executePage('amap/producer:doUpdateManage', ['id' => $eProducer['id'], 'manage' => $manage]), 'la structure écrit '.$manage.' sans demande en cours');
		}

		$eUserRequester = $this->getUser($this->userEmployee);
		$eStructureFirst = \structure\StructureLib::getById($this->structureFirst);
		$eStructureAmap = \structure\StructureLib::getById($this->amap);

		// L'accord d'une demande prévient le demandeur.
		$this->request($eProducer);

		$eProducerRead = $this->answer($eProducer, Producer::GRANTED);

		$this->assertEquals(Producer::GRANTED, $eProducerRead['manage'], 'l\'accord ne s\'écrit pas');
		$this->assertTrue($this->read($eProducer)['manageAnsweredAt'] !== NULL, 'l\'accord ne se date pas');
		$this->assertEquals([[$eUserRequester['email'], $eStructureFirst['legalEmail']]], $this->recipients($eProducerRead), 'l\'accord ne prévient pas la personne qui a demandé, avec la réponse à la structure');
		$this->assertTrue(str_contains($this->text($eProducerRead), 'la demande que vous avez faite le'), 'l\'accord ne s\'adresse pas à la personne qui a demandé');

		// Le retrait n'envoie rien.
		$eProducerRead = $this->answer($eProducer, Producer::NONE);

		$this->assertEquals(Producer::NONE, $this->read($eProducer)['manage'], 'le retrait ne s\'écrit pas');
		$this->assertEquals([], $eProducerRead['mailsNotified'], 'le retrait envoie un courriel');

		// Le refus d'une demande n'envoie rien.
		$this->reset($eProducer);
		$this->request($eProducer);

		$eProducerRead = $this->answer($eProducer, Producer::REFUSED);

		$this->assertEquals(Producer::REFUSED, $this->read($eProducer)['manage'], 'le refus ne s\'écrit pas');
		$this->assertEquals([], $eProducerRead['mailsNotified'], 'le refus envoie un courriel');

		// Le demandeur sorti du bureau : l'accord prévient l'AMAP.
		$this->reset($eProducer);
		$this->request($eProducer);

		$eMember = \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereStructure($this->amap)
			->whereUser($this->userEmployee)
			->get();
		$eMember['structure'] = $this->getStructure($this->amap);

		// Retiré par un autre administrateur : `MemberLib::delete()` refuse qu'on se retire soi-même.
		$this->connectAs(self::USER);

		$fw = new \FailWatch();

		\structure\MemberLib::delete($eMember);

		$this->assertTrue($fw->ok() and \structure\MemberLib::isAdmin($eUserRequester, $eStructureAmap) === FALSE, 'le demandeur n\'est pas sorti du bureau, l\'épreuve ne distinguerait rien');

		$eProducerRead = $this->answer($eProducer, Producer::GRANTED);

		$this->assertEquals(Producer::GRANTED, $this->read($eProducer)['manage'], 'l\'accord ne s\'écrit pas quand le demandeur a quitté le bureau');
		$this->assertEquals([[$eStructureAmap['legalEmail'], $eStructureFirst['legalEmail']]], $this->recipients($eProducerRead), 'l\'accord prévient un demandeur qui a quitté le bureau');
		$this->assertTrue(str_contains($this->text($eProducerRead), 'la demande faite le') and str_contains($this->text($eProducerRead), 'par le bureau'), 'l\'accord envoyé à l\'AMAP s\'adresse à la personne qui a demandé');

		// Le compte du demandeur fermé : l'accord prévient l'AMAP.
		$this->bureau();
		$this->reset($eProducer);
		$this->request($eProducer);

		// Écrit hors de `build()` : la fermeture d'un compte passe par son propre parcours, que le cas
		// n'éprouve pas, et seul l'état du compte au moment de l'accord compte ici.
		$eUserRequester['status'] = \user\User::CLOSED;
		\user\User::model()->select(['status'])->update($eUserRequester);

		$eProducerRead = $this->answer($eProducer, Producer::GRANTED);

		$this->assertEquals(Producer::GRANTED, $this->read($eProducer)['manage'], 'l\'accord ne s\'écrit pas quand le compte du demandeur est fermé');
		$this->assertEquals([[$eStructureAmap['legalEmail'], $eStructureFirst['legalEmail']]], $this->recipients($eProducerRead), 'l\'accord prévient un compte fermé');

	}

	public function testTheRequestCardAnswersInOneClick(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();
		$this->reset($eProducer);
		$this->request($eProducer);

		$this->connectAs($this->userProducer);

		// Le rattachement comme l'onglet Paramétrage le lit (`ProducerLib::getByProducer()`).
		$eProducerRead = ProducerLib::getByProducer(\structure\StructureLib::getById($this->structureFirst))[$eProducer['id']];

		$card = ProducerUi::getManageRequest($eProducerRead);

		// La carte répond en un clic, sans fenêtre de confirmation, par la route qui enregistre la réponse.
		foreach([Producer::GRANTED, Producer::REFUSED] as $manage) {
			$this->assertTrue(str_contains($card, 'data-ajax="/amap/producer:doUpdateManage" post-id="'.$eProducerRead['id'].'" post-manage="'.$manage.'"'), 'la carte ne répond pas '.$manage.' à la demande');
		}

		$this->assertFalse(str_contains($card, 'data-confirm'), 'l\'accord demande encore une confirmation que la carte rend inutile');

		// Qui lit sans pouvoir répondre lit la carte sans ses boutons.
		$this->connectAs(self::USER);

		$this->assertFalse(str_contains(ProducerUi::getManageRequest($eProducerRead), 'doUpdateManage'), 'la carte offre de répondre à qui ne le peut pas');

	}

	public function testProducerGrantsAtAnyTime(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();

		$this->setClock('2026-12-01 10:00:00');

		// Depuis NONE, sans demande.
		$eProducerRead = $this->answer($eProducer, Producer::GRANTED);

		$this->assertEquals(Producer::GRANTED, $this->read($eProducer)['manage'], 'la structure n\'accorde pas sans demande');
		$this->assertEquals([], $eProducerRead['mailsNotified'], 'un accord sans demande envoie un courriel');
		$this->assertBureauComposes($eContract, TRUE, 'depuis un accord sans demande');

		// Depuis REFUSED, le lendemain du refus.
		$this->reset($eProducer);
		$this->request($eProducer);
		$this->answer($eProducer, Producer::REFUSED);

		$this->setClock('2026-12-02 10:00:00');

		$this->assertFalse($this->read($eProducer)->acceptRequestManage(), 'le bureau redemande le lendemain d\'un refus, l\'épreuve ne distinguerait rien');

		$eProducerRead = $this->answer($eProducer, Producer::GRANTED);

		$this->assertEquals(Producer::GRANTED, $this->read($eProducer)['manage'], 'la structure n\'accorde pas le lendemain de son refus');
		$this->assertTrue($this->read($eProducer)['manageRequestedBy']->notEmpty(), 'la demande refusée a perdu son auteur, l\'épreuve ne distinguerait rien');
		$this->assertEquals([], $eProducerRead['mailsNotified'], 'un accord après un refus prévient une demande déjà close');
		$this->assertBureauComposes($eContract, TRUE, 'depuis un refus');

		// Depuis NONE, le lendemain d'un retrait.
		$this->answer($eProducer, Producer::NONE);

		$this->setClock('2026-12-03 10:00:00');

		$this->answer($eProducer, Producer::GRANTED);

		$this->assertEquals(Producer::GRANTED, $this->read($eProducer)['manage'], 'la structure n\'accorde pas le lendemain d\'un retrait');
		$this->assertBureauComposes($eContract, TRUE, 'depuis un retrait');

	}

	public function testWithdrawIsReadOnTheNextRequest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractProduct, $eProductFree] = $this->composeScene(TRUE);

		$eProducer = $this->producer($eContract);

		$this->assertBureauComposes($eContract, TRUE, 'sous l\'autorisation');

		$this->connectAs($this->userProducer);
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/producer:doUpdateManage', ['id' => $eProducer['id'], 'manage' => Producer::NONE]), 'la structure ne retire pas son accord');

		foreach([self::USER => 'bureau', $this->userEmployee => 'référent'] as $user => $actor) {

			$this->connectAs($user);

			$this->assertFalse(ContractLib::getById($eContract['id'])->canCompose(), 'le '.$actor.' compose encore après le retrait');

			[$input, $method, $right] = $this->getComposeRoutes($eContract, $eContractProduct, $eProductFree)['doCreateProduct'];
			$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage('amap/contract:doCreateProduct', $input, $method), 'le '.$actor.' ajoute une ligne après le retrait');

		}

	}

	public function testBureauBranchClosedOnStatus(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(TRUE);

		$eProducer = $this->producer($eContract);

		// Écrit hors de `ProducerLib::archive()`, qui remettrait l'autorisation à NONE : le cas éprouvé est
		// l'état du rattachement seul, l'autorisation encore posée.
		$eProducer['status'] = Producer::ARCHIVED;
		Producer::model()->select(['status'])->update($eProducer);

		$this->assertNobodyComposes($eContract, 'un rattachement retiré');

		// Le rattachement rendu actif hors de `build()`, comme il a été retiré juste avant.
		$eProducer['status'] = Producer::ACTIVE;
		Producer::model()->select(['status'])->update($eProducer);

		$this->assertBureauComposes($eContract, TRUE, 'de nouveau actif, l\'épreuve ne distinguerait rien');

		// Écrit hors de `build()` : la fermeture d'une structure a son propre parcours, que le cas n'éprouve
		// pas, et seul l'état de la structure compte ici.
		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eStructureFirst['status'] = \structure\Structure::CLOSED;
		\structure\Structure::model()->select(['status'])->update($eStructureFirst);

		$this->assertNobodyComposes($eContract, 'une structure fermée');

	}

	public function testArchiveThenRestoreWithoutManage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(TRUE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->connectAs(self::USER);

		ProducerLib::archive($eProducer);

		$eProducerRead = $this->read($eProducer);

		$this->assertEquals(Producer::NONE, $eProducerRead['manage'], 'le retrait du rattachement garde l\'autorisation');
		$this->assertEquals(NULL, $eProducerRead['manageAnsweredAt'], 'le retrait du rattachement garde la date d\'une réponse');

		ProducerLib::restore($eProducerRead);

		$eProducerRead = $this->read($eProducer);

		$this->assertEquals(Producer::ACTIVE, $eProducerRead['status'], 'la réactivation ne rend pas le rattachement actif, l\'épreuve ne distinguerait rien');
		$this->assertEquals(Producer::NONE, $eProducerRead['manage'], 'la réactivation rend l\'autorisation');
		$this->assertBureauComposes($eContract, FALSE, 'après la réactivation');

	}

	public function testArchiveKeepsRefusalBound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();

		$this->setClock('2026-12-01 10:00:00');

		$this->request($eProducer);
		$this->answer($eProducer, Producer::REFUSED);

		$this->setClock('2026-12-02 10:00:00');

		$this->connectAs(self::USER);

		ProducerLib::archive($this->read($eProducer));
		ProducerLib::restore($this->read($eProducer));

		$eProducerRead = $this->read($eProducer);

		$this->assertEquals(Producer::ACTIVE, $eProducerRead['status'], 'la réactivation ne rend pas le rattachement actif, l\'épreuve ne distinguerait rien');
		$this->assertEquals(Producer::REFUSED, $eProducerRead['manage'], 'retirer puis réactiver le rattachement efface le refus');
		$this->assertEquals('2026-12-01 10:00:00', $eProducerRead['manageAnsweredAt'], 'retirer puis réactiver le rattachement efface la date du refus, que la fiche dit');
		$this->assertFalse($eProducerRead->acceptRequestManage(), 'retirer puis réactiver le rattachement rouvre la demande le lendemain d\'un refus');

	}

	public function testArchiveKeepsRequestBound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();

		$this->setClock('2026-12-01 10:00:00');

		$this->request($eProducer);

		$this->setClock('2026-12-02 10:00:00');

		$this->connectAs(self::USER);

		ProducerLib::archive($this->read($eProducer));
		ProducerLib::restore($this->read($eProducer));

		$eProducerRead = $this->read($eProducer);

		$this->assertEquals(Producer::ACTIVE, $eProducerRead['status'], 'la réactivation ne rend pas le rattachement actif, l\'épreuve ne distinguerait rien');
		$this->assertEquals(Producer::NONE, $eProducerRead['manage'], 'retirer puis réactiver le rattachement laisse la demande en cours');
		$this->assertEquals(NULL, $eProducerRead['manageAnsweredAt'], 'retirer le rattachement écrit une réponse que la structure n\'a pas donnée');
		$this->assertFalse($eProducerRead->acceptRequestManage(), 'retirer puis réactiver le rattachement renvoie la demande le lendemain');
		$this->assertEquals('2026-12-31 10:00:00', $eProducerRead->getManageRequestAvailableAt(), 'le délai ne court pas depuis la demande close par le retrait');

		$this->answer($eProducer, Producer::GRANTED);

		$this->assertEquals(Producer::GRANTED, $this->read($eProducer)['manage'], 'la structure n\'accorde pas après une demande close par le retrait');

	}

	public function testAnswerAfterLeavingAlerts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();
		$this->request($eProducer);

		$this->connectAs(self::USER);

		ProducerLib::archive($this->read($eProducer));

		$this->connectAs($this->userProducer);

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Producer::manage.archived'], $this->executePage('amap/producer:doUpdateManage', ['id' => $eProducer['id'], 'manage' => Producer::GRANTED]), 'une réponse partie d\'une page restée ouverte après le départ ne rend pas l\'alerte');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la réponse laisse une transaction ouverte');
		$this->assertEquals(Producer::NONE, $this->read($eProducer)['manage'], 'la réponse s\'écrit sur un rattachement retiré');

	}

	public function testRequestBound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();

		foreach([Producer::REFUSED => 'un refus', Producer::NONE => 'un retrait'] as $manage => $case) {

			$this->reset($eProducer);

			$this->setClock('2026-12-01 10:00:00');

			$this->request($eProducer);

			if($manage === Producer::NONE) {
				$this->answer($eProducer, Producer::GRANTED);
			}

			$this->answer($eProducer, $manage);

			$this->setClock('2026-12-30 10:00:00');
			$this->assertFalse($this->read($eProducer)->acceptRequestManage(), 'le bureau redemande 29 jours après '.$case);

			$this->setClock('2026-12-31 10:00:00');
			$this->assertTrue($this->read($eProducer)->acceptRequestManage(), 'le bureau ne redemande pas 30 jours après '.$case);

		}

	}

	public function testBureauRemovesGrant(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();

		$this->setClock('2026-11-20 10:00:00');

		$this->request($eProducer);
		$this->answer($eProducer, Producer::GRANTED);

		$this->assertBureauComposes($eContract, TRUE, 'sous l\'autorisation, l\'épreuve ne distinguerait rien');

		$this->setClock('2026-12-01 10:00:00');

		$this->connectAs(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/producer:doRemoveManage', ['id' => $eProducer['id']]), 'le bureau ne retire pas l\'autorisation');

		$eProducerRead = $this->read($eProducer);

		$this->assertEquals(Producer::NONE, $eProducerRead['manage'], 'le retrait du bureau ne s\'écrit pas');
		$this->assertEquals('2026-12-01 10:00:00', $eProducerRead['manageAnsweredAt'], 'le retrait du bureau ne se date pas');
		$this->assertEquals(self::USER, $eProducerRead['manageAnsweredBy']['id'], 'le retrait du bureau ne garde pas qui l\'a fait');
		$this->assertEquals('2026-11-20 10:00:00', $eProducerRead['manageRequestedAt'], 'le retrait du bureau efface la demande d\'origine');
		$this->assertEquals($this->userEmployee, $eProducerRead['manageRequestedBy']['id'], 'le retrait du bureau efface l\'auteur de la demande');

		$this->assertNobodyComposes($eContract, 'un retrait du bureau');

		$this->setClock('2026-12-30 10:00:00');
		$this->connectAs(self::USER);
		$this->assertEquals([\FailAction::class, 'Producer::manageRequest'], $this->executePage('amap/producer:doRequestManage', ['id' => $eProducer['id']]), 'le bureau redemande 29 jours après son retrait');

		$this->setClock('2026-12-31 10:00:00');
		$this->assertTrue($this->read($eProducer)->acceptRequestManage(), 'le bureau ne redemande pas 30 jours après son retrait');

		// Le courriel, par le Lib que la route appelle : l'action de la route ne porte pas le rattachement.
		$this->answer($eProducer, Producer::GRANTED);

		$this->connectAs(self::USER);

		$eProducerRead = $this->read($eProducer);
		ProducerLib::removeManage($eProducerRead);

		$eStructureFirst = \structure\StructureLib::getById($this->structureFirst);
		$eStructureAmap = \structure\StructureLib::getById($this->amap);

		$this->assertEquals([[$eStructureFirst['legalEmail'], $eStructureAmap['legalEmail']]], $this->recipients($eProducerRead), 'le retrait du bureau ne prévient pas la structure une fois, avec la réponse à l\'AMAP');
		$this->assertTrue(str_contains($this->text($eProducerRead), \Lime::getUrl().ProducerUi::urlDelivery($eStructureFirst, $eProducerRead)), 'le retrait du bureau ne mène pas à l\'onglet Paramétrage de l\'AMAP');

	}

	public function testBureauCancelsRequest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->bureau();

		$this->setClock('2026-12-01 10:00:00');

		$this->request($eProducer);

		$this->setClock('2026-12-02 10:00:00');

		$this->connectAs(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/producer:doCancelManage', ['id' => $eProducer['id']]), 'le bureau n\'annule pas sa demande');

		$eProducerRead = $this->read($eProducer);

		$this->assertEquals(Producer::NONE, $eProducerRead['manage'], 'l\'annulation ne s\'écrit pas');
		$this->assertEquals('2026-12-01 10:00:00', $eProducerRead['manageRequestedAt'], 'l\'annulation efface la date de la demande');
		$this->assertEquals($this->userEmployee, $eProducerRead['manageRequestedBy']['id'], 'l\'annulation efface l\'auteur de la demande');
		$this->assertEquals(NULL, $eProducerRead['manageAnsweredAt'], 'l\'annulation écrit une réponse que la structure n\'a pas donnée');
		$this->assertEquals('2026-12-31 10:00:00', $eProducerRead->getManageRequestAvailableAt(), 'le délai ne court pas depuis la demande annulée');

		// Aucun courriel, par le Lib que la route appelle.
		$this->reset($eProducer);
		$this->request($eProducer);

		$this->connectAs(self::USER);

		$eProducerRead = $this->read($eProducer);
		ProducerLib::cancelManage($eProducerRead);

		$this->assertEquals(Producer::NONE, $this->read($eProducer)['manage'], 'l\'annulation par le Lib ne s\'écrit pas, l\'épreuve ne distinguerait rien');
		$this->assertEquals([], $eProducerRead['mailsNotified'], 'l\'annulation envoie un courriel');

	}

	public function testBureauRemindsOncePerDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);
		$input = ['id' => $eProducer['id']];

		$this->bureau();

		$this->setClock('2026-12-01 10:00:00');

		$this->request($eProducer);

		$this->setClock('2026-12-01 18:00:00');

		$this->connectAs(self::USER);

		$this->assertEquals([\FailAction::class, 'Producer::manageRemindedToday'], $this->executePage('amap/producer:doRemindManage', $input), 'une relance le jour de la demande ne rend pas l\'alerte');
		$this->assertEquals('2026-12-01 10:00:00', $this->read($eProducer)['manageRequestedAt'], 'une relance le jour de la demande s\'écrit');

		$this->setClock('2026-12-02 09:00:00');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/producer:doRemindManage', $input), 'le bureau ne relance pas le lendemain de la demande');

		$eProducerRead = $this->read($eProducer);

		$this->assertEquals(Producer::REQUESTED, $eProducerRead['manage'], 'la relance change l\'état de la demande');
		$this->assertEquals('2026-12-02 09:00:00', $eProducerRead['manageRequestedAt'], 'la relance ne reporte pas la date de la demande');
		$this->assertEquals(self::USER, $eProducerRead['manageRequestedBy']['id'], 'la relance ne garde pas qui l\'a faite');

		$this->setClock('2026-12-02 17:00:00');

		$this->assertEquals([\FailAction::class, 'Producer::manageRemindedToday'], $this->executePage('amap/producer:doRemindManage', $input), 'une seconde relance le même jour ne rend pas l\'alerte');
		$this->assertEquals('2026-12-02 09:00:00', $this->read($eProducer)['manageRequestedAt'], 'une seconde relance le même jour s\'écrit');

		// Le courriel, par le Lib que la route appelle : celui de la demande, tel quel.
		$this->setClock('2026-12-03 10:00:00');

		$eProducerRead = $this->read($eProducer);
		ProducerLib::remindManage($eProducerRead);

		$eStructureFirst = \structure\StructureLib::getById($this->structureFirst);
		$eStructureAmap = \structure\StructureLib::getById($this->amap);

		$this->assertEquals([[$eStructureFirst['legalEmail'], $eStructureAmap['legalEmail']]], $this->recipients($eProducerRead), 'la relance ne prévient pas la structure une fois, avec la réponse à l\'AMAP');
		$this->assertEquals(
			MailUi::getManageRequestedMail($eStructureAmap, $eStructureFirst, \Lime::getUrl().ProducerUi::urlDelivery($eStructureFirst, $eProducerRead)),
			$eProducerRead['mailsNotified'][0][1],
			'la relance n\'envoie pas le courriel de la demande'
		);

		// Une annulation après la relance : le délai court depuis la relance.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/producer:doCancelManage', $input), 'le bureau n\'annule pas une demande relancée');
		$this->assertEquals('2027-01-02 10:00:00', $this->read($eProducer)->getManageRequestAvailableAt(), 'le délai d\'une annulation ne court pas depuis la relance');

	}

	public function testStaleBureauGesturesAlert(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(FALSE, designate: FALSE);

		$eProducer = $this->producer($eContract);

		$this->setClock('2026-12-01 10:00:00');

		$cases = [
			['doRemoveManage', 'manageRemove', Producer::NONE, Producer::ACTIVE, FALSE],
			['doRemoveManage', 'manageRemove', Producer::REFUSED, Producer::ACTIVE, FALSE],
			['doRemoveManage', 'manageRemove', Producer::REQUESTED, Producer::ACTIVE, FALSE],
			['doRemoveManage', 'manageRemove', Producer::GRANTED, Producer::ARCHIVED, FALSE],
			['doCancelManage', 'manageCancel', Producer::GRANTED, Producer::ACTIVE, FALSE],
			['doCancelManage', 'manageCancel', Producer::NONE, Producer::ACTIVE, FALSE],
			['doCancelManage', 'manageCancel', Producer::REFUSED, Producer::ACTIVE, FALSE],
			['doCancelManage', 'manageCancel', Producer::REQUESTED, Producer::ARCHIVED, FALSE],
			['doRemindManage', 'manageRemind', Producer::GRANTED, Producer::ACTIVE, FALSE],
			['doRemindManage', 'manageRemind', Producer::NONE, Producer::ACTIVE, FALSE],
			['doRemindManage', 'manageRemind', Producer::REFUSED, Producer::ACTIVE, FALSE],
			['doRemindManage', 'manageRemind', Producer::REQUESTED, Producer::ARCHIVED, FALSE],
			['doRemindManage', 'manageRemind', Producer::REQUESTED, Producer::ACTIVE, TRUE],
		];

		$eStructureFirst = $this->getStructure($this->structureFirst);

		foreach($cases as [$route, $fail, $manage, $status, $closed]) {

			$case = $route.' sur '.$manage.($status === Producer::ARCHIVED ? ', rattachement retiré' : '').($closed ? ', structure fermée' : '');

			// Écrit hors de `build()` : l'état que le geste trouve en base, changé depuis l'ouverture de la page,
			// est le cas éprouvé, quel que soit le parcours qui l'aurait écrit.
			$eProducer['manage'] = $manage;
			$eProducer['status'] = $status;
			$eProducer['manageRequestedAt'] = '2026-11-20 10:00:00';
			$eProducer['manageRequestedBy'] = $this->getUser($this->userEmployee);
			$eProducer['manageAnsweredAt'] = NULL;
			$eProducer['manageAnsweredBy'] = new \user\User();
			Producer::model()
				->select(['manage', 'status', 'manageRequestedAt', 'manageRequestedBy', 'manageAnsweredAt', 'manageAnsweredBy'])
				->update($eProducer);

			// Écrit hors de `build()` : la fermeture d'une structure a son propre parcours, que le cas n'éprouve
			// pas, et seul l'état de la structure compte ici.
			$eStructureFirst['status'] = $closed ? \structure\Structure::CLOSED : \structure\Structure::ACTIVE;
			\structure\Structure::model()->select(['status'])->update($eStructureFirst);

			$this->forgetSeed();
			$this->connectAs(self::USER);

			$eProducerBefore = $this->read($eProducer);
			$states = \ModuleModel::getTransactionStates();

			$this->assertEquals([\FailAction::class, 'Producer::'.$fail], $this->executePage('amap/producer:'.$route, ['id' => $eProducer['id']]), $case.' ne rend pas l\'alerte');
			$this->assertEquals($states, \ModuleModel::getTransactionStates(), $case.' laisse une transaction ouverte');

			$eProducerAfter = $this->read($eProducer);

			$this->assertEquals(
				$eProducerBefore->extracts(['manage', 'manageRequestedAt', 'manageAnsweredAt']),
				$eProducerAfter->extracts(['manage', 'manageRequestedAt', 'manageAnsweredAt']),
				$case.' écrit'
			);

			// Aucun courriel, par le Lib que la route appelle.
			$fw = new \FailWatch();

			match($route) {
				'doRemoveManage' => ProducerLib::removeManage($eProducerAfter),
				'doCancelManage' => ProducerLib::cancelManage($eProducerAfter),
				'doRemindManage' => ProducerLib::remindManage($eProducerAfter)
			};

			$this->assertTrue($fw->has('Producer::'.$fail), $case.' ne lève pas son alerte par le Lib');
			$this->assertEquals([], $eProducerAfter['mailsNotified'], $case.' envoie un courriel');

		}

	}

	public function testOnlyTheBureauRunsItsGestures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->composeScene(TRUE);

		$eProducer = $this->producer($eContract);

		$eStructureAmapBlank = $this->getStructure($this->amapBlank);

		$routes = [
			'doRemoveManage' => Producer::GRANTED,
			'doCancelManage' => Producer::REQUESTED,
			'doRemindManage' => Producer::REQUESTED,
		];

		$this->setClock('2026-12-01 10:00:00');

		foreach($routes as $route => $manage) {

			// Écrit hors de `build()` : l'état où le bureau réussirait le geste, pour que seul le droit refuse.
			$eProducer['manage'] = $manage;
			$eProducer['manageRequestedAt'] = '2026-11-20 10:00:00';
			Producer::model()->select(['manage', 'manageRequestedAt'])->update($eProducer);

			foreach([$this->userEmployee => 'le référent', $this->userProducer => 'la structure qui livre'] as $user => $actor) {

				$this->connectAs($user);

				// Le référent ne gère aucune des deux structures : le rattachement ne s'ouvre pas pour lui.
				$this->assertEquals($user === $this->userEmployee ? \NotExistsAction::class : \NotAllowedAction::class, $this->executePage('amap/producer:'.$route, ['id' => $eProducer['id']])[0], $actor.' joue '.$route);

			}

			$this->assertEquals($manage, $this->read($eProducer)['manage'], 'un refus de '.$route.' a écrit');

		}

		// Sans `build()` : l'étape `status.can` n'admet un statut posé à la main que pour un fantôme, et le test
		// éprouve ce que reçoit un administrateur déjà entré au bureau de l'autre AMAP.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureAmapBlank,
			'role' => \structure\RoleLib::getOne($eStructureAmapBlank, 'admin'),
			'status' => \structure\Member::IN
		]));

		$this->assertTrue(\structure\MemberLib::isAdmin($this->getUser($this->userEmployee), $eStructureAmapBlank), 'témoin : le référent n\'est pas entré au bureau de l\'autre AMAP');

		foreach($routes as $route => $manage) {

			// Écrit hors de `build()`, comme plus haut : l'état où le bureau de cette AMAP réussirait le geste.
			$eProducer['manage'] = $manage;
			Producer::model()->select(['manage'])->update($eProducer);

			$this->connectAs($this->userEmployee);

			$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/producer:'.$route, ['id' => $eProducer['id']])[0], 'le bureau d\'une autre AMAP joue '.$route);
			$this->assertEquals($manage, $this->read($eProducer)['manage'], 'un refus de '.$route.' au bureau d\'une autre AMAP a écrit');

		}

		// Témoin : le bureau de l'AMAP du rattachement joue le même geste.
		$this->connectAs(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/producer:doRemindManage', ['id' => $eProducer['id']]), 'témoin : le bureau de l\'AMAP ne relance pas');

	}

	/** `userEmployee` administrateur de l'AMAP, par le chemin de `Bureau.t.php`, quand il ne l'est pas déjà. */
	private function bureau(): void {

		$eStructureAmap = $this->getStructure($this->amap);

		if(\structure\MemberLib::isAdmin($this->getUser($this->userEmployee), $eStructureAmap)) {
			return;
		}

		// Sans `build()` : l'étape `status.can` n'admet un statut posé à la main que pour un fantôme, et le
		// test éprouve ce que reçoit un membre du bureau, pas l'invitation qui l'y fait entrer.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'admin'),
			'status' => \structure\Member::IN
		]));

	}

	/** La demande de `userEmployee`, par la route du bureau. */
	private function request(Producer $eProducer): void {

		$this->connectAs($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/producer:doRequestManage', ['id' => $eProducer['id']]), 'la demande du bureau est refusée');

	}

	/** La réponse de la structure, par le Lib que la route appelle, pour lire ce que l'élément rapporte. */
	private function answer(Producer $eProducer, string $manage): Producer {

		$this->connectAs($this->userProducer);

		$eProducerRead = $this->read($eProducer);

		$fw = new \FailWatch();

		ProducerLib::answerManage($eProducerRead, $manage);

		$this->assertTrue($fw->ok(), 'la réponse '.$manage.' est refusée depuis '.$this->read($eProducer)['manage']);

		return $eProducerRead;

	}

	/**
	 * Le rattachement remis au point de départ, l'autorisation jamais demandée. Écrit hors de `build()` :
	 * aucune réponse de la structure ne remet les dates à vide, seul le retrait du rattachement le fait,
	 * et le cas suivant part d'un rattachement neuf.
	 */
	private function reset(Producer $eProducer): void {

		$eProducer['manage'] = Producer::NONE;
		$eProducer['manageRequestedAt'] = NULL;
		$eProducer['manageRequestedBy'] = new \user\User();
		$eProducer['manageAnsweredAt'] = NULL;
		$eProducer['manageAnsweredBy'] = new \user\User();

		Producer::model()
			->select(['manage', 'manageRequestedAt', 'manageRequestedBy', 'manageAnsweredAt', 'manageAnsweredBy'])
			->update($eProducer);

	}

	private function read(Producer $eProducer): Producer {

		$eProducerRead = Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

		$eProducerRead['amap'] = \structure\StructureLib::getById($eProducerRead['amap']);

		return $eProducerRead;

	}

	/** Le texte du seul courriel que l'élément rapporte. */
	private function text(Producer $eProducer): string {
		return $eProducer['mailsNotified'][0][1][1];
	}

	/** Les destinataires et adresses de réponse des courriels que l'élément rapporte. */
	private function recipients(Producer $eProducer): array {
		return array_map(fn(array $mail) => [$mail[0], $mail[2]], $eProducer['mailsNotified']);
	}

	private function assertBureauComposes(Contract $eContract, bool $expected, string $case): void {

		$this->connectAs(self::USER);

		$this->assertEquals($expected, ContractLib::getById($eContract['id'])->canCompose(), 'le bureau '.($expected ? 'ne compose pas' : 'compose').' '.$case);

	}

	private function assertNobodyComposes(Contract $eContract, string $case): void {

		foreach([self::USER => 'bureau', $this->userEmployee => 'référent'] as $user => $actor) {

			$this->connectAs($user);

			$this->assertFalse(ContractLib::getById($eContract['id'])->canCompose(), 'le '.$actor.' compose sur '.$case);

		}

	}

}
?>
