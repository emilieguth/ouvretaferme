<?php
namespace api;

/**
 * Les e-mails que les webhooks écrivent aux administrateurs d'une structure. Un abonnement y est nommé par
 * l'hôte de son adresse, jamais par l'adresse entière : son chemin et ses paramètres valent souvent un
 * secret. L'écran des abonnements, qui vit avec la structure (`structure\WebhookUi`), et l'admin du site
 * (`AdminUi::getWebhooks()`) reprennent d'ici l'état, les événements, la clé, la raison d'une coupure et le
 * describer.
 */
class WebhookUi {

	use \Notifiable;

	public function getFailingMail(string $host, string $failingSince): array {

		return [
			'title' => s("Les messages envoyés à {host} échouent depuis hier", ['host' => $host]),
			'heroTitle' => s("Abonnement en échec"),
			'content' => '<p>'.s("Bonjour,").'</p>'.
				'<p>'.s("Depuis le {date}, aucun message de l'API de Ouvretaferme n'a été reçu par {host}.", ['date' => \util\DateUi::numeric($failingSince), 'host' => '<b>'.encode($host).'</b>']).'</p>'.
				'<p>'.s("Chaque message est envoyé de nouveau pendant un peu plus d'un jour. Si aucun message n'est reçu pendant {value} jours, l'abonnement est coupé à l'échec suivant.", ApiSetting::WEBHOOK_FAILURE_DAYS).'</p>',
		];

	}

	public function getDisabledMail(string $host, string $reason): array {

		$cause = self::getDisabledCause($reason);

		return [
			'title' => s("L'abonnement de {host} à l'API est coupé", ['host' => $host]),
			'heroTitle' => s("Abonnement coupé"),
			'content' => '<p>'.s("Bonjour,").'</p>'.
				'<p>'.s("Ouvretaferme n'envoie plus aucun message à {host}.", ['host' => '<b>'.encode($host).'</b>']).' '.$cause.'</p>'.
				'<p>'.s("Les événements survenus depuis la coupure ne seront pas envoyés.").'</p>',
		];

	}

	/**
	 * Pourquoi un abonnement est coupé, en une phrase, dans l'e-mail de la coupure comme à l'écran.
	 */
	public static function getDisabledCause(string $reason): string {

		return match($reason) {
			Webhook::FAILURE => s("Aucun message n'a été reçu par cette adresse depuis {value} jours.", ApiSetting::WEBHOOK_FAILURE_DAYS),
			Webhook::GONE => s("Cette adresse a répondu qu'elle n'existe plus (réponse 410)."),
			Webhook::TOKEN => s("La clé d'API de cet abonnement est révoquée ou expirée, ou son porteur n'a plus accès à la structure."),
			Webhook::FEATURE => s("La structure n'a plus accès à l'API."),
		};

	}

	/**
	 * Une clé peut ne pas avoir de nom : l'e-mail la désigne alors par les adresses qui l'utilisent.
	 */
	public function getTokenExpiringMail(?string $name, string $expiryDateTime, array $hosts): array {

		$list = '';

		foreach($hosts as $host) {
			$list .= '<li>'.encode($host).'</li>';
		}

		if($name === NULL) {
			$title = s("Une clé d'API expire dans {value} jours", ApiSetting::WEBHOOK_TOKEN_NOTICE_DAYS);
			$text = s("Une clé d'API de la structure expire le {date}. Ce jour-là, les abonnements qui l'utilisent seront coupés et ces adresses ne recevront plus aucun message.", ['date' => \util\DateUi::numeric($expiryDateTime)]);
		} else {
			$title = s("La clé d'API {name} expire dans {value} jours", ['name' => $name, 'value' => ApiSetting::WEBHOOK_TOKEN_NOTICE_DAYS]);
			$text = s("La clé d'API {name} expire le {date}. Ce jour-là, les abonnements qui l'utilisent seront coupés et ces adresses ne recevront plus aucun message.", ['name' => '<b>'.encode($name).'</b>', 'date' => \util\DateUi::numeric($expiryDateTime)]);
		}

		return [
			'title' => $title,
			'heroTitle' => s("Clé d'API bientôt expirée"),
			'content' => '<p>'.s("Bonjour,").'</p>'.
				'<p>'.$text.'</p>'.
				'<ul>'.$list.'</ul>',
		];

	}

