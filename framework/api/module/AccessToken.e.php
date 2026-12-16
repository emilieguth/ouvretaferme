<?php
namespace api;

class AccessToken extends AccessTokenElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

	public function canRevoke(): bool {

		$eStructure = \structure\Structure::getConnected();
		$eUserOnline = \user\ConnectionLib::getOnline();

		return (
			$eStructure->notEmpty() and
			$eUserOnline->notEmpty() and
			$this['user']->is($eUserOnline) and
			$this['reference'] === $eStructure['id']
		);

	}

	public function acceptRevoke(): bool {

		return ($this['revoked'] === FALSE);

	}

	public function assertRevoke(): bool {

		return ($this->canRevoke() and $this->acceptRevoke());

	}

	/**
	 * Le jeton d'une application officielle sert une personne et ne porte aucune structure : chaque appel
	 * nomme la sienne. La réponse se lit sur le client et jamais sur une référence vide, qui dit aussi
	 * qu'aucune n'a encore été posée (`AccessTokenRepositoryLib`).
	 */
	public function isOfficial(): bool {

		$this->expects(['client' => ['isOfficial']]);

		return $this['client']['isOfficial'];

	}

	/**
	 * La règle « clé personnelle seule » des webhooks : seule une clé créée par l'équipe d'une structure, encore
	 * valable, lit une ressource pour un envoi. Le jeton d'une application tierce vit une heure et celui d'une
	 * application officielle ne porte aucune structure. Ne dit rien de la structure ni des scopes de la clé.
	 */
	public function acceptWebhook(): bool {

		$this->expects([
			'revoked', 'expiryDateTime',
			'client' => ['isPersonal', 'isOfficial']
		]);

		return (
			$this['revoked'] === FALSE and
			$this['expiryDateTime'] > \Clock::datetime() and
			$this['client']['isPersonal'] and
			$this['client']['isOfficial'] === FALSE
		);

	}

	/**
	 * Le premier jeton de la connexion, qui la nomme : celui que ce jeton désigne, ou ce jeton lui-même quand il
	 * ouvre la connexion ou qu'il est né avant que les jetons portent leur origine.
	 */
	public function getOrigin(): AccessToken {

		$this->expects(['origin']);

		return $this['origin']->notEmpty() ? $this['origin'] : $this;

	}

	public static function properties(\PropertyList $l): void {

		// Le schéma admet un nom vide pour le jeton d'une application tierce, qu'aucun écran n'affiche
		// (`AccessTokenRepositoryLib::persistNewAccessToken()`) : seule une clé personnelle exige le sien.
		$l->property('name')
			->addAfterCheck('empty', function(?string $name): bool {

				$this->expects(['client' => ['isPersonal']]);

				return ($name !== NULL or $this['client']['isPersonal'] === FALSE);

			});

	}

}
?>
