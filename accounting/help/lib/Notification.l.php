<?php
namespace help;

/**
 * Ce que le package `help` apporte au centre de notifications, hors affichage : la réponse de
 * l'équipe Ouvretaferme à une demande d'aide comptable, et le changement d'état de cette demande.
 *
 * Le contrat de la paire `NotificationLib` + `NotificationUi` est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment
 * qui précède le premier tiret du type (`help-message` → `help`) : elle ne porte donc pas le suffixe
 * `Ai` des fichiers écrits par une IA (décidé le 2026-09-20, « Sans suffixe,
 * commentaires Ai »).
 *
 * ⚠️ Les messages vivent dans la base de chaque structure (`structure_<id>`), la demande dans la base
 * commune, et la file les traite toutes dans un même processus : la relecture des messages branche le
 * package sur la base de la structure de la tâche, jamais sur celle de la structure connectée
 * (`on()`), et celle de la demande se borne par `whereStructure()`.
 */
class NotificationLib {

	/**
	 * Un envoi de l'équipe, `reference` portant le dernier message envoyé. Le moteur ne transmet que le
	 * type, la structure et la référence : un type unique référencé par la demande fondrait dans une
	 * même tâche un envoi et un changement d'état sans pouvoir dire lequel des deux annoncer.
	 */
	const string MESSAGE = 'help-message';

	/**
	 * Un changement d'état décidé par l'équipe sans message, `reference` portant la demande. Le retour
	 * automatique à « En cours » après une réponse de la structure ne s'annonce pas : la structure sait
	 * qu'elle vient d'écrire.
	 */
	const string STATUS = 'help-status';

	/**
	 * Les types que ce package émet (le détail des clés est dans `notification\NotificationLib::getTypes()`).
	 *
	 * Reçus par ceux à qui part déjà l'e-mail de l'équipe (`MemberLib::getAccountingManagersByStructure()`) :
	 * les administrateurs et l'accès complet à la comptabilité, `isRole()` rendant vrai pour un
	 * administrateur. Obligatoires (arbitrage du 2026-10-02). Sans fonctionnalité : une
	 * structure qui demande de l'aide pour reprendre sa comptabilité ne l'a pas forcément encore
	 * ouverte. Sans l'offre Pilotage non plus : l'équipe reprend la comptabilité de toute structure qui
	 * le demande. Les fermes seules, et parmi elles celles qui ont déjà fait une demande (arbitrage
	 * du 2026-10-02) : sans fonctionnalité pour les borner, deux lignes obligatoires
	 * paraîtraient dans les réglages de structures qu'elles ne concernent pas.
	 *
	 * `once` à FALSE : chaque envoi et chaque changement d'état compte.
	 */
	public static function getTypes(): array {

		$declaration = [
			'right' => 'accounting',
			'rightValues' => [\structure\Role::FULL],
			'feature' => NULL,
			'structureTypes' => [\structure\Structure::PRODUCER],
			'receivable' => \company\AccountingHelpLib::existsByStructure(...),
			'family' => \notification\NotificationSetting::ACCOUNTING,
			'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
			'default' => \notification\NotificationSetting::ON,
			'once' => FALSE,
			'mandatory' => TRUE,
			'pilotage' => FALSE
		];

		return [
			self::MESSAGE => $declaration,
			self::STATUS => $declaration
		];

	}

	public static function messageSent(\structure\Structure $eStructure, Message $eMessage): void {

		\notification\NotificationLib::emit($eStructure, self::MESSAGE, $eMessage['id']);

	}

	public static function statusChanged(\structure\Structure $eStructure, \company\AccountingHelp $eAccountingHelp): void {

		\notification\NotificationLib::emit($eStructure, self::STATUS, $eAccountingHelp['id']);

	}

	/**
	 * L'état se relit au traitement et non à l'émission : deux changements rapprochés se fondent dans
	 * une même tâche, et c'est le dernier qui s'annonce.
	 *
	 * Un envoi compte les messages de l'équipe qui partagent la date d'envoi du message de référence :
	 * `MessageLib::send()` les pose tous par un seul `UPDATE … NOW()`.
	 */
	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		return match($type) {
			self::MESSAGE => self::describeMessage($eStructure, $reference),
			self::STATUS => self::describeStatus($eStructure, $reference)
		};

	}

	private static function describeMessage(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		[$eMessage, $messages] = \notification\NotificationLib::on($eStructure, function() use($reference) {

			$eMessage = Message::model()
				->select(['accountingHelp', 'sentAt'])
				->whereId($reference)
				->whereSide(Message::TEAM)
				->whereSentAt('!=', NULL)
				->get();

			if($eMessage->empty()) {
				return [$eMessage, 0];
			}

			$messages = Message::model()
				->whereAccountingHelp($eMessage['accountingHelp'])
				->whereSide(Message::TEAM)
				->whereSentAt($eMessage['sentAt'])
				->count();

			return [$eMessage, $messages];

		}, ['help']);

		if($eMessage->empty()) {
			return new \notification\Notification();
		}

		$eAccountingHelp = self::getAccountingHelp($eStructure, $eMessage['accountingHelp']['id']);

		if($eAccountingHelp->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'messages' => $messages,
				'status' => self::getAnnouncedStatus($eAccountingHelp)
			]
		]);

	}

	private static function describeStatus(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eAccountingHelp = self::getAccountingHelp($eStructure, $reference);

		if($eAccountingHelp->empty()) {
			return new \notification\Notification();
		}

		$status = self::getAnnouncedStatus($eAccountingHelp);

		// « Attente d'un retour » ne s'annonce qu'avec un message : choisi au menu, il ne s'annonce pas, même par la tâche d'un changement précédent encore en file.
		if($status === NULL or $status === \company\AccountingHelp::INCOMPLETE) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'status' => $status
			]
		]);

	}

	/**
	 * L'état que la structure peut lire, ou NULL. Le retour à « En attente » ne s'annonce pas
	 * (arbitrage du 2026-10-02), ni seul ni sous un message, y compris quand il suit, avant le
	 * passage de la file, un geste déjà mis en file : la tâche relit l'état au traitement.
	 */
	private static function getAnnouncedStatus(\company\AccountingHelp $eAccountingHelp): ?string {

		if($eAccountingHelp['status'] === \company\AccountingHelp::WAITING) {
			return NULL;
		}

		return $eAccountingHelp['status'];

	}

	private static function getAccountingHelp(\structure\Structure $eStructure, ?int $id): \company\AccountingHelp {

		return \company\AccountingHelp::model()
			->select(['status'])
			->whereId($id)
			->whereStructure($eStructure)
			->get();

	}

	public static function getAmount(\notification\Notification $eNotification): ?float {

		return NULL;

	}

	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return NULL;

	}

	/**
	 * ⚠️ Construite depuis la structure qui reçoit, jamais depuis la structure connectée : le clic se
	 * traite sur une route du moteur, qui n'est d'aucune structure. La page mène à la dernière demande.
	 */
	public static function getUrl(\notification\Notification $eNotification): string {

		return \structure\StructureUi::urlBase($eNotification['eStructure']).'/company/accountingHelp';

	}

}
?>
