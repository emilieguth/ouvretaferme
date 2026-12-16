<?php
namespace mail;

/**
 * Les fournisseurs qui remettent les e-mails, et ce que leurs webhooks écrivent en retour.
 *
 * `base/mail` ne nomme aucun connecteur : chacun se déclare en répondant à l'événement `getProviders`
 * par un observateur `lib/Mail.o.php` de son package, qui rend `[valeur de Email::provider =>
 * fn(Email): mixed]`, l'envoi d'un e-mail enregistré. S'y ajoute l'envoi par SMTP (`SmtpLib`), quand
 * l'installation pose `MailSetting::$smtp`. Une installation qui n'a ni connecteur ni serveur SMTP n'en
 * déclare aucun, et ses e-mails passent en `Email::ERROR_PROVIDER` avec une alerte (`SendLib::doSend()`).
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index.
 *
 * Test : `mail/test/Provider.t.php`.
 */
class ProviderLib {

	use \Notifiable;

	private static ?array $providers = NULL;

	/**
	 * @return array<string, \Closure>
	 */
	public static function getProviders(): array {

		if(self::$providers !== NULL) {
			return self::$providers;
		}

		$declarations = self::notify('getProviders');

		if(MailSetting::$smtp !== NULL) {
			$declarations[] = [Email::SMTP => fn(Email $eEmail) => SmtpLib::send($eEmail)];
		}

		return self::$providers = self::check($declarations);

	}

	/**
	 * Réunit les déclarations des packages et refuse un fournisseur déclaré deux fois, ou qu'aucune valeur de
	 * `mailEmail.provider` ne peut enregistrer. Pure, pour être éprouvée sur des déclarations construites par un
	 * test sans toucher au registre chargé.
	 *
	 * @return array<string, \Closure>
	 */
	public static function check(array $declarations): array {

		$providers = [];
		$values = Email::model()->getPropertyEnum('provider');

		foreach($declarations as $declaration) {

			foreach($declaration as $provider => $send) {

				if(in_array($provider, $values, TRUE) === FALSE) {
					throw new \Exception('Mail provider \''.$provider.'\' is not a value of mailEmail.provider');
				}

				if(array_key_exists($provider, $providers)) {
					throw new \Exception('Mail provider \''.$provider.'\' is declared twice');
				}

				$providers[$provider] = $send;

			}

		}

		return $providers;

	}

	/**
	 * Le fournisseur d'un e-mail neuf, tiré au hasard parmi les connecteurs de `MailSetting::$activeProviders` que
	 * l'installation déclare, pour répartir les envois entre eux. SMTP n'entre pas au tirage : c'est le repli de
	 * l'installation sans connecteur actif, qui envoie quand `MailSetting::$smtp` est posé, et sinon l'envoi passe
	 * en erreur. `$shuffle` rend la liste dans l'ordre du tirage : un test le fixe.
	 */
	public static function choose(array $activeProviders, array $providers, ?\Closure $shuffle = NULL): string {

		$shuffle ??= function(array $list): array {
			shuffle($list);
			return $list;
		};

		$declared = array_values(array_filter($activeProviders, fn(string $provider) => ($provider !== Email::SMTP and array_key_exists($provider, $providers))));

		if($declared === []) {
			return Email::SMTP;
		}

		return first($shuffle($declared));

	}

	/**
	 * Remet l'e-mail par son fournisseur. Un fournisseur que l'installation ne déclare pas lève sous un code
	 * autre que 400, que `SendLib::doSend()` signale : c'est une installation mal câblée, pas une adresse refusée.
	 */
	public static function send(Email $eEmail): void {

		$eEmail->expects(['provider']);

		$providers = self::getProviders();

		if(array_key_exists($eEmail['provider'], $providers) === FALSE) {
			throw new \Exception('No mail provider \''.$eEmail['provider'].'\' declared');
		}

		$providers[$eEmail['provider']]($eEmail);

	}

	public static function unsubscribe(Email $eEmail): void {

		if($eEmail['contact']->empty()) {
			return;
		}

		Contact::model()->update($eEmail['contact'], ['optIn' => FALSE]);

	}

	/**
	 * Écrit le statut qu'un webhook rapporte, chaque fournisseur traduisant ses propres événements. Un e-mail
	 * n'est délivré qu'après son envoi, et ouvert qu'après sa remise : les webhooks arrivant dans le désordre,
	 * une remise n'écrase pas une ouverture. Une erreur écrase tout statut.
	 */
	public static function updateEmail(Email $eEmail, string $status): void {

		$eEmail->expects(['to']);

		$properties = ['status'];

		switch($status) {

			case Email::DELIVERED :
				Email::model()->whereStatus(Email::SENT);
				break;

			case Email::OPENED :
				$eEmail['openedAt'] = new \Sql('CURRENT_DATE');
				$properties[] = 'openedAt';
				Email::model()->whereStatus(Email::DELIVERED);
				break;

			case Email::ERROR_SPAM :
			case Email::ERROR_BOUNCE :
			case Email::ERROR_INVALID :
			case Email::ERROR_BLOCKED :
				break;

			default :
				throw new \Exception('Status \''.$status.'\' is not written by a mail provider');

		}

		$eEmail['status'] = $status;

		$affected = Email::model()
			->select($properties)
			->whereStatus('!=', $eEmail['status']) // Le statut doit avoir changé
			->update($eEmail);

		if($affected > 0) {
			ContactLib::updateEmailStatus($eEmail);
		}

	}
}
