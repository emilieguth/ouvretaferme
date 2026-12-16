<?php
namespace amap;

class SubscriptionRequestUi {

	public function __construct() {
		\Asset::css('amap', 'subscription.css');
		\Asset::js('amap', 'subscription.js');
	}

	public static function urlCreate(Subscription $eSubscription): string {
		return '/amap/subscriptionRequest:create?subscription='.$eSubscription['id'];
	}

	public static function urlStop(Subscription $eSubscription): string {
		return '/amap/subscriptionRequest:create?subscription='.$eSubscription['id'].'&type='.SubscriptionRequest::STOP;
	}

	/** L'origine nomme l'écran du producteur d'où part le refus, où mène la page entière. */
	public static function urlRefuse(SubscriptionRequest $eSubscriptionRequest, string $origin): string {
		return '/amap/subscriptionRequest:refuse?id='.$eSubscriptionRequest['id'].'&origin='.$origin;
	}

	/**
	 * Sur l'accueil AMAP du producteur, les demandes qui attendent sa réponse, chacune avec ce qu'elle
	 * change à ce qu'il livre, puis à l'argent, au jour où il la lit. Un membre de la structure qui
	 * n'en gère pas les souscriptions lit la carte sans les deux gestes (`assertAnswer()`), et un
	 * changement chez un producteur retiré n'offre que le refus (`assertAccept()`).
	 */
	public function getProducer(\Collection $cSubscriptionRequest): string {
		return ProducerUi::getTodoTitle($cSubscriptionRequest->count()).$this->getDecks($cSubscriptionRequest, 'subscription');
	}

	/**
	 * La fiche côté collectif : l'annulation que le producteur a refusée, en constat
	 * (`getRefusedCollective()`), puis le bloc « À traiter » du changement qui attend le producteur. Le
	 * refus ne bloque pas une demande neuve (`SubscriptionRequestLib::lockForRequest()`), les deux
	 * peuvent donc se suivre.
	 */
	public function getCollective(Subscription $eSubscription, SubscriptionRequest $eSubscriptionRequestRefusedCancel, \Collection $cSubscriptionRequest): string {

		return $this->getRefusedCollective($eSubscription, $eSubscriptionRequestRefusedCancel).ProducerUi::getTodoTitle($cSubscriptionRequest->count()).$this->getDecks($cSubscriptionRequest, 'subscription');

	}

	/**
	 * Les cartes seules, que l'accueil AMAP du producteur range sous un « À traiter » qui compte aussi
	 * les places libérées qu'il peut proposer.
	 */
	public function getProducerDecks(\Collection $cSubscriptionRequest): string {
		return $this->getDecks($cSubscriptionRequest, 'amap');
	}

	/** Les cartes, dont le refus nomme l'écran où elles se lisent. */
	private function getDecks(\Collection $cSubscriptionRequest, string $origin): string {

		$h = '';

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {
			$h .= $this->getProducerDeck($eSubscriptionRequest, $origin);
		}

		return $h;

	}

	/**
	 * L'enveloppe commune aux deux demandes : la tête dit la demande et sa date, le pli ce qu'elle
	 * change, la bande les deux gestes. L'icône, le titre, les rangs et la confirmation de l'accord
	 * viennent de la demande (`getProducerChangeContent()`, `getProducerCancelContent()`).
	 */
	protected function getProducerDeck(SubscriptionRequest $eSubscriptionRequest, string $origin): string {

		[$icon, $title, $rows, $confirm] = match($eSubscriptionRequest['type']) {
			SubscriptionRequest::CHANGE => $this->getProducerChangeContent($eSubscriptionRequest),
			SubscriptionRequest::CANCEL => $this->getProducerCancelContent($eSubscriptionRequest),
			SubscriptionRequest::STOP => $this->getProducerStopContent($eSubscriptionRequest)
		};

		$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];

		$h = '<div class="util-deck util-deck-open util-deck-accent-todo mb-2">';

			$h .= \main\DesignUi::getDeckHead($icon, 'commercialisation', $title, $eDistributionFirst->empty()
				? s("Le {date}", ['date' => \util\DateUi::numeric($eSubscriptionRequest['createdAt'], \util\DateUi::DATE)])
				: s("Le {date}, à partir du {first}", ['date' => \util\DateUi::numeric($eSubscriptionRequest['createdAt'], \util\DateUi::DATE), 'first' => self::getDistributionDate($eDistributionFirst)]));

			$h .= '<div class="util-deck-fold">';
				$h .= $rows;
			$h .= '</div>';

