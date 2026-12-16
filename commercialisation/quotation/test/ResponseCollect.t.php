<?php
namespace quotation;

/**
 * La page publique d'un réseau ne s'ouvre que sur une collecte (lot saisie-collecte du 13/10/2026).
 *
 * L'adresse d'une collecte est `/reseau/{fqn}/releves-de-prix/{hash}`. Ce que le test tient :
 * 1. un hash inconnu rend la 404, sans retomber sur une autre collecte ;
 * 2. un lien déjà parti par mail, `?collect=<jeton>`, est redirigé pour de bon vers l'adresse par hash ;
 * 3. l'adresse du réseau seule conduit à la collecte ouverte, par une redirection temporaire, et
 *    ne rend aucun formulaire quand il n'y en a pas ;
 * 4. le lien d'une collecte terminée dit qu'elle l'est, sans grille ;
 * 5. aucune écriture ne passe hors d'une collecte ouverte, que le formulaire la nomme ou non.
 *
 * Décor : `ResponseRouteTest`, le réseau G3 et sa collecte ouverte dans la transaction.
 *
 * Lancement : dev/test package=quotation file=ResponseCollect
 */
class ResponseCollectTest extends ResponseRouteTest {

	private function getCommunity(): \structure\Community {
		return \structure\CommunityLib::getByStructure($this->getNetwork());
	}

	private function getPathCommunity(): string {
		return 'reseau/'.$this->getCommunity()['fqn'].'/releves-de-prix';
	}

	/**
	 * 1. Un hash que le réseau ne porte pas.
	 */
	public function testUnknownHashIsNotFound(): void {

		[$action, $data] = $this->callRoute('GET', $this->getPath(), new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], [$action, $this->viewPath], 'le hash de la collecte ouvre sa page');
		$this->assertEquals($this->eCollect['id'], $data->eCollect['id'], 'sur sa grille');

		[$action] = $this->callRoute('GET', $this->getPathCommunity().'/zzzzz', new \user\User());

