<?php
namespace api;

/**
 * Les échanges entre le demandeur et l'équipe sur une demande d'accès, tous en base commune. La date du
 * dernier message de chaque côté est recopiée sur la demande (`requesterSentAt`, `teamSentAt`), à côté de
 * sa dernière lecture : le non-lu se lit sur la ligne de la demande, sans compter ses messages.
 */
class ClientRequestMessageLib extends ClientRequestMessageCrud {

	/* Chaque message du demandeur écrit à l'équipe par e-mail : un plafond par compte, pour que le fil ne
	   serve pas à l'inonder. L'équipe n'en a pas. */
	const WINDOW_THROTTLE = 86400;
	const LIMIT_THROTTLE_USER = 20;

	#[\Override]
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['content'];
	}

	#[\Override]
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	public static function getByRequest(ClientRequest $eClientRequest): \Collection {

		return ClientRequestMessage::model()
			->select(ClientRequestMessage::getSelection() + [
				'user' => ['firstName', 'lastName', 'vignette'],
			])
			->whereRequest($eClientRequest)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le fil d'une demande, en sous-sélection de sa lecture (`ClientRequestLib::getByUser()`).
	 */
	public static function delegateByRequest(): ClientRequestMessageModel {

		return new ClientRequestMessageModel()
			->select(ClientRequestMessage::getSelection() + [
				'user' => ['firstName', 'lastName', 'vignette'],
			])
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->delegateCollection('request');

	}

	/**
	 * Marque chaque message que `$side` n'a pas lu : un message de l'autre côté écrit depuis sa dernière lecture,
	 * à la seconde, comme `ClientRequestLib::getTeamUnreadSql()`.
	 */
	public static function fillUnread(ClientRequest $eClientRequest, \Collection $cClientRequestMessage, string $side): void {

		$readAt = match($side) {
			ClientRequestMessage::REQUESTER => $eClientRequest['requesterReadAt'],
			ClientRequestMessage::TEAM => $eClientRequest['teamReadAt'],
		};

		foreach($cClientRequestMessage as $eClientRequestMessage) {
			$eClientRequestMessage['unread'] = (
				$eClientRequestMessage['side'] !== $side and
				($readAt === NULL or $eClientRequestMessage['createdAt'] >= $readAt)
			);
		}

	}

	/**
	 * Le fil que l'on vient de lire en entier, aussitôt après `markRead()`.
	 */
	public static function fillRead(\Collection $cClientRequestMessage): void {

		foreach($cClientRequestMessage as $eClientRequestMessage) {
			$eClientRequestMessage['unread'] = FALSE;
		}

	}

	/**
	 * Le compte avance à chaque message qui a passé `build()`, et se juge sur la valeur que rend l'incrément,
	 * comme `ClientRequestLib::checkThrottle()`.
	 */
	public static function checkThrottle(\user\User $eUser): bool {
		return (\user\ThrottleLib::increment('api-request-message-user', (string)$eUser['id'], self::WINDOW_THROTTLE) <= self::LIMIT_THROTTLE_USER);
	}

	/**
	 * `$notify` reste vrai pour un message des échanges. Le message d'une décision ne prévient pas : l'e-mail de
	 * l'accord ou du refus le cite.
	 */
	#[\Override]
	public static function create(ClientRequestMessage $e, bool $notify = TRUE): void {

		$e->expects(['side', 'request', 'content']);

		if(
			$e['side'] === ClientRequestMessage::REQUESTER and
			self::checkThrottle(\user\ConnectionLib::getOnline()) === FALSE
		) {
			ClientRequestMessage::fail('throttled');
			return;
		}

		$eClientRequest = $e['request'];

		$property = match($e['side']) {
			ClientRequestMessage::REQUESTER => 'requesterSentAt',
			ClientRequestMessage::TEAM => 'teamSentAt',
		};

		ClientRequestMessage::model()->beginTransaction();

		parent::create($e);

		// Écrite après le message, à la même horloge que lui : la date de la demande n'est jamais antérieure au message qu'elle signale.
		ClientRequestLib::update(new ClientRequest([
			'id' => $eClientRequest['id'],
			$property => new \Sql('NOW()'),
		]), [$property]);

		ClientRequestMessage::model()->commit();

		if($notify) {
			self::notify($e);
		}

	}

	/**
	 * Prévient l'autre côté, hors transaction : un incident d'envoi ne doit pas faire perdre un message déjà
	 * enregistré. Un message du demandeur ne poste rien sur Discord, qui ne signale que les demandes neuves.
	 */
	private static function notify(ClientRequestMessage $e): void {

		$eClientRequest = ClientRequestLib::getById($e['request']['id'], ClientRequestLib::getSelectionRead());

		$ui = new ClientRequestMessageUi();

		match($e['side']) {
			ClientRequestMessage::REQUESTER => ApiSetting::mailTeam($ui->getTeamMail($eClientRequest, $e)),
			ClientRequestMessage::TEAM => ApiSetting::mail($eClientRequest['user']['email'], $ui->getRequesterMail($eClientRequest, $e)),
		};

	}

	/**
	 * Pose la dernière lecture d'un côté. L'appelant ne l'appelle que sur un fil qui a du non-lu, pour ne pas
	 * écrire à chaque affichage. L'élément de l'appelant garde la lecture d'avant, celle que la page affiche.
	 */
	public static function markRead(ClientRequest $eClientRequest, string $side): void {

		$property = match($side) {
			ClientRequestMessage::REQUESTER => 'requesterReadAt',
			ClientRequestMessage::TEAM => 'teamReadAt',
		};

		ClientRequestLib::update(new ClientRequest([
			'id' => $eClientRequest['id'],
			$property => new \Sql('NOW()'),
		]), [$property]);

	}

}
?>
