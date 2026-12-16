<?php
namespace user;

/**
 * Le code à six chiffres qu'un geste sensible envoie à l'adresse du compte connecté : il vaut dix minutes, sert une
 * fois et prouve que celui qui agit lit aussi la boite du compte. Chaque usage (`purpose`) le lie à ce qu'il ouvre
 * par `reference`, l'identifiant d'une ligne d'un autre package, que user ne connaît pas : la demande d'archive pour
 * `PORTABILITY`, rien pour `CLOSE`. Chaque requête porte l'usage, pour qu'un code de l'un n'ouvre jamais l'autre.
 *
 * La génération, le hachage et la comparaison sont ceux du défi de connexion (`ChallengeLib`), qui garde sa table :
 * son lien, son appareil et sa confiance de trente jours n'ont pas de sens ici. Les essais se comptent en base, sur
 * la ligne, et non dans Redis : sans cache, aucun compteur de `ThrottleLib` ne retient rien, et une rafale de
 * requêtes passerait la vérification avant que le cinquième refus ne ferme le code. Chaque essai prend sa place par
 * un `UPDATE` borné à cinq avant que le code ne soit comparé.
 *
 * Un code se lie au compte, à l'usage, à la référence et à la session qui l'a reçu. Un nouveau code ferme le
 * précédent du même usage et de la même référence.
 */
class MailCodeLib extends MailCodeCrud {

	const WINDOW_MAIL = 3600;
	const LIMIT_MAIL = 5;

	/**
	 * Ouvre un code et l'envoie au compte. Le plafond d'envois, par compte et par usage, se compte sous le verrou de
	 * la ligne du compte : deux envois lancés ensemble ne le passent pas.
	 *
	 * `$lock` verrouille dans la même transaction la ligne de l'usage, après celle du compte, et rend faux quand elle
	 * n'existe plus : aucun code ne s'ouvre alors, et l'élément rendu est vide sans échec. Elle ne valide ni n'annule
	 * la transaction. `$mail` rend, pour le code en clair, le sujet, le texte et le HTML de l'e-mail, qui part après
	 * la validation.
	 *
	 * L'élément rendu porte le code en clair, `clearCode`, pour qui vient de le faire naître : la base ne le connaît
	 * que haché.
	 */
	public static function open(User $eUser, string $purpose, ?int $reference, ?\Closure $lock, \Closure $mail): MailCode {

		$eUser->expects(['id', 'email']);

		MailCode::model()->beginTransaction();

		User::model()
			->select('id')
			->whereId($eUser)
			->option('for-update')
			->get();

		if($lock !== NULL and $lock() === FALSE) {
			MailCode::model()->commit();
			return new MailCode();
		}

		$sent = MailCode::model()
			->whereUser($eUser)
			->wherePurpose($purpose)
			->where('createdAt > NOW() - INTERVAL '.self::WINDOW_MAIL.' SECOND')
			->count();

		if($sent >= self::LIMIT_MAIL) {
			MailCode::model()->commit();
			MailCode::fail('mailThrottled');
			return new MailCode();
		}

		self::closeOpen($purpose, $reference, MailCode::RESENT, $eUser);

		$code = ChallengeLib::newCode();

		$e = new MailCode([
			'user' => $eUser,
			'purpose' => $purpose,
			'reference' => $reference,
			'code' => ChallengeLib::hashCode($code),
			'expiresAt' => new \Sql('NOW() + INTERVAL '.ChallengeLib::LIFETIME.' SECOND'),
		]);

		self::create($e);

		MailCode::model()->commit();

		\session\SessionLib::set(self::getSessionKey($purpose), $e['id']);

		[$subject, $text, $html] = $mail($code);

		\main\MailLib::getInstance()
			->setTo($eUser['email'])
			->setContent($subject, $text, $html)
			->send();

		$e['clearCode'] = $code;

		return $e;

	}

	/**
	 * Le code que la session attend pour ce compte, cet usage et cette référence, s'il court encore : ni fermé, ni
	 * expiré, ni à bout d'essais.
	 */
	public static function getPending(User $eUser, string $purpose, ?int $reference): MailCode {

		$key = self::getSessionKey($purpose);

		if(\session\SessionLib::exists($key) === FALSE) {
			return new MailCode();
		}

		return MailCode::model()
			->select(MailCode::getSelection())
			->whereId(\session\SessionLib::get($key))
			->whereUser($eUser)
			->wherePurpose($purpose)
			->whereReference($reference)
			->where('closedAt IS NULL')
			->where('expiresAt > NOW()')
			->where('failures < '.ChallengeLib::MAX_FAILURES)
			->get();

	}

