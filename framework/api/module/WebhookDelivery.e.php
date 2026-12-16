<?php
namespace api;

class WebhookDelivery extends WebhookDeliveryElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Ce que l'écran d'une structure lit d'un envoi.
	 */
	public static function getSelectionScreen(): array {

		return [
			'id', 'webhook', 'reference', 'kind',
			'event' => ['type'],
			'status', 'tries', 'nextTryAt', 'code', 'time', 'error',
			'createdAt', 'sentAt', 'resentAt'
		];

	}

	/**
	 * Le nombre d'essais au-delà duquel un envoi est clos en échec, que l'écran montre aussi.
	 */
	public function getTriesMaximum(): int {

		$this->expects(['kind']);

		return match($this['kind']) {
			WebhookDelivery::EVENT => WebhookDeliveryLib::TRIES,
			WebhookDelivery::VERIFY, WebhookDelivery::TEST => WebhookDeliveryLib::VERIFY_TRIES,
		};

	}

	/**
	 * Un envoi d'événement en échec définitif se renvoie une fois par heure au plus. Un envoi de la
	 * veille de la purge ne se renvoie plus : son événement peut partir avant lui, la purge les jugeant
	 * chacun par sa date (`WebhookEventLib::clean()`), et l'envoi n'aurait plus rien à porter.
	 */
	public function acceptResend(): bool {
		return ($this->getResendRefusal() === NULL);
	}

	/**
	 * Le refus d'un renvoi, ou NULL s'il part. Un envoi reparti dans l'heure n'est refusé pour ce délai que
	 * tant qu'il attend ou échoue encore : livré ou écarté, il ne repartira plus, même une heure après.
	 */
	public function getResendRefusal(): ?string {

		$this->expects(['kind', 'status', 'resentAt', 'createdAt']);

		if(
			$this['kind'] !== WebhookDelivery::EVENT or
			$this['createdAt'] <= self::getRetainedAfter()
		) {
			return 'notResendable';
		}

		if(
			in_array($this['status'], [WebhookDelivery::PENDING, WebhookDelivery::FAILED]) and
			$this['resentAt'] !== NULL and
			$this['resentAt'] >= self::getResentBefore()
		) {
			return 'resentRecently';
		}

		if($this['status'] !== WebhookDelivery::FAILED) {
			return 'notResendable';
		}

		return NULL;

	}

	/** La date avant laquelle un envoi doit être reparti pour repartir de nouveau. */
	public static function getResentBefore(): string {

		return date('Y-m-d H:i:s', \Clock::shift('-1 hour'));

	}

	/** Le nombre de jours pendant lesquels un envoi se renvoie, un de moins que la rétention (`acceptResend()`). */
	public static function getRetainedDays(): int {

		return ApiSetting::WEBHOOK_RETENTION_DAYS - 1;

	}

	/**
	 * Un envoi d'événement qui attend encore son premier essai reçoit le fait suivant de sa ressource, au lieu
	 * d'un envoi neuf (`WebhookEventLib::emitByElements()`) : il partira avec l'état relu à l'envoi. Un envoi déjà
	 * essayé repart sous le même `webhook-id`, qu'un intégrateur a pu traiter avant de répondre en erreur et
	 * écarterait comme un doublon, sans lire l'état d'après. Un envoi de la veille de la purge ne reçoit plus rien,
	 * pour la même raison qu'il ne se renvoie plus.
	 */
	public function acceptMerge(): bool {

		$this->expects(['kind', 'status', 'tries', 'createdAt']);

		return (
			$this['kind'] === WebhookDelivery::EVENT and
			$this['status'] === WebhookDelivery::PENDING and
			$this['tries'] === 0 and
			$this['createdAt'] > self::getRetainedAfter()
		);

	}

	/** La date après laquelle un envoi est né pour garder son événement jusqu'à son dernier essai. */
	private static function getRetainedAfter(): string {

		return date('Y-m-d H:i:s', \Clock::shift('-'.self::getRetainedDays().' days'));

	}

}
?>
