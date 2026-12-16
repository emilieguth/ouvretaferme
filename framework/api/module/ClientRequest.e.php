<?php
namespace api;

/**
 * Une demande d'identifiants OAuth, déposée par un compte dont l'adresse est vérifiée, celle à laquelle
 * l'équipe répond. Le demandeur relit ses demandes ; l'équipe les relit toutes et seule les décide (lot 2).
 */
class ClientRequest extends ClientRequestElement {

	#[\Override]
	public function canCreate(): bool {

		$this->expects(['user']);

		return (
			$this['user']->notEmpty() and
			$this['user']->isVerified()
		);

	}

	/**
	 * `is()` tient deux éléments vides pour égaux : la règle ne vaut que parce que `user` est obligatoire
	 * au schéma, une demande sans demandeur ne pouvant exister.
	 */
	#[\Override]
	public function canRead(): bool {

		$this->expects(['user']);

		$eUserOnline = \user\ConnectionLib::getOnline();

		return (
			\user\ConnectionLib::isSuper() or
			$this['user']->is($eUserOnline)
		);

	}

	/**
	 * Le demandeur a un message de l'équipe à lire. Dates à la seconde : un message de la seconde de la
	 * lecture reste non lu jusqu'à la suivante, plutôt que lu pour toujours.
	 */
	public function isRequesterUnread(): bool {

		$this->expects(['teamSentAt', 'requesterReadAt']);

		return (
			$this['teamSentAt'] !== NULL and
			($this['requesterReadAt'] === NULL or $this['teamSentAt'] >= $this['requesterReadAt'])
		);

	}

	#[\Override]
	public function canUpdate(): bool {
		return \user\ConnectionLib::isSuper();
	}

	/**
	 * L'état avant la transaction de la décision : `ClientRequestLib::accept()` et `refuse()` le relisent sous
	 * verrou, deux membres de l'équipe pouvant décider ensemble.
	 */
	public function acceptDecide(): bool {

		$this->expects(['status']);

		return $this['status'] === ClientRequest::WAITING;

	}

	#[\Override]
	public function canDelete(): bool {
		return \user\ConnectionLib::isSuper();
	}

	private static function checkScheme(string $url): bool {
		return in_array(strtolower(parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], TRUE);
	}

	public static function properties(\PropertyList $l): void {

		// Les adresses deviennent celles du client à l'accord : elles passent le même contrôle que lui, et une
		// demande refuse en plus localhost. RFC 8252, 8.3 le déconseille, et league n'apparie une adresse en
		// localhost qu'au port exact (`RedirectUriValidator::isLoopbackUri()`), quand 127.0.0.1 et [::1] valent
		// pour tout port. L'équipe garde localhost à la création d'un client, où une application l'emploie déjà.
		$l->property('redirectUris')
			->replaceCast(fn(mixed &$value): bool => Client::castRedirectUris($value))
			->addAfterCheck('empty', fn(array $redirectUris): bool => $redirectUris !== [])
			->addAfterCheck('url', fn(array $redirectUris): bool => Client::checkRedirectUris($redirectUris))
			->addAfterCheck('localhost', fn(array $redirectUris): bool => array_any($redirectUris, fn(string $redirectUri): bool => strtolower(parse_url($redirectUri, PHP_URL_HOST)) === 'localhost') === FALSE);

		// Le type `url` admet ftp : le site et la politique deviennent des liens de l'admin et de l'écran d'autorisation.
		$l->property('website')
			->addAfterCheck('scheme', fn(string $website): bool => self::checkScheme($website));

		$l->property('privacyUrl')
			->addAfterCheck('scheme', fn(string $privacyUrl): bool => self::checkScheme($privacyUrl));

		$l->property('cClientRequestScope')
			// Les cases postent les noms cochés. Un usage coché en lecture et en écriture n'est demandé qu'une
			// fois, au niveau le plus haut : l'écriture donne la lecture à l'accord (`ScopeLib::getNamesWithRead()`).
			->replaceCast(function(mixed &$value): bool {

				$names = is_array($value) ? $value : [];

				foreach($names as $name) {
					if(in_array($name, ApiSetting::OAUTH_SCOPE_NAMES, TRUE) === FALSE) {
						return FALSE;
					}
				}

				$namesByUsage = [];

				foreach(ApiSetting::OAUTH_SCOPE_NAMES as $name) {
					if(in_array($name, $names, TRUE)) {
						$namesByUsage[strtok($name, ':')] = $name;
					}
				}

				$value = new \Collection();

				// Aucune case cochée : l'étape `empty` le refuse, sous son propre message.
				if($namesByUsage === []) {
					return TRUE;
				}

				$cScope = ScopeLib::getByNames(array_values($namesByUsage));

				if($cScope->count() !== count($namesByUsage)) {
					return FALSE;
				}

				$scopes = [];

				foreach($cScope as $eScope) {
					$scopes[$eScope['name']] = $eScope;
				}

				foreach($namesByUsage as $usage => $name) {
					$value[$usage] = new ClientRequestScope([
						'scope' => $scopes[$name],
					]);
				}

				return TRUE;

			})
			->addAfterCheck('empty', fn(\Collection $cClientRequestScope): bool => $cClientRequestScope->notEmpty())
			// Le formulaire ne propose pas ces domaines hors de l'équipe, le POST peut les porter quand même.
			->addAfterCheck('admin', function(\Collection $cClientRequestScope): bool {

				foreach($cClientRequestScope as $eClientRequestScope) {
					if(ClientRequestLib::acceptName($this['user'], $eClientRequestScope['scope']['name']) === FALSE) {
						return FALSE;
					}
				}

				return TRUE;

			})
			// Chaque raison se refuse sous son propre champ, `reason[<usage>]` : l'étape ne refuse rien de plus,
			// un second message au bandeau répéterait celui du champ.
			->addAfterCheck('reasons', function(\Collection $cClientRequestScope, \PropertyList $l): bool {

				foreach($cClientRequestScope as $usage => $eClientRequestScope) {
					$eClientRequestScope->buildIndex(['reason'], $l->input, $usage);
				}

				return TRUE;

			})
			->replaceSet(function(\Collection $cClientRequestScope): void {
				$this['cClientRequestScope'] = $cClientRequestScope;
			});

	}

}
?>