			if($eSubscriptionRequest->assertAnswer()) {

				$accept = $eSubscriptionRequest->assertAccept();

				$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-'.($accept ? 2 : 1).'">';
					if($accept) {
						$h .= '<a data-ajax="/amap/subscriptionRequest:doAccept" post-id="'.$eSubscriptionRequest['id'].'" class="btn btn-sm btn-commercialisation-light" data-confirm="'.$confirm.'">'.\Asset::icon('check-lg').' '.s("Accepter").'</a>';
					}
					$h .= '<a href="'.self::urlRefuse($eSubscriptionRequest, $origin).'" class="btn btn-sm btn-commercialisation-light">'.\Asset::icon('x-lg').' '.s("Refuser").'</a>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le changement de formule : la formule demandée, nommée comme le contrat la propose encore, ou
	 * par son nom seul quand il ne la propose plus.
	 */
	protected function getProducerChangeContent(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$offered = $eSubscriptionRequest['cContractProductOffered']->offsetExists($eSubscriptionRequest['product']['id']);

		$values = [
			'customer' => encode($eSubscription['customer']->getName()),
			'product' => $offered ? ContractProductUi::getName($eSubscriptionRequest['cContractProductOffered'][$eSubscriptionRequest['product']['id']]) : encode($eSubscriptionRequest['product']['name'])
		];

		return [
			'arrow-left-right',
			s("{customer} demande à passer au produit {product}", $values),
			$this->getProducerRows($eSubscriptionRequest, $offered),
			s("Accepter le changement de produit ? L'adhérent reçoit la nouvelle souscription à signer.")
		];

	}

	/**
	 * L'annulation que le bureau demande en retirant l'adhérent de l'AMAP : les paniers qui ne seront
	 * plus livrés, puis l'argent, comme sur la carte d'un changement de formule, sur ce que
	 * `SubscriptionRequestLib::prepareCancel()` a posé. Accepter résilie, refuser rend la main au
	 * bureau.
	 */
	protected function getProducerCancelContent(SubscriptionRequest $eSubscriptionRequest): array {

		$eSubscription = $eSubscriptionRequest['subscription'];

		$values = [
			'amap' => encode($eSubscription['contract']['producer']['amap']['name']),
			'customer' => encode($eSubscription['customer']->getName())
		];

		return [
			'person-dash',
			s("{customer} ne fait plus partie de {amap}, qui demande d'annuler sa souscription", $values),
			$this->getProducerCancelRows($eSubscriptionRequest),
			s("Accepter l'annulation ? Vous résiliez la souscription et ne faites plus ses livraisons à venir.")
		];

	}

	/**
	 * L'arrêt que l'adhérent demande lui-même : les mêmes rangs que l'annulation du bureau, sous une
	 * tête qui dit qui demande. Accepter résilie, refuser laisse la souscription courir et prévient
	 * l'adhérent. La confirmation nomme la date d'où l'accord partirait : les paniers d'avant elle
	 * restent livrés (`SubscriptionRequestLib::getDistributionFrom()`). Un arrêt qui n'a plus de date
	 * d'où partir n'a pas de carte (`SubscriptionRequestLib::getWaitingByProducer()`).
	 */
	protected function getProducerStopContent(SubscriptionRequest $eSubscriptionRequest): array {

		return [
			'person-dash',
			s("{value} demande à arrêter sa souscription", encode($eSubscriptionRequest['subscription']['customer']->getName())),
			$this->getProducerCancelRows($eSubscriptionRequest),
			s("Accepter l'arrêt ? Vous résiliez la souscription et ne faites plus ses livraisons à partir du {value}.", self::getDistributionDate($eSubscriptionRequest['eDistributionFirst']))
		];

	}

	/**
	 * Ce que l'annulation ou l'arrêt retire à la saison, puis ce que la saison devient. Sans
	 * distribution d'où partir, l'accord d'une annulation est refusé
	 * (`SubscriptionRequestLib::cancelSubscription()`), et la carte le dit à la place des chiffres.
	 */
	protected function getProducerCancelRows(SubscriptionRequest $eSubscriptionRequest): string {

		$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];

		if($eDistributionFirst->empty()) {
			return self::getDistributionOverRow();
		}

		$eDistributionLast = $eSubscriptionRequest['eDistributionLast'];

		$h = self::getProducerRow(
			s("Livraisons déduites"),
			($eDistributionFirst->is($eDistributionLast)) ?
				s("le {date}", ['date' => \util\DateUi::numeric($eDistributionFirst['shopDate']['deliveryDate'], \util\DateUi::DATE)]) :
				s("du {first} au {last}", ['first' => \util\DateUi::numeric($eDistributionFirst['shopDate']['deliveryDate'], \util\DateUi::DATE), 'last' => \util\DateUi::numeric($eDistributionLast['shopDate']['deliveryDate'], \util\DateUi::DATE)]),
			NULL,
			\util\TextUi::money($eSubscriptionRequest['amountDeducted'])
		);

		$h .= self::getProducerRow(s("Montant du contrat"), '', \util\TextUi::money($eSubscriptionRequest['amountSeasonCurrent']), \util\TextUi::money($eSubscriptionRequest['amountSeasonCanceled']));

		return $h;

	}

	/**
	 * Ce que la demande change, d'abord à ce que le producteur livre, puis à la saison. Une formule que
	 * le contrat ne propose plus n'a plus de chiffres, et la carte le dit à leur place.
	 */
	protected function getProducerRows(SubscriptionRequest $eSubscriptionRequest, bool $offered): string {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];

		if($offered === FALSE or $eDistributionFirst->empty()) {
			return $offered ? self::getDistributionOverRow() : self::getProducerNoticeRow(s("Le contrat ne propose plus ce produit."));
		}

