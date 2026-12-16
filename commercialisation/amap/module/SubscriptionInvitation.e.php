<?php
namespace amap;

/**
 * L'invitation d'un second adhérent, envoyée par le titulaire de la souscription. L'invité y répond
 * sous le compte qui porte l'adresse invitée, depuis le lien de l'e-mail ou depuis la carte de son
 * accueil : le compte qui porte l'adresse suffit, comme pour une invitation à rejoindre une structure
 * (`structure\InviteLib::getValidByUser()`). Le jeton borne la réponse à une invitation et ne sert
 * qu'une fois.
 */
class SubscriptionInvitation extends SubscriptionInvitationElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'subscription' => Subscription::getSelection(),
			'customer' => ['user', 'firstName', 'lastName', 'name', 'email', 'status']
		];

	}

	/** Ceux qui lisent la souscription lisent son invitation. */
	public function canRead(): bool {

		$this->expects(['subscription']);

		return $this['subscription']->canRead();

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retomberait sur `canRead()`, qui s'ouvre au collectif et
	 * au producteur. Seul le titulaire invite et retire son invitation, le producteur désignant le
	 * second adhérent par la fiche de la souscription.
	 */
	public function canWrite(): bool {

		$this->expects(['subscription' => ['customer']]);

		return $this['subscription']['customer']->canPublic();

	}

	/**
	 * ⚠️ Épinglé, l'héritage coupé : `acceptCreate()` retombe sur `acceptWrite()`, et une invitation
	 * neuve ne porte pas encore de `status`.
	 *
	 * On invite sur une souscription signée qui court encore et n'a pas de second adhérent, et qui n'a
	 * pas déjà une invitation en cours : une seule à la fois, pour que deux personnes ne puissent pas
	 * accepter la même place. `SubscriptionInvitationLib::create()` repose la question sous verrou.
	 *
	 * Chez un producteur retiré de l'AMAP, on n'invite plus : il livre jusqu'à leur fin les
	 * souscriptions que le bureau a gardées, telles qu'elles ont été gardées (arbitrage sur
	 * G10-02).
	 *
	 * Sur un collectif fermé non plus (`Contract::acceptNewSubscription()`) : devenir second adhérent
	 * est un engagement nouveau, et l'invitation ne mènerait à rien.
	 */
	public function acceptCreate(): bool {

		$this->expects(['subscription' => ['status', 'endAt', 'customerSecond', 'contract' => ['producer' => ['status']]], 'eSubscriptionInvitationRunning']);

		return (
			$this['subscription']['status'] === Subscription::SIGNED and
			$this['subscription']['contract']['producer']['status'] === Producer::ACTIVE and
			$this['subscription']['contract']->acceptNewSubscription() and
			SubscriptionLib::isRunning($this['subscription']) and
			$this['subscription']['customerSecond']->empty() and
			$this['eSubscriptionInvitationRunning']->empty()
		);

	}

	/**
	 * Le titulaire retire une invitation tant qu'elle attend, celle de l'invité comme celle du bureau :
	 * la demande d'adhésion d'une invitation retirée reste à l'invité, qui adhère sans partager.
	 */
	public function acceptCancel(): bool {
		return $this->isRunning();
	}

	public function assertCancel(): bool {
		return ($this->acceptCancel() and $this->canWrite());
	}

	/**
	 * L'invité répond tant que le lien vaut : après sa demande d'adhésion, c'est au bureau de répondre.
	 * Une invitation envoyée avant que la souscription cesse de se partager ne vaut plus après, comme
	 * celle qu'on ne peut plus envoyer (`acceptCreate()`).
	 */
	public function acceptAnswer(): bool {

		return (
			$this->isSent() and
			$this->getShareRefusal() === NULL
		);

	}

	/**
	 * L'invité refuse tant que le lien vaut, même quand la souscription ne se partage plus : refuser
	 * n'engage personne, et libère sa liste d'invitations en attente d'une invitation sans issue.
	 */
	public function acceptDecline(): bool {
		return $this->isSent();
	}

	/**
	 * Ce qui empêche la souscription de se partager depuis l'envoi de l'invitation, en clé de son refus
	 * (`Alert.u.php`), ou `NULL` quand elle se partage encore : les termes d'état de `acceptCreate()`,
	 * une raison chacun pour que l'invité et le titulaire lisent la bonne. Une souscription résiliée,
	 * par un arrêt, par le bureau ou au retrait du producteur, court encore sur ses dates gardées et
	 * ne se partage pas pour autant, d'où `SIGNED` lu avant `isRunning()`.
	 */
	public function getShareRefusal(): ?string {

		$this->expects(['subscription' => ['status', 'endAt', 'contract' => ['producer' => ['status']]]]);

		$eSubscription = $this['subscription'];

		if($eSubscription['contract']->acceptNewSubscription() === FALSE) {
			return 'status.closed';
		} else if($eSubscription['contract']['producer']['status'] !== Producer::ACTIVE) {
			return 'producer.retired';
		} else if($eSubscription['status'] !== Subscription::SIGNED) {
			return 'subscription.stopped';
		} else if(SubscriptionLib::isRunning($eSubscription) === FALSE) {
			return 'subscription.ended';
		} else {
			return NULL;
		}

	}

	/**
	 * Le compte qui répond doit porter l'adresse invitée. Le jeton seul ne suffit pas : un e-mail se
	 * transfère, et le partage engage la personne à qui il a été adressé.
	 */
	public function canAnswer(\user\User $eUser): bool {

		$this->expects(['email']);

		return (
			$eUser->notEmpty() and
			mb_strtolower($eUser['email']) === mb_strtolower($this['email'])
		);

	}

	/*
	 * Une invitation attend tant que son lien vaut, ou tant que le bureau n'a pas répondu à la demande
	 * d'adhésion qu'elle a fait naître : une seule à la fois par souscription, dans les deux cas. Une
	 * invitation échue garde `SENT` en base : aucune tâche ne l'écrit, elle se lit comme sans réponse
	 * possible dès le lendemain de `expiresAt`. Une demande au bureau n'a pas d'échéance, le bureau
	 * répondant à son rythme. Ces deux règles ne s'écrivent qu'ici, une fois pour l'élément et une
	 * fois pour le modèle.
	 */

	public function isSent(): bool {

		$this->expects(['status', 'expiresAt']);

		return (
			$this['status'] === SubscriptionInvitation::SENT and
			$this['expiresAt'] >= \Clock::date()
		);

	}

	public function isRunning(): bool {

		$this->expects(['status']);

		return (
			$this->isSent() or
			$this['status'] === SubscriptionInvitation::ASKED
		);

	}

	public static function whereSent(SubscriptionInvitationModel $mSubscriptionInvitation): SubscriptionInvitationModel {

		return $mSubscriptionInvitation
			->whereStatus(SubscriptionInvitation::SENT)
			->whereExpiresAt('>=', \Clock::date());

	}

	public static function whereRunning(SubscriptionInvitationModel $mSubscriptionInvitation): SubscriptionInvitationModel {

		return $mSubscriptionInvitation->or(
			fn() => SubscriptionInvitation::whereSent($this),
			fn() => $this->whereStatus(SubscriptionInvitation::ASKED)
		);

	}

	public function getNewToken(): string {
		return bin2hex(random_bytes(15));
	}

	public static function properties(\PropertyList $l): void {

		// Le titulaire ne s'invite pas lui-même : le partage serait une seule personne écrite deux fois.
		$l->property('email')
			->addAfterCheck('holder', function(string $email): bool {

				$this->expects(['emailsHolder']);

				return (in_array(mb_strtolower($email), $this['emailsHolder'], TRUE) === FALSE);

			});

		// Le ménage ne se déclare qu'avec la cotisation par ménage : c'est elle seule qui dispense
		// l'invité d'adhérer. Ailleurs, la case n'est pas offerte et la valeur postée ne compte pas.
		$l->property('household')
			->addAfterCast('per', function(bool &$household): bool {

				$this->expects(['eConfiguration']);

				if($this['eConfiguration']['membershipPer'] !== Configuration::HOUSEHOLD) {
					$household = FALSE;
				}

				return TRUE;

			});

	}

}
?>
