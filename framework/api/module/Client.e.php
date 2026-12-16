<?php
namespace api;

class Client extends ClientElement {

	/* La boucle locale d'un poste (RFC 8252, 7.3), seule adresse de retour admise en http */
	const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

	// La clé API personnelle n'est pas une application tierce : ses accès sont ceux que la page des clés
	// propose (`ApiSetting::PERSONAL_SCOPE_NAMES`), pas un choix de l'écran d'admin. L'application
	// officielle non plus : son script de création pose ses accès, que ses routes supposent.
	#[\Override]
	public function acceptUpdate(): bool {
		return (
			$this['isPersonal'] === FALSE and
			$this['isOfficial'] === FALSE
		);
	}

	public function acceptDisable(): bool {
		return $this['isPersonal'] === FALSE and $this['status'] === Client::ACTIVE;
	}

	public function acceptEnable(): bool {
		return $this['isPersonal'] === FALSE and $this['status'] === Client::DISABLED;
	}

	/**
	 * Les adresses de retour se saisissent une par ligne : la liste garde chaque ligne non vide, une fois.
	 * Partagé avec la demande d'accès (`ClientRequest`), dont les adresses deviennent celles du client à l'accord.
	 */
	public static function castRedirectUris(mixed &$value): bool {

		if(is_string($value) === FALSE) {
			return FALSE;
		}

		$value = array_values(array_unique(array_filter(
			array_map(trim(...), preg_split('/\R/', $value)),
			fn(string $redirectUri) => $redirectUri !== ''
		)));

		return TRUE;

	}

	/**
	 * RFC 6749, 3.1.2 et RFC 8252, 7.3 : une adresse de retour est absolue et sans fragment, en HTTPS, sauf
	 * la boucle locale du poste de développement, que league accepte quel que soit le port.
	 */
	public static function checkRedirectUris(array $redirectUris): bool {

		foreach($redirectUris as $redirectUri) {

			if(filter_var($redirectUri, FILTER_VALIDATE_URL) === FALSE) {
				return FALSE;
			}

			$url = parse_url($redirectUri);

			if(isset($url['fragment'])) {
				return FALSE;
			}

			$isSecure = ($url['scheme'] === 'https');
			$isLoopback = ($url['scheme'] === 'http' and in_array($url['host'], self::LOOPBACK_HOSTS, TRUE));

			if($isSecure === FALSE and $isLoopback === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public static function properties(\PropertyList $l): void {

		$l->property('redirectUris')
			->replaceCast(fn(mixed &$value): bool => self::castRedirectUris($value))
			->addAfterCheck('empty', fn(array $redirectUris): bool => $redirectUris !== [])
			->addAfterCheck('url', fn(array $redirectUris): bool => self::checkRedirectUris($redirectUris));

		$l->property('cScope')
			->replaceCast(function(mixed &$value): bool {

				// Un accès en écriture donne aussi les routes en lecture, comme sur une clé personnelle
				$names = ScopeLib::getNamesWithRead(is_array($value) ? $value : []);
				$value = ScopeLib::getByNames($names);

				return $value->count() === count($names);

			})
			->addAfterCheck('empty', fn(\Collection $cScope): bool => $cScope->notEmpty())
			// Le cast accepte tout nom de la table des scopes, où les anciens noms restent pour les jetons anciens.
			// Avant le set, le client porte encore ses accès enregistrés, et un client à créer n'en porte aucun.
			->addAfterCheck('renamed', function(\Collection $cScope): bool {

				if($this->exists()) {
					$this->expects(['cScope']);
					$cScopeCarried = $this['cScope'];
				} else {
					$cScopeCarried = new \Collection();
				}

				foreach($cScope as $eScope) {

					if(ScopeLib::isOfferedToClient($eScope, $cScopeCarried) === FALSE) {
						return FALSE;
					}

				}

				return TRUE;

			})
			->replaceSet(function(\Collection $cScope): void {
				$this['cScope'] = $cScope;
			});

	}

}
?>