		$eContractProduct = $eSubscriptionRequest['cContractProductOffered'][$eSubscriptionRequest['product']['id']];
		$change = $eSubscriptionRequest['changes'][$eSubscriptionRequest['product']['id']];

		$h = self::getProducerRow(
			s("Produit"),
			s("du {first} au {last}", ['first' => \util\DateUi::numeric($eDistributionFirst['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH), 'last' => \util\DateUi::numeric($eSubscriptionRequest['eDistributionLast']['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH)]),
			self::getFormulaName($eSubscriptionRequest['eContractProductCurrent'], $eSubscription),
			self::getFormulaName($eContractProduct, $eSubscription)
		);

		$h .= self::getProducerRow(s("Montant du contrat"), '', \util\TextUi::money($eSubscriptionRequest['amountSeasonCurrent']), \util\TextUi::money($change['amountSeason']));

		return $h;

	}

	/**
	 * Une ligne de la carte : le libellé et sa précision, puis la valeur, l'ancienne barrée devant.
	 * Quand les deux ne tiennent plus côte à côte, la valeur passe sous le libellé. Le libellé est enveloppé pour cela :
	 * `util-deck-row-name` a une base nulle, et laissé enfant direct de la ligne, il se réduirait au lieu
	 * de faire passer la valeur à la ligne. Une ligne sans valeur n'a que son libellé.
	 */
	protected static function getProducerRow(string $name, string $detail, ?string $before, ?string $after): string {

		$h = '<div class="util-deck-row flex-justify-space-between flex-wrap">';
			$h .= '<div>';
				$h .= '<div class="util-deck-row-name">';
					$h .= $name;
					if($detail !== '') {
						$h .= '<div class="util-annotation">'.$detail.'</div>';
					}
				$h .= '</div>';
			$h .= '</div>';
			if($after !== NULL) {
				$h .= '<div>';
					if($before !== NULL) {
						// `<s>` et non util-strikethrough : l'avant peut être un nom de formule qui passe à la ligne, et
						// le trait unique du composant passerait entre les deux lignes.
						$h .= '<s class="color-muted">'.$before.'</s> ';
					}
					$h .= $after;
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/** Une ligne de la carte qui dit pourquoi elle n'a pas de chiffres à montrer. */
	protected static function getProducerNoticeRow(string $text): string {
		return '<div class="util-deck-row"><span class="util-deck-row-name">'.$text.'</span></div>';
	}

	/** Sans distribution à venir, aucune livraison ne reste à compter ni à déduire. */
	protected static function getDistributionOverRow(): string {
		return self::getProducerNoticeRow(s("La dernière distribution de cette souscription est passée."));
	}

	/**
	 * Le nom de la formule et les parts de l'adhérent quand il en a plusieurs, qui sont celles que la
	 * demande garde. Une souscription dont la ligne a quitté le contrat garde le nom de son produit.
	 */
	protected static function getFormulaName(ContractProduct $eContractProduct, Subscription $eSubscription): string {

		$h = $eContractProduct->empty() ? encode($eSubscription['product']['name']) : ContractProductUi::getName($eContractProduct);

		if($eSubscription['parts'] > 1) {
			$h .= ', '.s("{value} parts", \util\TextUi::number($eSubscription['parts'], NULL));
		}

		return $h;

	}

	/**
	 * Le mot du refus, que l'adhérent lit dans l'e-mail : le producteur ne refuse pas sans dire
	 * pourquoi.
	 */
	public function refuse(SubscriptionRequest $eSubscriptionRequest): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscriptionRequest:doRefuse');

			$h .= $form->hidden('id', $eSubscriptionRequest);

			if($eSubscriptionRequest['origin'] !== NULL) {
				$h .= $form->hidden('origin', $eSubscriptionRequest['origin']);
			}

			// Le mot du refus d'une annulation s'adresse aussi au bureau, qui l'a demandée et le lit sur la fiche
			// de la souscription (`getRefusedCollective()`) ; l'adhérent le lit dans l'e-mail du refus.
			$h .= $form->dynamicGroup($eSubscriptionRequest, 'refusedReason', match($eSubscriptionRequest['type']) {
				SubscriptionRequest::CHANGE, SubscriptionRequest::STOP => NULL,
				SubscriptionRequest::CANCEL => function(\PropertyDescriber $d) {
					$d->label = s("Votre mot à l'adhérent et au bureau de l'AMAP");
				}
			});

			$h .= $form->submit(s("Refuser la demande"));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-request-refuse',
			title: match($eSubscriptionRequest['type']) {
				SubscriptionRequest::CHANGE => s("Refuser le changement de produit"),
				SubscriptionRequest::CANCEL => s("Refuser l'annulation"),
				SubscriptionRequest::STOP => s("Refuser l'arrêt")
			},
			subTitle: encode($eSubscriptionRequest['subscription']['customer']->getName()),
			body: $h
		);

	}