	/**
	 * Le code saisi est-il le bon ? L'essai prend d'abord sa place sur la ligne, puis le code se compare : juste, la
	 * ligne se ferme et ne servira plus ; faux au cinquième essai, elle se ferme aussi.
	 *
	 * Le premier `UPDATE` borne les essais à cinq. Le second ferme la ligne sous `failures <= 5`, toujours vrai après
	 * le premier, pour que le cinquième essai juste serve.
	 */
	public static function verify(MailCode $e, ?string $code): bool {

		$e->expects(['id', 'user', 'purpose', 'reference', 'code']);

		$key = self::getSessionKey($e['purpose']);

		$affected = self::getOpenModel($e)
			->where('failures < '.ChallengeLib::MAX_FAILURES)
			->update([
				'failures' => new \Sql('failures + 1')
			]);

		if($affected === 0) {
			\session\SessionLib::delete($key);
			return MailCode::fail('expired');
		}

		if(ChallengeLib::matchCode($code, $e['code'])) {

			$affected = self::getOpenModel($e)
				->where('failures <= '.ChallengeLib::MAX_FAILURES)
				->update([
					'closedAt' => new \Sql('NOW()'),
					'closedBy' => MailCode::USED
				]);

			\session\SessionLib::delete($key);

			if($affected === 0) {
				return MailCode::fail('expired');
			}

			return TRUE;

		}

		$failures = MailCode::model()
			->whereId($e['id'])
			->getValue('failures');

		if($failures >= ChallengeLib::MAX_FAILURES) {

			self::getOpenModel($e)->update([
				'closedAt' => new \Sql('NOW()'),
				'closedBy' => MailCode::FAILURES
			]);

			\session\SessionLib::delete($key);

			return MailCode::fail('exceeded');

		}

		return MailCode::fail('code.invalid', ['remaining' => ChallengeLib::MAX_FAILURES - $failures]);

	}

	/**
	 * Ferme les codes encore ouverts de cet usage et de cette référence, pour un compte ou pour tous.
	 *
	 * ⚠️ Une écriture de masse, en tableau de valeurs. Sans référence, elle exige le compte : `whereReference(NULL)`
	 * rend `reference IS NULL`, et fermerait sinon les codes de cet usage sur tout le parc.
	 */
	public static function closeOpen(string $purpose, ?int $reference, string $by, User $eUser = new User()): void {

		if($reference === NULL and $eUser->empty()) {
			throw new \Exception('A mail code without reference closes for one account only');
		}

		MailCode::model()
			->wherePurpose($purpose)
			->whereReference($reference)
			->whereUser($eUser, if: $eUser->notEmpty())
			->where('closedAt IS NULL')
			->update([
				'closedAt' => new \Sql('NOW()'),
				'closedBy' => $by
			]);

	}

	/**
	 * Efface les codes d'une ligne de l'usage, quand elle part. La référence est un entier, jamais NULL : les codes
	 * sans référence d'un usage appartiennent chacun à un compte et ne s'effacent pas en masse.
	 */
	public static function deleteByReference(string $purpose, int $reference): void {

		MailCode::model()
			->wherePurpose($purpose)
			->whereReference($reference)
			->delete();

	}

	public static function clean(): void {

		MailCode::model()
			->where('createdAt < NOW() - INTERVAL '.ChallengeLib::KEEP_DAYS.' DAY')
			->delete();

	}

	private static function getSessionKey(string $purpose): string {
		return 'mail-code-'.strtolower($purpose);
	}

	/**
	 * La ligne du code, bornée à son compte, à son usage et à sa référence, ni fermée ni expirée : seule la ligne que
	 * la session attend s'écrit, et jamais après ses dix minutes.
	 */
	private static function getOpenModel(MailCode $e): MailCodeModel {

		return MailCode::model()
			->whereId($e['id'])
			->whereUser($e['user'])
			->wherePurpose($e['purpose'])
			->whereReference($e['reference'])
			->where('closedAt IS NULL')
			->where('expiresAt > NOW()');

	}

}
?>