	/**
	 * Le libellé de chaque type d'événement du catalogue (`WebhookLib::getTypes()`), par son nom. Le package
	 * qui déclare un type le nomme dans son `ApiObserverUi::getWebhookTypeLabels()`, à côté de
	 * l'`ApiObserverLib` qui le déclare : le nom reste ce que la base et le message portent.
	 *
	 * @return array<string, string>
	 */
	public static function getTypeLabels(): array {
		return array_merge(...self::notify('getWebhookTypeLabels'));
	}

	/**
	 * Un abonnement garde le nom d'un type que son package a retiré du catalogue : il s'affiche alors par
	 * ce nom, faute de libellé.
	 */
	public static function getTypeLabel(string $type): string {
		return self::getTypeLabels()[$type] ?? encode($type);
	}

	/**
	 * Ce qu'un type demande de plus que le droit de sa clé pour partir, en une phrase, pour les seuls types
	 * qui ont une telle condition (`ApiObserverUi::getWebhookTypeConditions()` du package qui les déclare).
	 *
	 * @return array<string, string>
	 */
	public static function getTypeConditions(): array {
		return array_merge(...self::notify('getWebhookTypeConditions'));
	}

	/**
	 * Ce qu'un scope de lecture donne à lire, dans le mot de la page des clés (`OauthUi::getDomainLabel()`),
	 * mis en minuscules pour entrer dans une phrase : « ventes », « boutiques ».
	 */
	public static function getScopeSubject(string $scope): string {
		return mb_strtolower(new OauthUi()->getDomainLabel(substr($scope, 0, strrpos($scope, ':')))[0]);
	}

	/**
	 * Le libellé de l'état, sa teinte, son pictogramme et l'accent de la carte qui le porte, pour l'écran
	 * d'une structure comme pour l'admin. Une vérification qui a échoué prend la teinte d'alerte, une
	 * vérification en cours celle des réglages : `badge-info` suit la couleur de la rubrique, grise sur un
	 * écran de groupe, et s'y confondrait avec « Suspendu ».
	 *
	 * @return array{string, string, string, string}
	 */
	public static function getState(Webhook $eWebhook): array {

		$label = self::p('status')->values[$eWebhook['status']];

		return match($eWebhook['status']) {
			Webhook::ACTIVE => $eWebhook->isFailing() ?
				[s("En échec"), 'badge-warning', 'exclamation-triangle-fill', 'warning'] :
				[$label, 'badge-success', 'check-circle-fill', ''],
			Webhook::PENDING => self::isVerifying($eWebhook) ?
				[$label, 'badge-tint util-tint-settings', 'hourglass-split', 'info'] :
				[$label, 'badge-warning', 'hourglass-split', 'warning'],
			Webhook::PAUSED => [$label, 'badge-neutral', 'pause-circle-fill', ''],
			Webhook::DISABLED => [$label, 'badge-danger', 'x-circle-fill', 'danger'],
		};

	}

	/**
	 * Un abonnement en attente dont le défi attend encore un essai.
	 */
	public static function isVerifying(Webhook $eWebhook): bool {
		return ($eWebhook->acceptVerify() === FALSE);
	}

	/**
	 * Le nom de chaque événement, celui du panneau de souscription : le nom technique ne se lit que là. Hors
	 * de `$full`, deux noms puis le nombre des autres.
	 */
	public static function getEvents(array $types, bool $full): string {

		$labels = array_map(self::getTypeLabel(...), $types);

		if($full or count($labels) <= 2) {
			return self::join($labels);
		}

		return s("{types} et {rest}", ['types' => implode(', ', array_slice($labels, 0, 2)), 'rest' => p("{value} autre", "{value} autres", count($labels) - 2)]);

	}

	/**
	 * Le nom de la clé d'un abonnement, et ce qui l'empêche de servir quand elle est révoquée ou expirée.
	 *
	 * @return array{string, string}
	 */
	public static function getToken(Webhook $eWebhook): array {

		$eAccessToken = $eWebhook['token'];

		if($eAccessToken->empty()) {
			return [s("Clé supprimée"), ''];
		}

		$key = ($eAccessToken['name'] === NULL) ? s("Clé sans nom") : encode($eAccessToken['name']);

		if($eAccessToken['revoked']) {
			return [$key, s("Révoquée")];
		} else if($eAccessToken['expiryDateTime'] < \Clock::datetime()) {
			return [$key, s("Expirée le {value}", \util\DateUi::numeric($eAccessToken['expiryDateTime'], \util\DateUi::DATE))];
		} else {
			return [$key, ''];
		}

	}

