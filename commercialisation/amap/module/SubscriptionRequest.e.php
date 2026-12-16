<?php
namespace amap;

/**
 * La demande de l'adhérent titulaire sur sa souscription signée, que le producteur accepte ou
 * refuse. Ce que le changement de formule fait à la saison ne s'écrit pas sur la demande : la
 * signature de la nouvelle souscription le recalcule (arbitrage du 11/10, H3), et le panneau
 * comme la carte du producteur le lisent par `SubscriptionRequestLib::prepareChange()`.
 */
class SubscriptionRequest extends SubscriptionRequestElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'subscription' => Subscription::getSelection(),
			'product' => ['name', 'vignette', 'profile', 'unit'],
			'distribution' => ['status', 'shopDate' => ['deliveryDate']],
			'subscriptionNew' => ['status'],
			'createdBy' => ['firstName', 'lastName']
		];

	}

	/**
	 * Ceux qui lisent la souscription lisent ses demandes : le producteur et le collectif, l'adhérent
	 * et le second adhérent, qui voit la demande en cours sans pouvoir la retirer (H8).
	 */
	public function canRead(): bool {

		$this->expects(['subscription']);

		return $this['subscription']->canRead();

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retomberait sur `canRead()`, qui s'ouvre au collectif,
	 * au producteur et au second adhérent. Seul le titulaire demande et retire, parce que c'est lui
	 * qui règle la saison (arbitrage du 11/10, H8). Le producteur répond par ses
	 * propres droits, jamais par celui-ci.
	 */
	public function canWrite(): bool {

		$this->expects(['subscription' => ['customer']]);

		return $this['subscription']['customer']->canPublic();

	}

	/**
	 * ⚠️ Épinglé, l'héritage coupé : `acceptCreate()` retombe sur `acceptWrite()`, et une demande neuve
	 * ne porte pas encore de `status`.
	 *
	 * La demande ne se pose que sur ce qui peut changer de formule : une souscription signée d'un panier
	 * de saison, une commande par date n'ayant pas de formule. Le reste est ce que
	 * `SubscriptionRequestLib::prepareChange()` a posé sur l'élément : le délai du contrat, une
	 * distribution encore ouverte pour servir la nouvelle formule, une autre formule à proposer, aucune
	 * demande déjà en attente, ni aucune demande acceptée dont la nouvelle souscription attend encore la
	 * signature : l'adhérent signe d'abord le changement qu'il a obtenu.
	 *
	 * Le producteur doit aussi être encore rattaché à l'AMAP : retiré, il livre jusqu'à leur fin les
	 * souscriptions que le bureau a gardées (`ProducerLib::retire()`), telles qu'elles ont été gardées
	 * (arbitrage sur G10-02).
	 *
	 * L'arrêt que l'adhérent demande a sa propre porte (`acceptStop()`) : il ne dépend ni de la formule
	 * ni du délai de changement.
	 */
	public function acceptCreate(): bool {

		$this->expects(['type']);

		if($this['type'] === SubscriptionRequest::STOP) {
			return $this->acceptStop();
		}

		$this->expects([
			'subscription' => ['status', 'contract' => ['profile', 'changeDelay', 'producer' => ['status']]],
			'changeDeadline', 'eDistributionFirst', 'cContractProductOffered', 'eSubscriptionRequestWaiting', 'eSubscriptionRequestAccepted'
		]);

		$eSubscription = $this['subscription'];

		// Le changement de formule fait naître une souscription, que l'acceptation et la signature pèsent
		// déjà : un collectif fermé ne la laisse pas non plus demander, pour qu'aucune demande n'attende
		// un geste qui sera refusé. L'arrêt, lui, reste ouvert (`acceptStop()`).
		return (
			$eSubscription->acceptWrite() and
			$eSubscription['status'] === Subscription::SIGNED and
			$eSubscription['contract']['producer']['status'] === Producer::ACTIVE and
			$eSubscription['contract']->acceptNewSubscription() and
			$eSubscription['contract']['profile'] === Contract::SEASON_BASKET and
			$this['changeDeadline'] !== NULL and
			\Clock::date() <= $this['changeDeadline'] and
			$this['eDistributionFirst']->notEmpty() and
			$this['cContractProductOffered']->notEmpty() and
			$this['eSubscriptionRequestWaiting']->empty() and
			$this['eSubscriptionRequestAccepted']->empty()
		);

	}

	public function assertCreate(): bool {
		return ($this->acceptCreate() and $this->canCreate());
	}

	/**
	 * La porte de l'annulation que le bureau demande au producteur en retirant l'adhérent de l'AMAP
	 * (`CustomerLib::retire()`), lue sur ce que `SubscriptionRequestLib::prepareChange()` a posé : une
	 * souscription signée, qu'aucun changement signé n'a remplacée, une distribution encore ouverte
	 * d'où l'annulation part, et aucune demande qui attend la réponse du producteur ou la signature de
	 * l'adhérent. Le droit est celui du bureau sur la fiche de l'adhérent, que la page vérifie.
	 */
	public function acceptCancel(): bool {

		$this->expects([
			'subscription' => ['status'],
			'eDistributionFirst', 'eSubscriptionRequestWaiting', 'eSubscriptionRequestAccepted', 'eSubscriptionRequestReplaced'
		]);

		return (
			$this['subscription']['status'] === Subscription::SIGNED and
			$this['eDistributionFirst']->notEmpty() and
			$this['eSubscriptionRequestWaiting']->empty() and
			$this['eSubscriptionRequestAccepted']->empty() and
			$this['eSubscriptionRequestReplaced']->empty()
		);

	}

	/**
	 * La porte de l'arrêt que l'adhérent titulaire demande au producteur (arbitrage sur G10-11) :
	 * celle de l'annulation du bureau, sur une souscription et un contrat qui s'écrivent encore. Ni
	 * délai ni profil : un arrêt se demande tant qu'une distribution peut encore sortir.
	 */
	public function acceptStop(): bool {

		$this->expects(['subscription' => ['status', 'contract']]);

		return (
			$this['subscription']->acceptWrite() and
			$this->acceptCancel()
		);

	}

	/**
	 * Une demande se retire tant que le producteur n'a pas répondu. L'annulation ne se retire pas :
	 * c'est le bureau qui l'a demandée en retirant l'adhérent de l'AMAP, et non l'adhérent.
	 */
	public function acceptWithdraw(): bool {

		$this->expects(['type', 'status']);

		return (
			in_array($this['type'], [SubscriptionRequest::CHANGE, SubscriptionRequest::STOP], TRUE) and
			$this['status'] === SubscriptionRequest::WAITING
		);

	}

	public function assertWithdraw(): bool {
		return ($this->acceptWithdraw() and $this->canWrite());
	}

	/**
	 * Le producteur du contrat répond, par le droit de gérer sa structure. Le collectif lit la demande
	 * sans y répondre, la formule et le prix étant ceux du producteur : le bureau résilie ou change la
	 * formule lui-même (`Subscription::canActAs()`), il ne répond pas à la place du producteur.
	 */
	public function canAnswer(): bool {

		$this->expects(['subscription' => ['contract' => ['producer' => ['producer']]]]);

		return $this['subscription']['contract']['producer']['producer']->canManage();

	}

	/**
	 * Une demande reçoit une réponse, une seule, tant qu'elle attend : ni retirée, ni déjà répondue.
	 * Un changement de formule comme une annulation : l'accord ouvre la nouvelle formule ou résilie
	 * (`SubscriptionRequestLib::accept()`).
	 */
	public function acceptAnswer(): bool {

		$this->expects(['status']);

		return ($this['status'] === SubscriptionRequest::WAITING);

	}

	public function assertAnswer(): bool {
		return ($this->acceptAnswer() and $this->canAnswer());
	}

	/**
	 * Un arrêt n'attend une réponse que tant qu'il a une distribution à retirer : la date choisie, ou
	 * la première encore ouverte après elle (`SubscriptionRequestLib::getDistributionFrom()`). Sans
	 * elle, il reste sans effet, sans accord ni refus : la souscription reste signée et va à son
	 * terme (arbitrage du 13/10 sur G10-11). La ligne garde son état en base, aucun geste ne
	 * marquant l'instant où la dernière distribution se ferme, et c'est cette porte que lisent les
	 * fiches, « À traiter », les compteurs et les deux réponses.
	 *
	 * Un changement de formule et une annulation attendent toujours leur réponse : l'accord y dit
	 * lui-même ce qui le retient (`distribution.closed`, `distribution.over`), et le refus rend la main.
	 */
	public function acceptWait(): bool {

		$this->expects(['type', 'eDistributionFirst']);

		return (
			$this['type'] !== SubscriptionRequest::STOP or
			$this['eDistributionFirst']->notEmpty()
		);

	}

	/**
	 * L'accord s'ajoute à la réponse : un changement de formule ne s'accepte plus chez un producteur
	 * retiré de l'AMAP, même posé avant le retrait, parce qu'il livre les souscriptions gardées telles
	 * qu'elles ont été gardées (arbitrage sur G10-02). Il reste à le refuser, ce qui rend la
	 * main à l'adhérent. Une annulation s'accepte toujours : c'est celle que le bureau demande en
	 * retirant le producteur. Un arrêt aussi, qui ne fait que retirer des paniers à ce qu'il livre,
	 * tant qu'il lui en reste à retirer (`acceptWait()`, que l'accord lit sur la demande préparée).
	 *
	 * Un changement de formule ne s'accepte pas non plus dans un collectif fermé : l'accord y crée
	 * une souscription, ce que le collectif ne prend plus (`Contract::acceptNewSubscription()`).
	 */
	public function acceptAccept(): bool {

		$this->expects(['type', 'subscription' => ['contract' => ['producer' => ['status']]]]);

		return (
			$this->acceptAnswer() and
			(
				$this['type'] !== SubscriptionRequest::CHANGE or
				(
					$this['subscription']['contract']['producer']['status'] === Producer::ACTIVE and
					$this['subscription']['contract']->acceptNewSubscription()
				)
			)
		);

	}

	public function assertAccept(): bool {
		return ($this->acceptAccept() and $this->canAnswer());
	}

	/**
	 * La formule acceptée se signe tant que la souscription qu'elle remplace est encore signée
	 * (`acceptSignFrom()`), qu'une distribution ouverte peut la commencer et que le contrat la propose
	 * encore, lu au jour de la signature (`SubscriptionRequestLib::prepareSignature()`).
	 */
	public function acceptSign(): bool {

		if($this->acceptSignFrom() === FALSE) {
			return FALSE;
		}

		$this->expects(['eDistributionFirst', 'change']);

		return ($this['eDistributionFirst']->notEmpty() and $this['change'] !== []);

	}

	/**
	 * Une résiliation posée par le producteur ou le bureau après l'accord l'emporte sur lui (décision du
	 * 17/11) : la nouvelle formule ne se signe plus, et rien ne bascule d'une souscription qui a déjà
	 * rendu ses dates et ses places. La signature la relit sous verrou (`SubscriptionRequestLib::sign()`).
	 */
	public function acceptSignFrom(): bool {

		$this->expects(['subscription' => ['status']]);

		return ($this['subscription']['status'] === Subscription::SIGNED);

	}

	public static function properties(\PropertyList $l): void {

		// Le schéma laisse le mot vide, parce qu'une demande acceptée ou retirée n'en porte pas : le refus
		// seul l'exige, et c'est la seule liste qui le construit (`getPropertiesRefuse()`).
		$l->property('refusedReason')
			->addAfterCheck('missing', fn(?string $refusedReason): bool => $refusedReason !== NULL);

		// La demande pointe le produit et non la ligne du contrat, comme la souscription : rien au schéma
		// n'empêche de poster un produit que le contrat ne retient pas, ou la formule déjà prise. La
		// liste réduite par le Lib est la seule règle.
		$l->property('product')
			->addAfterCheck('offered', function(\product\Product $eProduct): bool {

				$this->expects(['cContractProductOffered']);

				return (
					$eProduct->notEmpty() and
					$this['cContractProductOffered']->offsetExists($eProduct['id'])
				);

			});

		// L'arrêt part d'une distribution de la souscription que sa vente n'a pas encore prise : la
		// liste lue par le Lib (`SubscriptionRequestLib::prepareChange()`) est la seule règle, le schéma
		// acceptant n'importe quelle distribution de la base.
		$l->property('distribution')
			->addAfterCheck('open', function(Distribution $eDistribution): bool {

				$this->expects(['cDistributionOpen']);

				return (
					$eDistribution->notEmpty() and
					$this['cDistributionOpen']->offsetExists($eDistribution['id'])
				);

			});

	}

}
?>