		$this->assertEquals([\ViewAction::class, '/error:404'], [$action, $this->viewPath], 'un hash inconnu rend la 404, alors même qu\'une collecte est ouverte');

	}

	/**
	 * 2. Le lien d'un mail parti avant le lot.
	 */
	public function testAnOldTokenIsRedirectedToTheHash(): void {

		$token = str_repeat('z', 30);

		// Sans build() ni Lib : plus aucun chemin du produit n'écrit de jeton, et c'est une
		// collecte d'avant le lot que le décor demande.
		Collect::model()->update($this->eCollect, ['token' => $token]);

		[$action, $url] = $this->callRoute('GET', $this->getPathCommunity(), new \user\User(), ['collect' => $token]);

		$this->assertEquals(
			[\PermanentRedirectAction::class, ResponseUi::urlCollect($this->getCommunity(), $this->eCollect)],
			[$action, $url],
			'l\'ancien lien est redirigé pour de bon vers l\'adresse par hash, sans garder son jeton'
		);

		[$action, $url] = $this->callRoute('GET', $this->getPathCommunity(), new \user\User(), ['collect' => $token, 'step' => 'structure']);

		$this->assertEquals(
			[\PermanentRedirectAction::class, ResponseUi::urlCollect($this->getCommunity(), $this->eCollect).'?step=structure'],
			[$action, $url],
			'et ce que l\'adresse portait d\'autre voyage avec lui'
		);

	}

	/**
	 * 3 et 4. L'adresse du réseau seule, puis le lien d'une collecte terminée.
	 */
	public function testTheNetworkAddressLeadsToTheOpenCollect(): void {

		[$action, $url] = $this->callRoute('GET', $this->getPathCommunity(), new \user\User());

		$this->assertEquals(
			[\RedirectAction::class, ResponseUi::urlCollect($this->getCommunity(), $this->eCollect)],
			[$action, $url],
			'l\'adresse du réseau conduit à la collecte ouverte'
		);

		CollectLib::close($this->eCollect);

		[$action, $data] = $this->callRoute('GET', $this->getPathCommunity(), new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], [$action, $this->viewPath], 'sans collecte ouverte, elle rend la page du réseau');
		$this->assertTrue($data->eCollect->empty(), 'sans collecte');
		$this->assertFalse($data->collectClosed, 'et sans prétendre qu\'un relevé vient de se terminer');

		[$action, $data] = $this->callRoute('GET', $this->getPath(), new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], [$action, $this->viewPath], 'le lien de la collecte terminée s\'ouvre encore');
		$this->assertTrue($data->eCollect->empty(), 'sans collecte où répondre');
		$this->assertTrue($data->collectClosed, 'et dit que le relevé est terminé');

	}

	/**
	 * 5. Une écriture ne connait que la collecte ouverte que son formulaire nomme.
	 *
	 * Le formulaire porte le hash de la collecte dont il a rendu la grille. Un envoi sans lui ne
	 * retombe pas sur la collecte ouverte du moment : il écrirait dans une grille que la ferme
	 * n'a pas vue.
	 */
	public function testNothingIsWrittenOutsideAnOpenCollect(): void {

		$eStructureCommunity = $this->getNetwork();

		foreach(['doPrices', 'doStructure'] as $name) {

			// `doStructure` renvoie à la grille tant qu'aucun prix n'attend : le refus se lit après.
			\session\SessionLib::set(new \ReflectionMethod(ResponseLib::class, 'getSessionKey')->invoke(NULL, $eStructureCommunity), ['1_private' => '2.50']);

			try {

				$this->assertEquals(
					[\FailAction::class, 'Collect::closed'],
					$this->callRoute('POST', $this->getPath(':'.$name), new \user\User()),
					$name.' refuse un envoi qui ne nomme aucune collecte'
				);

				$this->assertEquals(
					[\FailAction::class, 'Collect::closed'],
					$this->callRoute('POST', $this->getPath(':'.$name), new \user\User(), [], ['collect' => 'zzzzz']),
					$name.' refuse une collecte inconnue'
				);

			} finally {
				ResponseLib::clearPending($eStructureCommunity);
			}

		}

		// Le refus tient bien à la collecte : nommée et ouverte, l'envoi arrive aux contrôles de la grille.
		$this->assertTrue(
			[\FailAction::class, 'Collect::closed'] !== $this->callRoute('POST', $this->getPath(':doPrices'), new \user\User(), [], $this->getCollectPost()),
			'doPrices laisse passer la collecte ouverte que son formulaire nomme'
		);

		ResponseLib::clearPending($eStructureCommunity);

		CollectLib::close($this->eCollect);

		foreach(['doPrices', 'doStructure'] as $name) {

			\session\SessionLib::set(new \ReflectionMethod(ResponseLib::class, 'getSessionKey')->invoke(NULL, $eStructureCommunity), ['1_private' => '2.50']);

			try {

				$this->assertEquals(
					[\FailAction::class, 'Collect::closed'],
					$this->callRoute('POST', $this->getPath(':'.$name), new \user\User(), [], $this->getCollectPost()),
					$name.' refuse la collecte une fois terminée'
				);

			} finally {
				ResponseLib::clearPending($eStructureCommunity);
			}

		}

		$this->assertEquals(0, Response::model()->whereCommunity($eStructureCommunity)->whereName('LIKE', 'zzTest%')->count(), 'et aucune réponse ne s\'est écrite');

	}

	/**
	 * 7. Un retour arrière après la clôture mène au bloc de la collecte terminée, celle que le lien
	 * nomme, et non à l'adresse du réseau, ni à la grille d'une autre collecte ouverte.
	 */
	public function testAStepLinkKeepsTheClosedCollect(): void {

		CollectLib::close($this->eCollect);

		$urlClosed = ResponseUi::urlCollect($this->getCommunity(), $this->eCollect).'?step=prices';

		$this->assertEquals(
			[\RedirectAction::class, $urlClosed],
			$this->callRoute('POST', $this->getPath(':doStructure'), new \user\User(), [], $this->getCollectPost()),
			'« Votre ferme » sans prix en attente renvoie à la grille de la collecte nommée, qui dira qu\'elle est terminée'
		);

		[$action, $data] = $this->callRoute('GET', $this->getPath(), new \user\User(), ['step' => 'prices']);

		$this->assertEquals(\ViewAction::class, $action, 'le témoin : la page du lien s\'affiche');
		$this->assertTrue($data->collectClosed, 'avec le bloc de la collecte terminée');
		$this->assertEquals($this->eCollect['id'], $data->eCollectLink['id'], 'et ses liens d\'étape nomment encore cette collecte');

	}

}
?>
