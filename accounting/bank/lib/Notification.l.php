<?php
namespace bank;

/**
 * Ce que le package `bank` apporte au centre de notifications, hors affichage : une connexion à un
 * compte bancaire dont l'accès est arrivé à son terme.
 *
 * Le contrat de la paire `NotificationLib` + `NotificationUi` est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment
 * qui précède le premier tiret du type (`bank-access-expired` → `bank`) : elle ne porte donc pas le
 * suffixe `Ai` des fichiers écrits par une IA (décidé le 2026-09-20, « Sans suffixe,
 * commentaires Ai »).
 *
 * ⚠️ Les comptes bancaires vivent dans la base de chaque structure (`structure_<id>`), et la file les
 * traite toutes dans un même processus : la relecture branche ses packages sur la base de la
 * structure de la tâche, jamais sur celle de la structure connectée (`on()`).
 */
class NotificationLib {

	/**
	 * Un compte bancaire dont la connexion est à renouveler, `reference` portant le compte. Un par
	 * compte, sans groupe : chaque connexion se renouvelle à part, auprès de sa banque.
	 *
	 * L'expiration n'est pas un événement : l'accès cesse à la date que la banque a rendue à
	 * l'autorisation (`enableBankingAccessValidUntil`), et rien ne le signale à ce moment-là. C'est
	 * donc le cron d'import du matin du connecteur bancaire qui la constate, sur les comptes
	 * qu'il saute justement parce que leur accès est échu.
	 */
	const string ACCESS_EXPIRED = 'bank-access-expired';

	/**
	 * La fenêtre, en jours après l'échéance, pendant laquelle le cron annonce l'expiration. Relire
	 * plusieurs jours plutôt que la seule veille : une nuit sans cron ne perd aucune expiration, et la
	 * déduplication du moteur, par compte sur trente jours, absorbe les passages répétés. Bornée,
	 * pour qu'une connexion laissée échue ne se rappelle pas tous les trente jours indéfiniment : la
	 * bannière de l'écran des opérations bancaires et le triangle du menu la portent ensuite.
	 */
	const int ACCESS_EXPIRED_DAYS = 7;

	/**
	 * Les types que ce package émet (le détail des clés est dans `notification\NotificationLib::getTypes()`).
	 *
	 * Reçu par le seul accès complet à la comptabilité : renouveler la connexion
	 * (`AggregatorUi::RECONNECT`) exige `BankAccount::canWrite()`, donc
	 * `canManageAccounting()`, et un accès limité recevrait une notification dont il ne peut rien
	 * faire. `hasEnableBanking` et non `hasAccounting` : le réglage ne se propose qu'aux structures qui
	 * ont connecté une banque. Activé par défaut, et réservé à l'offre Pilotage comme tous les types
	 * du produit.
	 */
	public static function getTypes(): array {

		return [
			self::ACCESS_EXPIRED => [
				'right' => 'accounting',
				'rightValues' => [\structure\Role::FULL],
				'feature' => 'hasEnableBanking',
				'family' => \notification\NotificationSetting::ACCOUNTING,
				'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
				'default' => \notification\NotificationSetting::ON,
				'once' => TRUE
			]
		];

	}

	/**
	 * L'accès du compte est échu depuis moins de `ACCESS_EXPIRED_DAYS` jours au moment `$time`. Le
	 * moment est un argument pour que les bornes de la fenêtre s'éprouvent sur n'importe quel compte.
	 *
	 * Un compte connecté sans date d'échéance n'a jamais eu d'accès daté, donc rien qui ait pu expirer
	 * dans la fenêtre : `saveAccountConnection()` pose les deux ensemble.
	 */
	public static function isAccessJustExpired(BankAccount $eBankAccount, int $time): bool {

		if($eBankAccount['enableBankingAccessValidUntil'] === NULL) {
			return FALSE;
		}

		$validUntil = strtotime($eBankAccount['enableBankingAccessValidUntil']);

		return (
			$validUntil <= $time and
			$validUntil > $time - self::ACCESS_EXPIRED_DAYS * 86400
		);

	}

	public static function accessExpired(\structure\Structure $eStructure, BankAccount $eBankAccount): void {

		\notification\NotificationLib::emit($eStructure, self::ACCESS_EXPIRED, $eBankAccount['id']);

	}

	/**
	 * Le compte, relu seulement si sa connexion reste à renouveler au moment du traitement : un compte
	 * reconnecté entre-temps, déconnecté (`BankAccountLib::revokeEnableBanking()` efface
	 * l'identifiant du compte chez la banque) ou désactivé n'a plus rien à annoncer.
	 */
	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eBankAccount = \notification\NotificationLib::on($eStructure, fn() => BankAccount::model()
			->select(['description', 'aspspName', 'enableBankingAccountId', 'enableBankingAccessValidUntil'])
			->whereId($reference)
			->whereStatus(BankAccount::ACTIVE)
			->whereEnableBankingAccountId('!=', NULL)
			->get(), ['bank']);

		if(
			$eBankAccount->empty() or
			BankAccountLib::isAccessValid($eBankAccount)
		) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'bank' => $eBankAccount['aspspName'],
				'account' => $eBankAccount['description']
			]
		]);

	}

	public static function getAmount(\notification\Notification $eNotification): ?float {

		return NULL;

	}

	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return NULL;

	}

	/**
	 * L'écran des opérations bancaires du compte, qui porte le bouton de renouvellement.
	 *
	 * ⚠️ Construite depuis la structure qui reçoit : le clic se traite sur une route du moteur, qui
	 * n'est d'aucune structure.
	 */
	public static function getUrl(\notification\Notification $eNotification): string {

		return \structure\StructureUi::urlBase($eNotification['eStructure']).'/banque/operations?bankAccount='.$eNotification['reference'];

	}

}
?>
