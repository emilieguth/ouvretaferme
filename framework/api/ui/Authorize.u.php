<?php
namespace api;

use League\OAuth2\Server\RequestTypes\AuthorizationRequest;

class AuthorizeUi {

	/**
	 * `$scopeNames` est la demande entière, que le formulaire repose telle quelle ; `$scopeNamesShown` n'en
	 * garde que les lignes à lire (`ApiSetting::getNamesWidest()`), parmi celles que la référence peut recevoir.
	 * `$scopeNamesClosed` sont les scopes de domaine que la référence ne peut pas recevoir : la phrase des domaines
	 * non demandés les compte comme demandés, pour ne pas dire refusé ce que la référence n'a pas. `$eClientRequest`
	 * est la demande d'accès dont l'application est née, vide pour une application créée par l'équipe.
	 *
	 * Un client enregistré seul (RFC 7591) choisit son nom, et un nom ne prouve rien : l'écran le désigne par l'hôte
	 * de `$redirectHost`, qui recevra le code, et ne cite son nom qu'en le disant déclaré.
	 */
	public function consent(AuthorizationRequest $authorizationRequest, Client $eClient, string $redirectHost, ClientRequest $eClientRequest, int $reference, string $referenceName, array $scopeNames, array $scopeNamesShown, array $scopeNamesClosed, bool $scopesOpen): string {

		$client = $this->getClientName($eClient, $redirectHost);

		if($eClient['isDynamic']) {
			$intro = s("Cette application annonce le nom « {value} ». Ouvretaferme ne connait pas son éditeur.", encode($eClient['name'])).' ';
		} else {
			$intro = '';
		}

		$form = new \util\FormUi();

		\Asset::css('api', 'authorize.css');

		$h = '<div class="api-authorize">';

			if($eClientRequest->notEmpty()) {
				$h .= $this->getClientRequest($eClientRequest);
			}

			$h .= \main\DesignUi::getWeigh(
				'info',
				'plug-fill',
				s("Autoriser l'application {client} à accéder aux données de {reference}", [
					'client' => '<b>'.encode($client).'</b>',
					'reference' => '<b>'.encode($referenceName).'</b>',
				]),
				$intro.s("Vous pouvez révoquer cet accès à tout moment dans les paramètres d'intégration de votre structure."),
				new OauthUi()->getConsequences($scopeNamesShown, $client, $scopesOpen),
				array_filter([new OauthUi()->getNotRequested([...$scopeNames, ...$scopeNamesClosed], $client, $referenceName)]),
				TRUE
			);

			$h .= $form->openUrl($this->getAuthorizeUrl($authorizationRequest, $scopeNames, ['structure' => $reference]));

				$h .= '<div class="api-authorize-buttons flex-buttons">';
					$h .= $form->submit(s("Autoriser"), ['name' => 'approved', 'value' => '1', 'class' => 'btn btn-lg btn-primary']);
					$h .= $form->submit(s("Refuser"), ['name' => 'approved', 'value' => '0', 'class' => 'btn btn-lg btn-outline-primary']);
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom qui suit « l'application » : celui que l'équipe a relu, ou pour un client enregistré seul l'hôte qui
	 * recevra le code.
	 */
	public function getClientName(Client $eClient, string $redirectHost): string {

		if($eClient['isDynamic'] === FALSE) {
			return $eClient['name'];
		}

		return in_array($redirectHost, Client::LOOPBACK_HOSTS, TRUE) ? s("installée sur cet ordinateur") : $redirectHost;

	}

	/**
	 * Le titre du choix de la structure à relier, quand l'application ne l'a pas nommée. Un client enregistré seul n'y
	 * est pas nommé : son nom ne prouve rien, et l'hôte, qui peut tenir en un seul mot de 63 lettres par label, ne se
	 * coupe pas dans le titre du site. L'écran de consentement qui suit le désigne par son hôte.
	 */
	public function getReferenceChoiceTitle(Client $eClient): string {

		if($eClient['isDynamic']) {
			return s("Quelle structure relier à cette application ?");
		}

		return s("Quelle structure relier à {value} ?", $eClient['name']);

	}

	/**
	 * Les textes de l'écran d'une application officielle, que l'application donne (`ApiSetting::getOfficialTexts()`).
	 * Un client qu'elle ne nomme pas est désigné par son nom. `title` est du texte, que le gabarit encode ; les autres
	 * sont du HTML.
	 */
	public function getOfficialTexts(AuthorizationRequest $authorizationRequest, \user\User $eUser): array {

		$name = $authorizationRequest->getClient()->getName();

		return ApiSetting::getOfficialTexts($authorizationRequest->getClient()->getIdentifier(), $eUser) ?? [
			'title' => s("Continuer vers {value}", $name),
			'heading' => s("Continuer vers {client} avec le compte de {user}", ['client' => encode($name), 'user' => \user\UserUi::name($eUser)]),
			'text' => '',
			'submit' => s("Continuer vers {value}", encode($name)),
		];

	}

	/**
	 * L'application officielle n'accède qu'à ce que la personne voit déjà dans ses structures, et nomme la
	 * structure à chaque appel : la personne confirme seulement le compte avec lequel elle continue. `$texts` vient
	 * de `getOfficialTexts()`.
	 */
	public function official(AuthorizationRequest $authorizationRequest, array $texts): string {

		$scopeNames = array_map(fn($scope) => $scope->getIdentifier(), $authorizationRequest->getScopes());
		$url = $this->getAuthorizeUrl($authorizationRequest, $scopeNames);

		$form = new \util\FormUi();

		\Asset::css('api', 'authorize.css');

		$h = '<div class="api-authorize">';

			$h .= \main\DesignUi::getPageHeader($texts['heading']);
			if($texts['text'] !== '') {
				$h .= '<p>'.$texts['text'].'</p>';
			}
			// La déconnexion revient à la demande entière, qui renvoie vers la connexion puis vers cet écran
			$h .= '<p>'.s("Ce n'est pas vous ?").' <a data-ajax="/user/log:out" post-redirect="'.encode(\Lime::getHostUrl().$url).'" class="btn btn-sm btn-outline-primary">'.s("Changer de compte").'</a></p>';

			$h .= $form->openUrl($url);

				$h .= '<div class="api-authorize-buttons flex-buttons">';
					$h .= $form->submit($texts['submit'], ['name' => 'approved', 'value' => '1', 'class' => 'btn btn-lg btn-primary']);
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * La demande telle que l'application l'a faite, que le formulaire repose à l'identique : league la valide de
	 * nouveau à la réponse.
	 */
	private function getAuthorizeUrl(AuthorizationRequest $authorizationRequest, array $scopeNames, array $parameters = []): string {

		$eClient = $authorizationRequest->getClient();

		return '/api/oauth/authorize?'.http_build_query([
			'client_id' => $eClient->getIdentifier(),
			'redirect_uri' => $authorizationRequest->getRedirectUri() ?? '',
			'response_type' => 'code',
			'scope' => implode(' ', $scopeNames),
			'state' => $authorizationRequest->getState() ?? '',
			'code_challenge' => $authorizationRequest->getCodeChallenge() ?? '',
			'code_challenge_method' => $authorizationRequest->getCodeChallengeMethod() ?? '',
		] + $parameters);

	}

	/**
	 * Qui propose l'application et où lire ce qu'elle fait des données, avant ce qu'elle demande (RFC 7591, 2).
	 * Sans organisation, la ligne manque : la structure qui autorise ne lit pas le nom du demandeur.
	 */
	private function getClientRequest(ClientRequest $eClientRequest): string {

		$link = fn(string $url, string $label): string => '<a href="'.encode($url).'" target="_blank" rel="noopener">'.$label.' '.\Asset::icon('box-arrow-up-right').'</a>';

		$h = '';

		if($eClientRequest['organization'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Proposée par"), encode($eClientRequest['organization']));
		}

		$h .= \main\DesignUi::getRecordItem(s("Site web"), $link($eClientRequest['website'], encode(parse_url($eClientRequest['website'], PHP_URL_HOST))));
		$h .= \main\DesignUi::getRecordItem(s("Confidentialité"), $link($eClientRequest['privacyUrl'], s("Lire la politique")));

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$h.'</ul>', class: 'mb-1');

	}

}