	/**
	 * Sur la fiche de l'adhérent, la demande en attente quand il y en a une, puis ce qu'un changement
	 * de formule accepté ou signé a fait de la souscription. Le titulaire et le second adhérent voient
	 * la même demande, seul le titulaire la retire (arbitrage du 11/10, H8). Les gestes qui
	 * ouvrent une demande sont dans la roue de la fiche (`SubscriptionUi::getMemberGear()`).
	 *
	 * La demande en attente se lit sur l'arrêt préparé, qui existe pour tout contrat : le changement de
	 * formule arrive vide pour une commande par date. L'arrêt sans effet s'y lit aussi, à la
	 * place de la demande en attente, avec son retrait (`getStopIdleMember()`).
	 */
	public function getMember(SubscriptionRequest $eSubscriptionRequest, SubscriptionRequest $eSubscriptionRequestStop): string {

		$eSubscriptionRequestWaiting = $eSubscriptionRequestStop['eSubscriptionRequestWaiting'];

		if($eSubscriptionRequestWaiting->notEmpty()) {
			return $this->getWaiting($eSubscriptionRequestWaiting);
		}

		if($eSubscriptionRequestStop['eSubscriptionRequestStopIdle']->notEmpty()) {
			return $this->getStopIdleMember($eSubscriptionRequestStop['eSubscriptionRequestStopIdle']);
		}

		if($eSubscriptionRequest->empty()) {
			return '';
		}

		$eSubscriptionRequestAccepted = $eSubscriptionRequest['eSubscriptionRequestAccepted'];

		if($eSubscriptionRequestAccepted->notEmpty()) {
			return $this->getAccepted($eSubscriptionRequestAccepted);
		}

		$eSubscriptionRequestReplaced = $eSubscriptionRequest['eSubscriptionRequestReplaced'];

		if($eSubscriptionRequestReplaced->notEmpty()) {
			return $this->getReplaced($eSubscriptionRequestReplaced, SubscriptionUi::urlSubscription($eSubscriptionRequestReplaced['subscription']['contract']['producer']['amap'], $eSubscriptionRequestReplaced['subscriptionNew']));
		}

		return '';

	}

