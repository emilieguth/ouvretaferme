<?php
namespace amap;

/**
 * Où mène la réponse du bureau à une demande d'adhésion quand l'adresse qui l'a ouverte se ferme :
 * la page entière et la demande déjà tranchée.
 *
 * Ce qui s'y prouve :
 * 1. la page entière poste l'origine de l'écran qui a ouvert la réponse, l'accueil du bureau ou la
 *    page des demandes, et `doAccept` comme `doRefuse` y mènent avec leur succès, en 302 ; une origine
 *    inconnue mène à la page des demandes ; le panneau se recharge comme avant ;
 * 2. la lecture `accept` d'une demande acceptée, et la lecture `refuse` d'une demande refusée, mènent
 *    à l'écran d'origine, sans message ; l'origine ne se pose qu'en page entière ;
 * 3. `accept` sur une demande refusée, et `refuse` sur une demande acceptée, gardent leur refus :
 *    chaque lecture ne mène à l'écran d'origine que sur le statut que sa paire écrit ;
 * 4. une demande non confirmée, et une demande tranchée quand le formulaire est éteint, gardent leur
 *    refus, la réponse n'écrivant que des demandes confirmées d'un formulaire allumé.
 *
 * Les adresses attendues s'écrivent à la main : un test qui reprend la fonction qu'il juge reste vert
 * quand elle change.
 *
 * Décor : `MembershipRequestFixtureTest`, le formulaire allumé sans champ facultatif, et des demandes
 * déposées et confirmées par le chemin du produit.
 *
 * Lancement : dev/test package=amap file=MembershipRequestAnswerClosed
 */
class MembershipRequestAnswerClosedTest extends MembershipRequestFixtureTest {

	const FOUND = 'HTTP/1.1 302 Found';

	public function testTheAnswerLandsOnTheScreenItsOriginNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->answerScene();