	/**
	 * « 22/11/2026 à 09:14 » : un jour et son heure, sans les secondes.
	 */
	public static function getDateTime(string $date): string {
		return s("{date} à {time}", ['date' => \util\DateUi::numeric($date, \util\DateUi::DATE), 'time' => \util\DateUi::numeric($date, \util\DateUi::TIME_HOUR_MINUTE)]);
	}

	/**
	 * `$values` est du HTML.
	 */
	public static function join(array $values): string {

		if(count($values) <= 1) {
			return implode('', $values);
		}

		$last = array_pop($values);

		return s("{values} et {last}", ['values' => implode(', ', $values), 'last' => $last]);

	}

	/**
	 * Les champs de la création et l'état. Les types et les clés proposés viennent de la page, posés sur
	 * l'élément : `typeScopes`, le scope de lecture de chaque type du catalogue, `typesClosed`, les types
	 * que la clé choisie ne lit pas, et `cAccessTokenAvailable`, les clés de la structure qu'un abonnement
	 * peut porter.
	 */
	public static function p(string $property): \PropertyDescriber {

		$d = Webhook::model()->describer($property, [
			'url' => s("Adresse de votre serveur"),
			'token' => s("Clé d'API"),
			'types' => s("Événements à recevoir"),
			'status' => s("État"),
			'disabledReason' => s("Cause de la coupure"),
		]);

		switch($property) {

			case 'status' :
				$d->values = [
					Webhook::PENDING => s("Adresse à vérifier"),
					Webhook::ACTIVE => s("Actif"),
					Webhook::PAUSED => s("Suspendu"),
					Webhook::DISABLED => s("Coupé"),
				];
				break;

			// Le libellé court d'une ligne de l'admin : la phrase de l'écran d'une structure et de l'e-mail
			// est celle de `getDisabledCause()`
			case 'disabledReason' :
				$d->values = [
					Webhook::FAILURE => s("Sans réponse depuis {value} jours", ApiSetting::WEBHOOK_FAILURE_DAYS),
					Webhook::GONE => s("Adresse disparue, réponse 410"),
					Webhook::TOKEN => s("Clé révoquée, expirée ou sans accès"),
					Webhook::FEATURE => s("Structure sans accès à l'API"),
				];
				break;

			case 'url' :
				$d->placeholder = s("https://www.exemple.fr/webhook");
				$d->labelAfter = \util\FormUi::info(s("Une adresse en https, sans numéro de port, joignable depuis Internet."));
				break;

			case 'token' :
				$d->labelAfter = \util\FormUi::info(s("Les messages portent ce que cette clé a le droit de lire."));
				$d->field = function(\util\FormUi $form, Webhook $e) {

					$values = [];

					foreach($e['cAccessTokenAvailable'] as $eAccessToken) {
						$values[$eAccessToken['id']] = $eAccessToken['name'] ?? s("Clé sans nom, créée le {value}", \util\DateUi::numeric($eAccessToken['createdAt'], \util\DateUi::DATE));
					}

					return $form->select('token', $values, $e['token'] ?? NULL, ['required' => TRUE]);

				};
				break;

			case 'types' :
				$d->field = function(\util\FormUi $form, Webhook $e) {

					$conditions = WebhookUi::getTypeConditions();

					$types = array_keys($e['typeScopes']);

					return $form->checkboxes('types[]', array_combine($types, $types), $e['types'] ?? [], [
						'callbackCheckboxContent' => function(string $type) use ($e, $conditions) {

							$subject = WebhookUi::getScopeSubject($e['typeScopes'][$type]);

							// Un type fermé dit pourquoi à la place du droit qu'il demande
							if(in_array($type, $e['typesClosed'], TRUE)) {
								$reason = s("La clé choisie n'a pas le droit de lire les {value}.", $subject);
							} else {
								$reason = (array_key_exists($type, $conditions) ? $conditions[$type].' ' : '').s("Demande à la clé le droit de lire les {value}.", $subject);
							}

							return \util\FormUi::radioOption(WebhookUi::getTypeLabel($type).' <span class="util-annotation">'.encode($type).'</span>', $reason);

						},
						'callbackCheckboxAttributes' => fn(string $type) => in_array($type, $e['typesClosed'], TRUE) ? ['disabled' => TRUE] : []
					]);

				};
				break;

		}

		return $d;

	}

}
?>