	/**
	 * Le refus du producteur, sur la fiche de l'adhérent jusqu'à sa demande suivante
	 * (`SubscriptionRequestLib::getRefusedLastBySubscription()`, P10) : la date, puis le mot qu'il a
	 * écrit en refusant, sous son nom comme dans l'e-mail du refus (`MailUi`). Le titulaire et le second
	 * adhérent lisent la même phrase, comme pour la demande en attente.
	 */
	public function getRefusedMember(Subscription $eSubscription, SubscriptionRequest $eSubscriptionRequest): string {

		if($eSubscriptionRequest->empty()) {
			return '';
		}

		$producer = encode($eSubscription['contract']['producer']['producer']['name']);

		$values = [
			'producer' => $producer,
			'date' => \util\DateUi::numeric($eSubscriptionRequest['answeredAt'], \util\DateUi::DATE)
		];

		$h = '<div class="util-block-info mb-2">';

			$h .= match($eSubscriptionRequest['type']) {
				SubscriptionRequest::CHANGE => s("{producer} a refusé le {date} la demande de changement pour le produit {product}.", $values + ['product' => encode($eSubscriptionRequest['product']['name'])]),
				SubscriptionRequest::STOP => s("{producer} a refusé le {date} la demande d'arrêt de cette souscription.", $values)
			};

			if($eSubscriptionRequest['refusedReason'] !== NULL) {
				$h .= '<div class="mt-1">';
					$h .= '<div class="util-annotation">'.s("Le mot de {value}", $producer).'</div>';
					$h .= \util\TextUi::multiline($eSubscriptionRequest['refusedReason']);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'annulation que le producteur a refusée, en tête de la fiche du bureau, qui l'a demandée en
	 * retirant l'adhérent (`SubscriptionRequestLib::getRefusedCancelBySubscription()`), sur la forme du
	 * refus que le producteur relit (`getRefusedProducer()`) : la date, jusqu'à quand la souscription
	 * continue, puis le mot du producteur. Le refus clôt la demande : un constat, sans geste (décision du
	 * 04/12, refus-sans-suite). Une résiliation reste dans la roue de la fiche.
	 */
	protected function getRefusedCollective(Subscription $eSubscription, SubscriptionRequest $eSubscriptionRequest): string {

		if($eSubscriptionRequest->empty()) {
			return '';
		}

		$producer = encode($eSubscription['contract']['producer']['producer']['name']);

		$values = [
			'producer' => $producer,
			'date' => \util\DateUi::numeric($eSubscriptionRequest['answeredAt'], \util\DateUi::DATE)
		];

		$h = '<div class="util-block-info mb-2">';

			$h .= s("{producer} a refusé le {date} l'annulation que vous demandiez pour cette souscription.", $values).' ';
			$h .= self::getRefusedCancelContinues($eSubscriptionRequest);

			if($eSubscriptionRequest['refusedReason'] !== NULL) {
				$h .= '<div class="mt-1">';
					$h .= '<div class="util-annotation">'.s("Le mot de {value}", $producer).'</div>';
					$h .= \util\TextUi::multiline($eSubscriptionRequest['refusedReason']);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/** Ce que la souscription devient après le refus d'une annulation, la même phrase des deux côtés. */
	protected static function getRefusedCancelContinues(SubscriptionRequest $eSubscriptionRequest): string {

		return $eSubscriptionRequest['eDistributionFirst']->empty()
			? s("Elle reste signée.")
			: s("Elle reste signée et livrée jusqu'au {value}.", \util\DateUi::numeric($eSubscriptionRequest['eDistributionLast']['shopDate']['deliveryDate'], \util\DateUi::DATE));

	}

	/**
	 * Le refus que le producteur a opposé à l'annulation du bureau, relu sur sa fiche, sur la forme du
	 * refus que l'adhérent lit (`getRefusedMember()`) : la date, ce que la souscription devient, puis
	 * le mot écrit en refusant. Aucun geste : le refus clôt la demande.
	 */
	public function getRefusedProducer(SubscriptionRequest $eSubscriptionRequest): string {

		if($eSubscriptionRequest->empty()) {
			return '';
		}

		$values = [
			'date' => \util\DateUi::numeric($eSubscriptionRequest['answeredAt'], \util\DateUi::DATE)
		];

		$h = '<div class="util-block-info mb-2">';

			$h .= s("Vous avez refusé le {date} l'annulation que le bureau de l'AMAP demandait pour cette souscription.", $values).' ';
			$h .= self::getRefusedCancelContinues($eSubscriptionRequest);

			if($eSubscriptionRequest['refusedReason'] !== NULL) {
				$h .= '<div class="mt-1">';
					$h .= '<div class="util-annotation">'.s("Votre mot").'</div>';
					$h .= \util\TextUi::multiline($eSubscriptionRequest['refusedReason']);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La date dite est celle d'où partirait la nouvelle formule si le producteur acceptait aujourd'hui,
	 * et non celle du jour de la demande : une demande qui attend encore quand la vente de sa date naît
	 * glisse à la suivante (arbitrage du 11/10, H3), et l'accord la reprend telle
	 * (`SubscriptionRequestLib::accept()`). Plus aucune date ouverte, c'est celle de la demande.
	 *
	 * L'annulation dit la date qu'elle a posée : le bureau l'a demandée en retirant l'adhérent de
	 * l'AMAP, et l'adhérent la lit sans pouvoir la retirer (`SubscriptionRequest::acceptWithdraw()`).
	 *
	 * L'arrêt dit la date que son accord appliquerait, jamais une autre : celle que l'adhérent a
	 * choisie, ou la première encore ouverte après elle quand la sienne ne l'est plus
	 * (`SubscriptionRequestLib::getDistributionFrom()`). Plus aucune après elle, il n'attend plus et ne
	 * se lit pas ici (`getStopIdle()`).
	 *
	 * La distribution d'où la demande partirait est celle que la préparation de la fiche a posée sur
	 * elle (`eDistributionFirst`, `SubscriptionRequestLib::prepareChange()`).
	 */
	protected function getWaiting(SubscriptionRequest $eSubscriptionRequest): string {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];

		$eDistribution = match($eSubscriptionRequest['type']) {
			SubscriptionRequest::CHANGE => $eDistributionFirst->empty() ? $eSubscriptionRequest['distribution'] : $eDistributionFirst,
			SubscriptionRequest::CANCEL => $eSubscriptionRequest['distribution'],
			SubscriptionRequest::STOP => $eDistributionFirst
		};

		$values = [
			'date' => self::getDistributionDate($eDistribution),
			'producer' => encode($eSubscription['contract']['producer']['producer']['name'])
		];

		$withdraw = $eSubscriptionRequest->assertWithdraw();

		$h = '<div class="util-block-info mb-2">';

			$h .= match($eSubscriptionRequest['type']) {
				SubscriptionRequest::CANCEL => s("{producer} n'a pas encore répondu à la demande d'annulation de cette souscription à partir du {date}.", $values),
				SubscriptionRequest::STOP => s("{producer} n'a pas encore répondu à la demande d'arrêt de cette souscription à partir du {date}.", $values),
				SubscriptionRequest::CHANGE => $withdraw
					? s("Votre demande de changement pour le produit {product}, à partir du {date}, attend la réponse de {producer}.", $values + ['product' => encode($eSubscriptionRequest['product']['name'])])
					: s("La demande de changement pour le produit {product}, à partir du {date}, attend la réponse de {producer}.", $values + ['product' => encode($eSubscriptionRequest['product']['name'])])
			};

			if($withdraw) {
				$h .= self::getWithdraw($eSubscriptionRequest);
			}

		$h .= '</div>';

		return $h;

	}

	/** Le retrait de sa demande par le titulaire, sous la phrase qui la dit. */
	protected static function getWithdraw(SubscriptionRequest $eSubscriptionRequest): string {

		$confirm = match($eSubscriptionRequest['type']) {
			SubscriptionRequest::CHANGE => s("Retirer votre demande de changement de produit ?"),
			SubscriptionRequest::STOP => s("Retirer votre demande d'arrêt ?")
		};

		$h = '<div class="mt-1">';
			$h .= '<a data-ajax="/amap/subscriptionRequest:doWithdraw" post-id="'.$eSubscriptionRequest['id'].'" class="btn btn-outline-primary btn-sm" data-confirm="'.$confirm.'">'.s("Retirer ma demande").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'arrêt sans effet, faute de panier à retirer (`SubscriptionRequest::acceptWait()`), sur la
	 * fiche que le producteur et le bureau ouvrent : la date que l'adhérent a choisie et le terme que
	 * la souscription garde. Aucun geste, il n'y a ni accord ni refus à donner.
	 *
	 * Aucune des deux fiches ne dit la demande finie : elle reste posée, et le bureau qui rétablit la
	 * date la rend au producteur (arbitrage du 14/10).
	 */
	public static function getStopIdle(SubscriptionRequest $eSubscriptionRequest): string {

		return '<div class="util-block-info mb-2">'.s("L'arrêt demandé à partir du {date} ne déduit aujourd'hui aucune livraison. Cette demande n'attend aucune réponse et la souscription reste signée jusqu'à son terme, le {end}.", self::getStopIdleValues($eSubscriptionRequest)).'</div>';

	}

	/**
	 * Le même arrêt sur la fiche de l'adhérent, que le titulaire retire comme une demande qui attend
	 * (`SubscriptionRequest::assertWithdraw()`).
	 */
	protected function getStopIdleMember(SubscriptionRequest $eSubscriptionRequest): string {

		$h = '<div class="util-block-info mb-2">';

			$h .= s("L'arrêt demandé à partir du {date} ne déduit aujourd'hui aucune distribution. Votre souscription reste signée jusqu'à son terme, le {end}.", self::getStopIdleValues($eSubscriptionRequest));

			if($eSubscriptionRequest->assertWithdraw()) {
				$h .= self::getWithdraw($eSubscriptionRequest);
			}

		$h .= '</div>';

		return $h;

	}

	protected static function getStopIdleValues(SubscriptionRequest $eSubscriptionRequest): array {

		return [
			'date' => self::getDistributionDate($eSubscriptionRequest['distribution']),
			'end' => self::getDate($eSubscriptionRequest['subscription']['endAt'])
		];

	}

	/**
	 * Le producteur a accepté : la nouvelle souscription attend la signature de l'adhérent, et
	 * l'ancienne court jusque-là (arbitrage du 11/10, H3). La carte dit ce que la signature
	 * fera au jour où elle se lit (`SubscriptionRequestLib::prepareSignature()`) : la date d'où part la
	 * nouvelle formule et sa saison (planche glacon-9, thème 9). Le titulaire
	 * y trouve la porte du panneau de signature, le second adhérent la lit sans elle.
	 *
	 * Plus de date ouverte, une formule retirée ou trop peu de places pour elle (`placesFull`), la carte
	 * le dit à la place des chiffres, et la porte disparaît avec la signature du brouillon (`signable`,
	 * `Subscription::assertSign()`, `Subscription::acceptSignPlaces()`).
	 */
	public function getAccepted(SubscriptionRequest $eSubscriptionRequest): string {

		$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];
		$change = $eSubscriptionRequest['change'];

		$values = [
			'producer' => encode($eSubscriptionRequest['subscription']['contract']['producer']['producer']['name']),
			'product' => encode($eSubscriptionRequest['product']['name'])
		];

		if($eDistributionFirst->empty()) {
			$text = s("La dernière distribution de votre souscription est passée, le nouveau produit ne peut plus commencer.");
		} else if($change === []) {
			$text = s("Le contrat ne propose plus ce produit, vous ne pouvez plus le signer.");
		} else if($eSubscriptionRequest['placesFull']) {
			$text = s("Le contrat n'a plus assez de places pour ce produit, vous ne pouvez pas le signer.");
		} else {
			$text = s("À partir du {date}, {amount} pour le contrat", ['date' => self::getDistributionDate($eDistributionFirst), 'amount' => \util\TextUi::money($change['amountSeason'])]);
		}

		$h = '<div class="util-deck util-deck-open util-deck-accent-todo mb-2">';

			$h .= \main\DesignUi::getDeckHead('arrow-left-right', 'commercialisation', s("{producer} accepte le produit {product}", $values), $text);

			if($eSubscriptionRequest['signable']) {
				$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-1">';
					$h .= '<a href="'.SubscriptionUi::urlSign($eSubscriptionRequest['subscriptionNew']).'" class="btn btn-sm btn-commercialisation-light">'.\Asset::icon('pen').' '.s("Je m'engage").'</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que l'annulation demandée au retrait de l'adhérent ferait, ou ce qui la retient quand la porte
	 * la refuse (`SubscriptionRequest::acceptCancel()`).
	 */
	public static function getCancelOutcome(SubscriptionRequest $eSubscriptionRequest): string {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$producer = encode($eSubscription['contract']['producer']['producer']['name']);

		if($eSubscriptionRequest->acceptCancel() === FALSE) {

			if($eSubscriptionRequest['eSubscriptionRequestWaiting']->notEmpty()) {
				return s("Une demande attend déjà la réponse de {value}.", $producer);
			}

			if($eSubscriptionRequest['eSubscriptionRequestAccepted']->notEmpty()) {
				return s("Un changement de produit accepté attend la signature de l'adhérent.");
			}

			return s("Il ne reste aucune distribution de cette souscription à annuler.");

		}

		$values = [
			'producer' => $producer,
			'date' => self::getDistributionDate($eSubscriptionRequest['eDistributionFirst'])
		];

		return s("Une demande à {producer}, à partir du {date}.", $values);

	}

	/**
	 * La nouvelle souscription est signée : celle-ci s'est arrêtée la veille de la nouvelle formule, et
	 * la fiche mène à celle qui la remplace, que chaque côté adresse à sa façon.
	 */
	public function getReplaced(SubscriptionRequest $eSubscriptionRequest, string $urlNew): string {

		$values = [
			'product' => encode($eSubscriptionRequest['product']['name']),
			'date' => self::getDistributionDate($eSubscriptionRequest['distribution'])
		];

		$h = '<div class="util-block-info mb-2">';
			$h .= s("Le produit {product} remplace cette souscription à partir du {date}.", $values);
			$h .= '<div class="mt-1">';
				$h .= '<a href="'.$urlNew.'" class="btn btn-outline-primary btn-sm">'.s("Voir la nouvelle souscription").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau de la demande. Chaque produit proposé dit ce qu'il coûterait sur le contrat, pour que
	 * l'adhérent compare les produits sans en cocher un à un (`getProductChoices()`).
	 */
	public function create(SubscriptionRequest $eSubscriptionRequest): \Panel {

		$eSubscription = $eSubscriptionRequest['subscription'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscriptionRequest:doCreate');

			$h .= $form->hidden('subscription', $eSubscription);

			$h .= '<p>'.self::getProductFrom($eSubscriptionRequest).'</p>';

			// Sans libellé ni colonne vide à sa place : la phrase au-dessus et le titre du panneau
			// nomment le choix, et les cartes prennent la largeur du panneau (planche 15, cadre 2).
			$h .= '<div class="mb-1" data-wrapper="product">'.self::getProductChoices($form, $eSubscriptionRequest).'</div>';

			$h .= '<p class="util-helper">'.s("Si {producer} accepte, vous signez une nouvelle souscription avec ce produit. S'il refuse, rien ne change.", ['producer' => encode($eSubscription['contract']['producer']['producer']['name'])]).'</p>';

			$h .= $form->submit(s("Envoyer la demande"));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-request',
			title: s("Demander à changer de produit"),
			subTitle: s("Possible jusqu'au {value}", self::getDate($eSubscriptionRequest['changeDeadline'])),
			body: $h
		);

	}

	/**
	 * Le panneau de l'arrêt, qui est sa confirmation : la date d'où il part, choisie parmi les
	 * distributions qui peuvent encore sortir, la première proposée (arbitrage sur G10-11),
	 * puis ce que cette date retire à la saison. Le serveur redit les chiffres à chaque date choisie
	 * (`AmapSubscription.refreshStop()`).
	 *
	 * La cagnotte ne se dit que pour qui en a une : son solde reste chez le producteur après la
	 * saison (décision cagnotte, `beyondSeason`).
	 */
	public function stop(SubscriptionRequest $eSubscriptionRequest): \Panel {

		$eSubscription = $eSubscriptionRequest['subscription'];
		$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];
		$producer = encode($eSubscription['contract']['producer']['producer']['name']);

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscriptionRequest:doCreate');

			$h .= $form->hidden('subscription', $eSubscription);
			$h .= $form->hidden('type', SubscriptionRequest::STOP);

			$h .= $form->dynamicGroup($eSubscriptionRequest, 'distribution');

			$h .= '<dl class="util-presentation util-presentation-1 mb-2">';
				$h .= '<dt>'.s("Distributions déduites").'</dt>';
				$h .= '<dd>'.self::getStopBaskets($eSubscriptionRequest).'</dd>';
				$h .= '<dt>'.s("Montant du contrat").'</dt>';
				$h .= '<dd><span class="util-strikethrough">'.\util\TextUi::money($eSubscriptionRequest['amountSeasonCurrent']).'</span> '.\util\TextUi::money($eSubscriptionRequest['amountSeasonCanceled']).'</dd>';
				if($eSubscriptionRequest['wallet']) {
					$h .= '<dt>'.s("Votre cagnotte").'</dt>';
					$h .= '<dd>'.s("garde son solde chez {value}", $producer).'</dd>';
				}
			$h .= '</dl>';

			$h .= '<p class="util-helper">'.s("Votre souscription s'arrête à cette date si {producer} accepte. Sans son accord, rien ne change.", ['producer' => $producer]).'</p>';

			$h .= $form->submit(s("Envoyer la demande"));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-request',
			title: s("Arrêter ma souscription"),
			body: $h
		);

	}

	/**
	 * Le choix du nouveau produit, en cartes (`util-choices-cards`) : le produit actuel en tête, en
	 * carte repère sans case, puis chaque produit proposé avec son prix par distribution, le montant
	 * du contrat qu'il donnerait et son écart au montant actuel, pour que l'adhérent compare les
	 * produits sans en cocher un à un. Les chiffres viennent du Lib
	 * (`SubscriptionRequestLib::prepareChanges()`).
	 */
	public static function getProductChoices(\util\FormUi $form, SubscriptionRequest $eSubscriptionRequest): string {

		$eContractProductCurrent = $eSubscriptionRequest['eContractProductCurrent'];

		$h = '<div class="util-choices util-choices-cards" data-field="product">';

			if($eContractProductCurrent->notEmpty()) {

				$h .= '<div class="util-choice">';
					$h .= '<b>'.ContractProductUi::getName($eContractProductCurrent).'</b>';
					$h .= '<span>'.s("{value} par distribution", '<span class="util-unit">'.\util\TextUi::money($eSubscriptionRequest['amountDistributionCurrent']).'</span>').'</span>';
					$h .= '<span>'.s("{value} sur le contrat", '<span class="util-unit">'.\util\TextUi::money($eSubscriptionRequest['amountSeasonCurrent']).'</span>').'</span>';
					$h .= '<span class="badge badge-success">'.s("Actuel").'</span>';
				$h .= '</div>';

			}

			foreach($eSubscriptionRequest['cContractProductOffered'] as $eContractProduct) {

				$change = $eSubscriptionRequest['changes'][$eContractProduct['product']['id']];

				$h .= '<label class="util-choice">';
					$h .= $form->inputRadio('product', $eContractProduct['product']['id'], NULL, NULL, ['required' => TRUE]);
					$h .= '<b>'.ContractProductUi::getName($eContractProduct).'</b>';
					$h .= '<span>'.s("{value} par distribution", '<span class="util-unit">'.\util\TextUi::money($change['amountDistribution']).'</span>').'</span>';
					$h .= '<span>'.s("{value} sur le contrat", '<span class="util-unit">'.\util\TextUi::money($change['amountSeason']).'</span>').'</span>';
					if($change['amountGap'] !== 0.0) {
						$h .= '<span class="badge badge-outline badge-info"><span class="util-unit">'.(($change['amountGap'] > 0) ? '+&nbsp;' : '').\util\TextUi::money($change['amountGap']).'</span></span>';
					}
				$h .= '</label>';

			}

		$h .= '</div>';

		return $h;

	}

	/** « Le nouveau prix vaut à partir du jeudi 03/12/2026, pour 46 distributions. », au-dessus des cartes du choix. */
	public static function getProductFrom(SubscriptionRequest $eSubscriptionRequest): string {

		return p("Le nouveau prix vaut à partir du {date}, pour une distribution.", "Le nouveau prix vaut à partir du {date}, pour {value} distributions.", $eSubscriptionRequest['basketsAfter'], [
			'date' => self::getDistributionDate($eSubscriptionRequest['eDistributionFirst'])
		]);

	}

	/** « 1 distribution, le 26/08/2027 », « 3 distributions, du 12/08/2027 au 26/08/2027 » */
	protected static function getStopBaskets(SubscriptionRequest $eSubscriptionRequest): string {

		$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];
		$eDistributionLast = $eSubscriptionRequest['eDistributionLast'];

		$first = \util\DateUi::numeric($eDistributionFirst['shopDate']['deliveryDate'], \util\DateUi::DATE);

		if($eDistributionFirst->is($eDistributionLast)) {
			return p("{value} distribution, le {date}", "{value} distributions, le {date}", $eSubscriptionRequest['basketsAfter'], ['date' => $first]);
		}

		$last = \util\DateUi::numeric($eDistributionLast['shopDate']['deliveryDate'], \util\DateUi::DATE);

		return p("{value} distribution, du {first} au {last}", "{value} distributions, du {first} au {last}", $eSubscriptionRequest['basketsAfter'], ['first' => $first, 'last' => $last]);

	}

	public static function getDistributionDate(Distribution $eDistribution): string {
		return self::getDate($eDistribution['shopDate']['deliveryDate']);
	}

	/** « jeudi 29/10/2026 » */
	protected static function getDate(string $date): string {
		return lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($date)))).' '.\util\DateUi::numeric($date, \util\DateUi::DATE);
	}

	public static function p(string $property): \PropertyDescriber {

		$d = SubscriptionRequest::model()->describer($property, [
			'product' => s("Nouveau produit"),
			'distribution' => s("À partir du"),
			'refusedReason' => s("Votre mot à l'adhérent")
		]);

		switch($property) {

			case 'product' :
				$d->field = fn(\util\FormUi $form, SubscriptionRequest $e) => SubscriptionRequestUi::getProductChoices($form, $e);
				break;

			case 'distribution' :
				$d->field = function(\util\FormUi $form, SubscriptionRequest $e) {

					$values = [];

					foreach($e['cDistributionOpen'] as $distributionId => $eDistribution) {
						$values[$distributionId] = SubscriptionRequestUi::getDistributionDate($eDistribution);
					}

					return $form->select('distribution', $values, $e['eDistributionFirst'], [
						'required' => TRUE,
						'onchange' => 'AmapSubscription.refreshStop(this)',
						'data-url' => SubscriptionRequestUi::urlStop($e['subscription'])
					]);

				};
				break;

		}

		return $d;

	}

}
?>