		foreach([
			'accept' => ['amap/membershipRequest:doAccept', [], 'MembershipRequest::accepted', MembershipRequest::ACCEPTED],
			'refuse' => ['amap/membershipRequest:doRefuse', ['refusedReason' => 'Plus de place cette saison'], 'MembershipRequest::refused', MembershipRequest::REFUSED]
		] as $answer => [$path, $input, $success, $status]) {

			$query = '?success='.urlencode('amap\\'.$success);

			$eMembershipRequest = $this->request($eStructure, $answer.'-list');

			$this->assertEquals(
				[\RedirectAction::class, '/ferme/'.$this->amap.'/demandes'.$query, self::FOUND],
				$this->actionOutcome($path, ['id' => $eMembershipRequest['id'], 'origin' => 'list'] + $input),
				$answer.' : la réponse en page entière depuis la page des demandes n\'y mène pas avec le succès'
			);

			$this->assertEquals($status, $this->status($eMembershipRequest), $answer.' : la réponse en page entière n\'est pas écrite');

			$eMembershipRequest = $this->request($eStructure, $answer.'-dashboard');

			$this->assertEquals(
				[\RedirectAction::class, '/ferme/'.$this->amap.'/tableau-de-bord'.$query, self::FOUND],
				$this->actionOutcome($path, ['id' => $eMembershipRequest['id'], 'origin' => 'dashboard'] + $input),
				$answer.' : la réponse en page entière depuis l\'accueil du bureau n\'y mène pas avec le succès'
			);

			$eMembershipRequest = $this->request($eStructure, $answer.'-forged');

			$this->assertEquals(
				[\RedirectAction::class, '/ferme/'.$this->amap.'/demandes'.$query, self::FOUND],
				$this->actionOutcome($path, ['id' => $eMembershipRequest['id'], 'origin' => 'zz'] + $input),
				$answer.' : une origine inconnue ne mène pas à la page des demandes'
			);

			$eMembershipRequest = $this->request($eStructure, $answer.'-panel');

			$this->assertEquals(
				[\ReloadAction::class, $success, NULL],
				$this->actionOutcome($path, ['id' => $eMembershipRequest['id']] + $input),
				$answer.' : la réponse en panneau ne se recharge plus avec son succès'
			);

			$this->assertEquals($status, $this->status($eMembershipRequest), $answer.' : la réponse en panneau n\'est pas écrite');

		}

	}

	public function testTheReopenedAnswerLandsOnTheScreenItsOriginNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->answerScene();

		$eMembershipRequestAccepted = $this->request($eStructure, 'reopened-accept');
		$eMembershipRequestRefused = $this->request($eStructure, 'reopened-refuse');

		foreach(['accept' => $eMembershipRequestAccepted, 'refuse' => $eMembershipRequestRefused] as $answer => $eMembershipRequest) {

			$path = 'amap/membershipRequest:'.$answer;

			$this->assertEquals('list', $this->origin($path, $eMembershipRequest, [], 'http'), $answer.' : la page entière ne nomme pas la page des demandes par défaut');
			$this->assertEquals('dashboard', $this->origin($path, $eMembershipRequest, ['origin' => 'dashboard'], 'http'), $answer.' : la page entière ne garde pas l\'origine de son lien');
			$this->assertEquals('list', $this->origin($path, $eMembershipRequest, ['origin' => 'zz'], 'http'), $answer.' : la page entière garde une origine inconnue');
			$this->assertEquals(NULL, $this->origin($path, $eMembershipRequest, ['origin' => 'dashboard'], 'ajax'), $answer.' : le panneau poste une origine');

		}

		$this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequestAccepted['id']]);
		$this->executePage('amap/membershipRequest:doRefuse', ['id' => $eMembershipRequestRefused['id'], 'refusedReason' => 'Plus de place cette saison']);

		foreach(['accept' => $eMembershipRequestAccepted, 'refuse' => $eMembershipRequestRefused] as $answer => $eMembershipRequest) {

			$this->assertEquals(
				[\RedirectAction::class, '/ferme/'.$this->amap.'/demandes', self::FOUND],
				$this->actionOutcome('amap/membershipRequest:'.$answer, ['id' => $eMembershipRequest['id']], 'GET'),
				$answer.' : la lecture d\'une demande tranchée ne mène pas à la page des demandes'
			);

			$this->assertEquals(
				[\RedirectAction::class, '/ferme/'.$this->amap.'/tableau-de-bord', self::FOUND],
				$this->actionOutcome('amap/membershipRequest:'.$answer, ['id' => $eMembershipRequest['id'], 'origin' => 'dashboard'], 'GET'),
				$answer.' : la lecture d\'une demande tranchée depuis l\'accueil du bureau n\'y mène pas'
			);

		}

	}

	public function testTheOtherAnswerKeepsItsRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->answerScene();

		$eMembershipRequestAccepted = $this->request($eStructure, 'crossed-accept');
		$eMembershipRequestRefused = $this->request($eStructure, 'crossed-refuse');

		$this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequestAccepted['id']]);
		$this->executePage('amap/membershipRequest:doRefuse', ['id' => $eMembershipRequestRefused['id'], 'refusedReason' => 'Plus de place cette saison']);

		$this->assertEquals([MembershipRequest::ACCEPTED, MembershipRequest::REFUSED], [$this->status($eMembershipRequestAccepted), $this->status($eMembershipRequestRefused)], 'témoin : les deux réponses ne sont pas écrites');

		$this->assertEquals(
			[[\NotExpectedAction::class, 'acceptAccept', NULL], [\NotExpectedAction::class, 'acceptRefuse', NULL]],
			[
				$this->actionOutcome('amap/membershipRequest:accept', ['id' => $eMembershipRequestRefused['id']], 'GET'),
				$this->actionOutcome('amap/membershipRequest:refuse', ['id' => $eMembershipRequestAccepted['id']], 'GET')
			],
			'la lecture de l\'autre réponse sur une demande tranchée ne refuse plus la réponse'
		);

	}

	public function testAnUnconfirmedOrSwitchedOffRequestKeepsItsRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->answerScene();

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathCreate(), $this->input($this->fields('unconfirmed'))), 'témoin : la demande n\'est pas reçue');

		$eMembershipRequestUnconfirmed = $this->lastRequest($eStructure);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->assertEquals(
			[[\NotExpectedAction::class, 'acceptAccept', NULL], [\NotExpectedAction::class, 'acceptRefuse', NULL]],
			[
				$this->actionOutcome('amap/membershipRequest:accept', ['id' => $eMembershipRequestUnconfirmed['id']], 'GET'),
				$this->actionOutcome('amap/membershipRequest:refuse', ['id' => $eMembershipRequestUnconfirmed['id']], 'GET')
			],
			'la lecture d\'une demande non confirmée ne refuse plus la réponse'
		);

		$eMembershipRequestAccepted = $this->request($eStructure, 'off-accept');
		$eMembershipRequestRefused = $this->request($eStructure, 'off-refuse');

		$this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequestAccepted['id']]);
		$this->executePage('amap/membershipRequest:doRefuse', ['id' => $eMembershipRequestRefused['id'], 'refusedReason' => 'Plus de place cette saison']);

		$this->configure($eStructure, features: ['membership'], fields: []);

		$this->assertEquals(
			[[\NotExpectedAction::class, 'acceptAccept', NULL], [\NotExpectedAction::class, 'acceptRefuse', NULL]],
			[
				$this->actionOutcome('amap/membershipRequest:accept', ['id' => $eMembershipRequestAccepted['id']], 'GET'),
				$this->actionOutcome('amap/membershipRequest:refuse', ['id' => $eMembershipRequestRefused['id']], 'GET')
			],
			'la lecture d\'une demande tranchée sous un formulaire éteint ne refuse plus la réponse'
		);

	}

	/** Le formulaire allumé, sans champ facultatif. */
	private function answerScene(): \structure\Structure {

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure, fields: []);

		return $this->getStructure($this->amap);

	}

	/** Une demande déposée et confirmée par le foyer, que le bureau tranche ensuite. */
	private function request(\structure\Structure $eStructure, string $name): MembershipRequest {

		$eMembershipRequest = $this->receive($eStructure, $this->fields($name));

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		return $eMembershipRequest;

	}

	/** Une adresse par demande : une adresse déjà en attente n'en crée pas d'autre. */
	private function fields(string $name): array {
		return ['email' => 'zztest.answer-'.$name.'@example.org'];
	}

	private function origin(string $path, MembershipRequest $eMembershipRequest, array $get, string $requestedWith): ?string {
		return $this->readOrigin($path, ['id' => $eMembershipRequest['id']] + $get, $requestedWith, fn(\stdClass $data) => $data->e->offsetExists('origin') ? $data->e['origin'] : 'aucune propriété');
	}

	private function status(MembershipRequest $eMembershipRequest): string {
		return MembershipRequest::model()->whereId($eMembershipRequest['id'])->getValue('status');
	}

}
?>
