<?php
namespace amap;

/**
 * Les distributions du collectif : une date du calendrier de l'AMAP, adossée à une `shop\Date`.
 *
 * L'écran de la saison empile ses distributions comme une boutique empile ses livraisons
 * (`shop\DateUi::getDecks()`). `util-dates` / `util-date` reste le calendrier où des dates se
 * cochent : la saison à poser, et les dates qu'un producteur tient (`getHolderCalendar()`).
 *
 * Le panneau d'une distribution, lui, a été tranché par le chef de projet le 2026-09-20 : la structure
 * du panneau de la planche, **plus** le groupe « Commandes » de la démonstration de Q2, et
 * l'information qui pendait sous le champ Jour est retirée. Le même fait écrit en phrase sous le Jour
 * et en valeur dans son groupe se contredirait au premier décalage.
 */
class DistributionUi {

	/**
	 * La feuille et le script se posent ici, et non dans la méthode d'écran : un panneau du lot s'ouvre
	 * aussi par son adresse directe, sans que l'écran ait été rendu, et le script n'y serait pas.
	 */
	public function __construct() {

		\Asset::css('amap', 'distribution.css');
		\Asset::js('amap', 'distribution.js');

	}

	/**
	 * Le panneau d'une distribution : Point de retrait, Créneau, Jour, Commandes.
	 *
	 * Le point se choisit parmi les points actifs de l'AMAP (`cPointSeason`) sur une date qui se déplace,
	 * un seul par date (décidé le 2026-11-20) ; il se lit seulement quand l'AMAP n'en a qu'un, ou sur une
	 * date annulée, dont le panneau ne change que le créneau.
	 *
	 * ⚠️ La fenêtre de commande est **du texte**, jamais un champ verrouillé : elle ne se saisit pas,
	 * elle se recalcule depuis le calendrier de l'AMAP quand le jour change (Q2, tranchée
	 * le 2026-09-20). Un `input` désactivé dirait qu'elle est saisissable ailleurs.
	 *
	 * `deliveryDate` n'est pas une propriété de la distribution mais de sa date de boutique : le champ
	 * est donc posé à la main dans son groupe, et c'est le Lib qui le porte jusqu'à `shop\DateLib`.
	 */
	public function update(Distribution $eDistribution): \Panel {

		$eDistribution->expects([
			'cPoint',
			'withYear',
			'shopDate' => ['deliveryDate', 'orderStartAt', 'orderEndAt']
		]);

		// Une date annulée ne se déplace pas (`Distribution::acceptUpdateDay()`) : son panneau n'a ni
		// le jour, que son titre porte, ni personne à prévenir.
		$moves = $eDistribution->acceptUpdateDay();

		if($moves) {
			$eDistribution->expects(['cCustomerNotified', 'cCustomerUnreachable', 'cProducerNotified', 'cPointSeason']);
		}

		$eShopDate = $eDistribution['shopDate'];

		$form = new \util\FormUi();

		// Sans `acceptContractsOpen()`, comme le pied du panneau : le rétablissement le rejoue avant
		// d'écrire (`BalanceLib::checkOpenByDistributions()`).
		$h = ($eDistribution['status'] === Distribution::CANCELED) ? self::getCanceledBlock($eDistribution, $eDistribution->assertRestore()) : '';

		$h .= $form->openAjax('/amap/distribution:doUpdate');

			$h .= $form->hidden('id', $eDistribution);

			if($moves and $eDistribution['cPointSeason']->count() > 1) {

				// Une date posée avant le point par défaut peut en porter plusieurs : aucun n'est alors
				// coché, et rien ne change tant que le bureau n'en choisit pas un.
				$h .= $form->group(
					s("Point de retrait"),
					$form->radios(
						'point',
						self::getPointValues($eDistribution['cPointSeason']),
						($eDistribution['cPoint']->count() === 1) ? $eDistribution['cPoint']->first()['id'] : NULL,
						['required' => TRUE]
					),
					['data-wrapper' => 'point']
				);

			} else {
				$h .= $form->group(
					p("Point de retrait", "Points de retrait", $eDistribution['cPoint']->count()),
					self::getPointsWithOwnSlot($eDistribution['cPoint'])
				);
			}

			$h .= $form->dynamicGroup($eDistribution, 'slotStart', function(\PropertyDescriber $d) use($eDistribution) {

				if($eDistribution['cPoint']->count() > 1) {
					$d->labelAfter = \util\FormUi::info(s("Il remplace celui de chacun des points de retrait de la date."));
				}

			});

			// Sans adhérent servi, déplacer n'a personne à prévenir, et le jour n'a pas de bascule à porter.
			$notify = ($moves and $eDistribution['cProducerNotified']->notEmpty());

			if($moves) {
				$h .= $form->group(
					s("Jour"),
					$form->date('deliveryDate', $eShopDate['deliveryDate'], $notify ? ['data-day' => $eShopDate['deliveryDate'], 'oninput' => 'AmapDistribution.changeDay(this)'] : []),
					['data-wrapper' => 'deliveryDate']
				);
			}

			if($eDistribution['hasShop'] or $eDistribution['cContractOrder']->notEmpty()) {
				$h .= $form->group(
					s("Commandes"),
					self::getOrderWindow($eDistribution),
					['data-wrapper' => 'orderStartAt orderEndAt']
				);
			}

			// Le même groupe que le panneau qui annule, oui par défaut, tant que le jour saisi n'est
			// pas celui de la date : enregistrer le seul créneau ne prévient personne.
			if($notify) {
				$h .= $form->group(
					self::getNotifyLabel($eDistribution['cCustomerNotified']->count(), $eDistribution['cProducerNotified']->count()),
					$form->yesNo('notify', TRUE).self::getUnreachableInfo($eDistribution['cCustomerUnreachable']),
					['class' => 'hide', 'data-moved' => '']
				);
			}

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		// Le geste qui détruit va au pied du panneau, loin d'« Enregistrer ». Sans `acceptContractsOpen()` :
		// ce panneau ne s'ouvre que sur une date à venir (`acceptWrite()`), que le verrou d'un contrat
		// archivé ne prend jamais, et la page de l'annulation le rejoue de toute façon
		// (`BalanceLib::checkOpenByDistributions()`).
		$footer = $eDistribution->assertCancel()
			? self::getCancelLink($eDistribution, s("Annuler la distribution"), 'btn btn-outline-primary')
			: NULL;

		return new \Panel(
			id: 'panel-distribution-update',
			title: s("Modifier la distribution du {value}", lcfirst(self::getDistributionTitle($eDistribution))),
			body: $h,
			footer: $footer
		);

	}

	/**
	 * Qui a retiré une date du contrat, pour le badge de sa ligne : chez l'adhérent sur sa fiche, chez
	 * le producteur dans son onglet Distributions.
	 *
	 * Une seule règle de préséance, ici, quand le producteur a annulé sa livraison et le collectif la
	 * distribution : l'annulation du collectif l'emporte, elle vaut pour tous les producteurs de la
	 * date et rien n'y sera servi, quoi que le producteur ait décidé avant.
	 *
	 * Ne se demande que d'une date perdue (`SubscriptionDistribution::isWithdrawn()`,
	 * `SubscriptionDistributionLib::fillPeriodWithdrawn()`) : sur une distribution active, c'est
	 * donc la livraison qui est annulée.
	 */
	public static function getWithdrawnBy(Distribution $eDistribution, bool $forProducer): string {

		return match($eDistribution['status']) {
			Distribution::CANCELED => s("Annulée par l'AMAP"),
			Distribution::ACTIVE => $forProducer ? s("Livraison annulée") : s("Non livrée par le producteur")
		};

	}

	/**
	 * En tête du panneau d'une date annulée, qui garde son créneau et ses lieux pour le jour où on la
	 * rétablit, et de sa feuille : l'état d'abord, et le geste qui la rétablit quand l'appelant le
	 * permet, par les gardes des disques de la date (`getRecordDiscs()`). Le geste recharge l'écran qui le
	 * porte.
	 */
	public static function getCanceledBlock(Distribution $eDistribution, bool $restore): string {

		$h = '<div class="util-block-info mb-2">';
			$h .= \Asset::icon('x-circle', ['class' => 'util-block-icon']);
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("Cette distribution est annulée.").'</div>';
			$h .= '</div>';
			if($restore) {
				$h .= '<div class="util-block-info-actions">';
					$h .= '<a data-ajax="/amap/distribution:doRestoreCollection" post-ids="'.$eDistribution['id'].'" class="btn btn-outline-primary">'.s("Rétablir").'</a>';
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau d'« Annuler » pour une distribution : le corps commun de l'annulation
	 * (`getCancelForm()`), avec les permanences retirées et le choix de prévenir. Son sous-titre et ses
	 * rangs ont la forme de ceux du producteur (`DistributionHolderUi::cancel()`). Une date sans aucun
	 * rang n'a pas de sous-titre, et le corps le dit dans la phrase du producteur.
	 */
	public function cancel(Distribution $eDistribution, \Collection $cSubscriptionDistributionDeducted, float $amountDeducted, \Collection $cSubscriptionDistributionFollowing, bool $help = FALSE): \Panel {

		$eDistribution->expects(['withYear', 'shopDate' => ['deliveryDate'], 'contracts', 'customers', 'withContract', 'dutiesWithdrawn', 'cCustomerNotified', 'cCustomerUnreachable', 'cProducerNotified']);

		$day = lcfirst(self::getDistributionTitle($eDistribution));

		$form = self::getCancelFormUi($eDistribution['cProducerNotified']);

		$head = $form->hidden('ids[]', $eDistribution);

		if($eDistribution['origin'] !== NULL) {
			$head .= $form->hidden('origin', $eDistribution['origin']);
		}

		if($eDistribution['contracts'] === []) {
			$head .= '<p>'.s("Aucun adhérent n'est engagé sur cette date.").'</p>';
		}

		$notify = '';

		if($eDistribution['dutiesWithdrawn']['duties'] > 0) {
			$notify .= self::getDutiesWithdrawnPresentation(self::getDutiesWithdrawn($eDistribution['dutiesWithdrawn']));
		}

		$notify .= self::getCancelNotify($form, $eDistribution['cCustomerNotified'], $eDistribution['cProducerNotified'], $eDistribution['cCustomerUnreachable']);

		$h = $this->getCancelForm($form, '/amap/distribution:doCancelCollection', $head, $cSubscriptionDistributionDeducted, $amountDeducted, $cSubscriptionDistributionFollowing, new \Collection(), $notify, s("Annuler la distribution"), withContract: $eDistribution['withContract']);

		return new \Panel(
			id: 'panel-distribution-cancel',
			title: HelpUi::getTitle(s("Annuler la distribution du {value}", $day), 'distribution-cancel', $help),
			subTitle: self::getCancelSubtitle($eDistribution['contracts'], $eDistribution['customers']),
			body: $h
		);

	}

	/**
	 * Le bureau reporte la livraison d'un producteur (planche « Reporter une livraison », cadre 3) : le
	 * corps du report du producteur (`DistributionHolderUi::getPostponeForm()`), précédé du choix du
	 * producteur quand plusieurs livrent ce jour-là, qui rouvre le panneau sur ses dates. Le report
	 * prévient toujours, les adhérents et le producteur (décidé le 25/11).
	 */
	public function postpone(Distribution $eDistribution, \Collection $cProducer, DistributionHolder $eDistributionHolder, bool $help = FALSE): \Panel {

		$eProducer = $eDistributionHolder['producer'];
		$url = '/amap/distribution:postpone?id='.$eDistribution['id'];

		$form = new \util\FormUi();

		$head = $form->hidden('id', $eDistribution);

		if($cProducer->count() > 1) {

			$values = [];

			foreach($cProducer as $eProducerPostponable) {
				$values[$eProducerPostponable['id']] = encode($eProducerPostponable['producer']['name']);
			}

			$head .= $form->group(
				s("Producteur"),
				$form->radios('producer', $values, $eProducer['id'], [
					'required' => TRUE,
					'columns' => 2,
					'callbackRadioAttributes' => fn() => [
						'onchange' => 'AmapDistribution.refreshPostpone(this)',
						'data-url' => $url
					]
				])
			);

		} else {
			$head .= $form->hidden('producer', $eProducer);
		}

		return new \Panel(
			id: 'panel-distribution-postpone',
			title: HelpUi::getTitle(s("Reporter une livraison du {value}", lcfirst(self::getDistributionTitle($eDistribution))), 'distribution-postpone', $help),
			subTitle: self::getCancelSubtitle($eDistributionHolder['contracts'], $eDistributionHolder['customers']),
			body: DistributionHolderUi::getPostponeForm($form, '/amap/distribution:doPostpone', $head, $eDistributionHolder, s("Distributions de {value}", encode($eProducer['producer']['name'])), $url.'&producer='.$eProducer['id'], self::getPostponeNotified($eDistributionHolder), s("Reporter la livraison"))
		);

	}

	/**
	 * Qui reçoit l'e-mail du report du bureau : les adhérents prévenus et le producteur, puis ceux
	 * qu'il n'atteint pas faute d'adresse, nommés pour que le bureau les prévienne autrement.
	 */
	protected static function getPostponeNotified(DistributionHolder $eDistributionHolder): string {

		$producer = encode($eDistributionHolder['producer']['producer']['name']);
		$unreachable = self::getUnreachable($eDistributionHolder['cCustomerUnreachable']);
		$notified = $eDistributionHolder['cCustomerNotified']->count();

		$h = match($notified) {
			0 => s("{producer} reçoit un e-mail.", ['producer' => $producer]),
			1 => s("{name} et {producer} reçoivent un e-mail.", ['name' => encode($eDistributionHolder['cCustomerNotified']->first()->getName()), 'producer' => $producer]),
			default => p("{value} adhérent et {producer} reçoivent un e-mail.", "{value} adhérents et {producer} reçoivent un e-mail.", $notified, ['value' => \util\TextUi::number($notified, NULL), 'producer' => $producer])
		};

		return $h.(($unreachable === '') ? '' : ' '.$unreachable);

	}

	/**
	 * Le sous-titre du panneau qui annule une date, au bureau comme chez le producteur : les contrats
	 * des rangs du panneau, puis les adhérents des rangs du tableau des déductions. Il ne dit jamais
	 * zéro (décidé le 2026-11-24) : un adhérent dont le seul panier suit à une autre date est nommé par
	 * le tableau « Passe au », pas compté ici. Rien quand le panneau n'a aucun rang.
	 */
	public static function getCancelSubtitle(array $contracts, int $customers): ?string {

		$parts = array_map(fn(string $contract) => encode($contract), $contracts);

		if($customers > 0) {
			$parts[] = p("{value} adhérent", "{value} adhérents", $customers, ['value' => \util\TextUi::number($customers, NULL)]);
		}

		return ($parts === []) ? NULL : implode(' · ', $parts);

	}

	/**
	 * Le corps du panneau qui annule, le même pour le bureau qui annule une distribution (`cancel()`)
	 * ou une sélection (`cancelCollection()`) et pour le producteur qui annule sa livraison
	 * (`DistributionHolderUi::cancel()`) : ce que chaque souscription perd (`getCancelDeducted()`), les
	 * paniers reportés sur la date qui passent à une autre (`getCancelFollowing()`), puis ce qui est
	 * propre à celui qui annule, et le bouton. `$head` porte les champs cachés de la route et ce qui
	 * précède les tableaux, `$notify` qui est prévenu et comment. Le panneau est la seule
	 * confirmation : son bouton envoie sans en redemander (décidé le 2026-11-21).
	 */
	public function getCancelForm(\util\FormUi $form, string $page, string $head, \Collection $cSubscriptionDistributionDeducted, float $amountDeducted, \Collection $cSubscriptionDistributionFollowing, \Collection $cDistribution, string $notify, string $submit, bool $withContract = TRUE): string {

		$h = $form->openAjax($page);

			$h .= $head;

			if($cSubscriptionDistributionDeducted->notEmpty()) {
				$h .= $this->getCancelDeducted($cSubscriptionDistributionDeducted, $amountDeducted, $cDistribution, $withContract);
			}

			$h .= $this->getCancelFollowing($cSubscriptionDistributionFollowing, $withContract);

			$h .= $notify;

			$h .= $form->group(content: $form->submit($submit));

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le formulaire du bureau qui annule. Son seul champ à libellé est le choix de prévenir
	 * (`getCancelNotify()`) : sans lui, sur deux colonnes, le bouton tomberait au tiers de la largeur,
	 * derrière une cellule de libellé vide.
	 */
	protected static function getCancelFormUi(\Collection $cProducerNotified): \util\FormUi {

		return new \util\FormUi(['columns' => $cProducerNotified->empty() ? 1 : 2]);

	}

	/**
	 * Le choix du bureau de prévenir adhérents et producteurs par e-mail, sous le corps de
	 * l'annulation, quand un producteur a un panier à livrer.
	 */
	protected static function getCancelNotify(\util\FormUi $form, \Collection $cCustomerNotified, \Collection $cProducerNotified, \Collection $cCustomerUnreachable): string {

		if($cProducerNotified->empty()) {
			return '';
		}

		return $form->group(
			self::getNotifyLabel($cCustomerNotified->count(), $cProducerNotified->count()),
			$form->yesNo('notify', TRUE).self::getUnreachableInfo($cCustomerUnreachable)
		);

	}

	/**
	 * Ce que chaque souscription perd, avant le geste qui annule : les chiffres de
	 * `SubscriptionDistributionLib::prepareDeductedByDistributions()`. Le panneau du bureau et celui
	 * du producteur passent par ce tableau, pour que deux écrans du même mécanisme ne disent pas deux
	 * choses différentes.
	 *
	 * Quand l'annulation porte sur plusieurs dates (`$cDistribution`), un adhérent y paraît une fois
	 * par date : chaque ligne dit alors celle qui la retire, sans quoi deux lignes au même nom se
	 * confondent. Un panier reporté sur la date dit aussi celle d'où il vient, pour la même raison :
	 * il se tient à côté du panier que la souscription y retire déjà.
	 *
	 * Le contrat de chaque ligne se tait (`$withContract`) quand le sous-titre du panneau nomme déjà
	 * le seul.
	 *
	 * La ligne « Total » ferme le tableau sur `$amountDeducted`
	 * (`SubscriptionDistributionLib::getAmountDeductedByCollection()`), la somme au centime des lignes.
	 */
	public function getCancelDeducted(\Collection $cSubscriptionDistribution, float $amountDeducted, \Collection $cDistribution = new \Collection(), bool $withContract = TRUE): string {

		$h = '<div class="util-table util-table-even amap-cancel-subscriptions mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div class="text-end">'.s("Déduit").'</div>';
			$h .= '</div>';

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eSubscription = $eSubscriptionDistribution['subscription'];

				$h .= '<div class="util-table-row">';
					$h .= '<div>';
						$h .= encode($eSubscription['customer']->getName());

						$annotations = [];

						if($cDistribution->count() > 1) {
							$annotations[] = self::getDistributionTitle($eSubscriptionDistribution['eDistributionCanceled']);
						}
						if($eSubscriptionDistribution['hosted']) {
							$annotations[] = self::getHostedOrigin($eSubscriptionDistribution);
						}
						if($withContract) {
							$annotations[] = encode($eSubscription['contract']['name']);
						}

						if($annotations) {
							$h .= '<div class="util-annotation">'.implode(' · ', $annotations).'</div>';
						}

					$h .= '</div>';
					$h .= '<div class="text-end">'.\util\TextUi::money($eSubscriptionDistribution['amountDeducted']).'</div>';
				$h .= '</div>';

			}

			$h .= '<div class="util-table-row">';
				$h .= '<div><b>'.s("Total").'</b></div>';
				$h .= '<div class="text-end"><b>'.\util\TextUi::money($amountDeducted).'</b></div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les paniers reportés sur la date que l'annulation fait suivre à la distribution suivante de leur
	 * contrat (G11-05), avec cette date : ils ne perdent rien, et le bureau lit d'où ils viennent et
	 * où ils vont. Le contrat se tait comme dans `getCancelDeducted()`.
	 */
	public function getCancelFollowing(\Collection $cSubscriptionDistribution, bool $withContract = TRUE): string {

		if($cSubscriptionDistribution->empty()) {
			return '';
		}

		$h = '<div class="util-table util-table-even amap-cancel-subscriptions mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div class="text-end">'.s("Passe au").'</div>';
			$h .= '</div>';

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eSubscription = $eSubscriptionDistribution['subscription'];

				$h .= '<div class="util-table-row">';
					$h .= '<div>';
						$h .= encode($eSubscription['customer']->getName());
						$h .= '<div class="util-annotation">'.self::getHostedOrigin($eSubscriptionDistribution).($withContract ? ' · '.encode($eSubscription['contract']['name']) : '').'</div>';
					$h .= '</div>';
					$h .= '<div class="text-end">'.lcfirst(self::getDistributionTitle($eSubscriptionDistribution['eDistributionNext'])).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/** La date d'où vient un panier reporté sur celle qu'on annule, et s'il y est avancé ou reporté. */
	protected static function getHostedOrigin(SubscriptionDistribution $eSubscriptionDistribution): string {

		$origin = lcfirst(self::getDistributionTitle($eSubscriptionDistribution['distribution']));

		return $eSubscriptionDistribution['advanced']
			? s("Avancé du {value}", $origin)
			: s("Reporté du {value}", $origin);

	}

	/**
	 * La ligne « Permanences retirées » des deux panneaux d'annulation du bureau, celui d'une date
	 * (`cancel()`) et celui d'une sélection (`cancelCollection()`), qui y met une ligne par date.
	 */
	protected static function getDutiesWithdrawnPresentation(string $value): string {

		$h = '<dl class="util-presentation util-presentation-1 util-presentation-max-content mb-2">';
			$h .= '<dt>'.s("Permanences retirées").'</dt>';
			$h .= '<dd>'.$value.'</dd>';
		$h .= '</dl>';

		return $h;

	}

	/** « 2 postes, 3 places dont 1 prise, avec un e-mail à la personne inscrite ». */
	protected static function getDutiesWithdrawn(array $withdrawn): string {

		$h = p("{value} poste", "{value} postes", $withdrawn['duties']).', ';

		$h .= p("{value} place", "{value} places", $withdrawn['places']);

		if($withdrawn['taken'] > 0) {
			$h .= ' '.p("dont {value} prise", "dont {value} prises", $withdrawn['taken']);
		}

		if($withdrawn['notified'] > 0) {
			$h .= ', '.p("avec un e-mail à la personne inscrite", "avec un e-mail aux {value} personnes inscrites", $withdrawn['notified']);
		}

		return $h;

	}

	/**
	 * Les adhérents engagés sur la date que l'e-mail n'atteint pas, faute d'adresse : nommés près du
	 * choix de prévenir, pour que celui qui annule les prévienne autrement. Vide sans aucun.
	 */
	public static function getUnreachable(\Collection $cCustomerUnreachable): string {

		if($cCustomerUnreachable->empty()) {
			return '';
		}

		$names = array_values($cCustomerUnreachable->makeArray(fn(\selling\Customer $eCustomer) => encode($eCustomer->getName())));

		return p(
			"{list} n'a pas d'adresse e-mail et ne reçoit pas ce message.",
			"{list} n'ont pas d'adresse e-mail et ne reçoivent pas ce message.",
			count($names),
			['list' => SubscriptionPaymentUi::getList($names)]
		);

	}

	/** La phrase de `getUnreachable()` sous le choix de prévenir, rien sans adhérent sans adresse. */
	protected static function getUnreachableInfo(\Collection $cCustomerUnreachable): string {

		$unreachable = self::getUnreachable($cCustomerUnreachable);

		return ($unreachable === '') ? '' : \util\FormUi::info($unreachable);

	}

	/** « Prévenir les 2 adhérents et le producteur par e-mail ». */
	protected static function getNotifyLabel(int $customers, int $producers): string {

		$producersLabel = p("le producteur", "les {value} producteurs", $producers);

		if($customers === 0) {
			return s("Prévenir {producers} par e-mail", ['producers' => $producersLabel]);
		}

		return s("Prévenir {customers} et {producers} par e-mail", [
			'customers' => p("l'adhérent", "les {value} adhérents", $customers),
			'producers' => $producersLabel
		]);

	}

	/**
	 * « Jeudi 24 septembre », le titre du panneau et de la case, ou « Jeudi 24 septembre 2026 » quand la
	 * date ne tombe pas l'année en cours, ce que décide `DistributionLib::fillWithYear()`.
	 */
	public static function getDayTitle(string $date, bool $withYear = FALSE): string {

		return \util\DateUi::getDayName((int)date('N', strtotime($date))).' '.\util\DateUi::textual($date, $withYear ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH);

	}

	/**
	 * « jeudi 24 septembre », le même jour pris dans une phrase : la fenêtre de commande, la raison
	 * d'une porte éteinte (`getSalesDeadlineReason()`), la saison en tête du tableau de bord. Une
	 * date et heure s'y passe aussi, l'heure n'en est pas lue. L'année suit la même règle que
	 * `getDayTitle()`.
	 */
	public static function getDayInSentence(string $date, bool $withYear = FALSE): string {

		return lcfirst(self::getDayTitle($date, $withYear));

	}

	/** Le titre d'une distribution, avec l'année quand elle ne tombe pas l'année en cours. */
	public static function getDistributionTitle(Distribution $eDistribution): string {

		$eDistribution->expects(['withYear', 'shopDate' => ['deliveryDate']]);

		return self::getDayTitle($eDistribution['shopDate']['deliveryDate'], $eDistribution['withYear']);

	}

	/**
	 * La fenêtre de commande en clair. Le jour de la semaine en fait partie : après un décalage, c'est
	 * lui qui dit que l'ouverture a suivi.
	 *
	 * `lcfirst()` sur le nom du jour est la forme du package (`ConfigurationUi`, lot E1), la table du
	 * cadriciel les rendant capitalisés. L'année suit la règle du jour de la distribution, dont la
	 * fenêtre fait partie.
	 *
	 * La fin est celle que la date tient (`Distribution::getOrderEndAt()`), au plus tard le début de sa
	 * distribution, et non la seule heure saisie.
	 *
	 * Sur une date que couvrent des contrats en commande par date (`cContractOrder`,
	 * `ContractLib::fillOrdersDeadline()`), chacun ferme à son délai : l'ouverture, puis une ligne par
	 * contrat, dans l'ordre de leurs fermetures, celle de l'AMAP pour un contrat sans délai, le contrat
	 * nommé sous la ligne quand son producteur en a plusieurs sur la date. Boutique
	 * éteinte (`hasShop`), l'ouverture n'ouvre rien, la grille d'un contrat prenant les commandes dès
	 * que la date existe : la première ligne ne la dit pas.
	 */
	public static function getOrderWindow(Distribution $eDistribution): string {

		$eDistribution->expects([
			'withYear',
			'hasShop',
			'cContractOrder',
			'shopDate' => ['orderStartAt']
		]);

		$orderStartAt = $eDistribution['shopDate']['orderStartAt'];

		if($eDistribution['cContractOrder']->notEmpty()) {
			return self::getOrderWindowByContract($eDistribution);
		}

		$orderEndAt = $eDistribution->getOrderEndAt();

		if(
			$orderStartAt === NULL or
			$orderEndAt === NULL
		) {
			return s("Sans limite de dates");
		}

		$hour = fn(string $datetime) => substr($datetime, 11, 5);

		return s("Du {dayStart} à {hourStart} au {dayEnd} à {hourEnd}", [
			'dayStart' => self::getDayInSentence($orderStartAt, $eDistribution['withYear']),
			'hourStart' => $hour($orderStartAt),
			'dayEnd' => self::getDayInSentence($orderEndAt, $eDistribution['withYear']),
			'hourEnd' => $hour($orderEndAt)
		]);

	}

	protected static function getOrderWindowByContract(Distribution $eDistribution): string {

		$orderStartAt = $eDistribution['hasShop'] ? $eDistribution['shopDate']['orderStartAt'] : NULL;

		$h = '<div>';
			$h .= ($orderStartAt === NULL) ?
				s("Ouvertes") :
				s("Ouvertes le {day} à {hour}", [
					'day' => self::getDayInSentence($orderStartAt, $eDistribution['withYear']),
					'hour' => substr($orderStartAt, 11, 5)
				]);
		$h .= '</div>';

		// Une pile écarte les lignes l'une de l'autre : le contrat nommé sous une ligne se lit avec elle, pas
		// avec la suivante.
		$h .= '<div class="util-stack util-stack-xs mt-1">';

		foreach($eDistribution['cContractOrder'] as $eContract) {

			$producer = encode($eContract['producer']['producer']['name']);

			// Les contrats sont triés par fermeture : ceux qui ont fermé viennent en tête, en gris, comme ceux
			// dont la fin tombe avant l'ouverture et qui ne prendront aucune commande.
			$closed = ($eContract['orderDeadline'] !== NULL and $eContract['orderDeadline'] < \Clock::datetime());
			$closedBeforeStart = ($closed === FALSE and $eContract['orderDeadline'] !== NULL and $orderStartAt !== NULL and $eContract['orderDeadline'] < $orderStartAt);

			$h .= '<div'.(($closed or $closedBeforeStart) ? ' class="color-muted"' : '').'>';

				if($eContract['orderDeadline'] === NULL) {
					$h .= s("<b>{producer}</b> sans date de fin", ['producer' => $producer]);
				} else {

					$values = [
						'producer' => $producer,
						'day' => self::getDayInSentence($eContract['orderDeadline'], $eDistribution['withYear']),
						'hour' => substr($eContract['orderDeadline'], 11, 5)
					];

					if($closed) {
						$h .= s("<b>{producer}</b> commandes fermées depuis le {day} à {hour}", $values);
					} else if($closedBeforeStart) {
						$h .= s("<b>{producer}</b> commandes fermées le {day} à {hour}, avant l'ouverture", $values);
					} else {
						$h .= s("<b>{producer}</b> jusqu'au {day} à {hour}", $values);
					}

				}

				if($eContract['severalContracts']) {
					$h .= '<br/><span class="util-annotation">'.encode($eContract['name']).'</span>';
				}

			$h .= '</div>';

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les choix du lieu d'une date, chacun sur la ligne que le panneau lit quand il n'y a pas à
	 * choisir : nom, adresse, et le créneau propre au point.
	 *
	 * @return array<int, string>
	 */
	protected static function getPointValues(\Collection $cPoint): array {

		$values = [];

		foreach($cPoint as $ePoint) {

			$slot = self::getSlotLine($ePoint['slotStart'], $ePoint['slotEnd']);

			$values[$ePoint['id']] = self::getPointLine($ePoint).($slot === NULL ? '' : ', '.$slot);

		}

		return $values;

	}

	/**
	 * Les points de retrait de la date dans le panneau qui règle son créneau, chacun avec le créneau
	 * qu'il tient de lui-même : c'est celui que le champ d'en dessous remplace.
	 */
	protected static function getPointsWithOwnSlot(\Collection $cPoint): string {

		if($cPoint->empty()) {
			return self::getPointLine(new \shop\Point());
		}

		$h = '';

		foreach(self::getPointValues($cPoint) as $line) {
			$h .= '<div>'.$line.'</div>';
		}

		return $h;

	}

	/**
	 * Les points de retrait de la date, une ligne chacun. Quand ils ne se tiennent pas aux mêmes heures,
	 * chaque ligne porte le créneau de son point, faute de quoi un seul créneau dirait à l'adhérent de
	 * l'autre point une heure qui n'est pas la sienne ; sinon le créneau se dit une fois, ailleurs.
	 *
	 * Public : la tête de la fiche du producteur et le calendrier du site nomment les points comme la
	 * distribution du moment les nomme.
	 *
	 * @return list<string>
	 */
	public static function getPointsLines(Distribution $eDistribution): array {

		if($eDistribution['cPoint']->empty()) {
			return [self::getPointLine(new \shop\Point())];
		}

		$slotShared = $eDistribution->hasSlotShared();

		$lines = [];

		foreach($eDistribution['cPoint'] as $ePoint) {

			$slot = $slotShared ? NULL : self::getSlotLine(...$eDistribution->getPointSlot($ePoint));

			$lines[] = self::getPointLine($ePoint).($slot === NULL ? '' : ', '.$slot);

		}

		return $lines;

	}

	/**
	 * Le point de retrait sur une ligne, sans le laisser changer.
	 *
	 * Public depuis M1 : le calendrier publié sur le site de l'AMAP nomme le lieu comme le panneau le
	 * nomme, faute de quoi les deux écritures divergeraient.
	 */
	public static function getPointLine(\shop\Point $ePoint): string {

		if($ePoint->empty()) {
			return s("Aucun point de retrait");
		}

		$ePoint->expects(['name']);

		$address = self::getPointAddress($ePoint);

		return encode($ePoint['name']).(($address === NULL) ? '' : ', '.$address);

	}

	/**
	 * L'adresse d'un point sur une ligne, rue puis lieu, ou rien quand le point n'en porte aucune. Le
	 * lieu ne suit que si la rue ne le dit pas déjà (`Point::hasPlaceInAddress()`).
	 */
	public static function getPointAddress(\shop\Point $ePoint): ?string {

		$ePoint->expects(['address', 'place']);

		$parts = array_filter([
			($ePoint['address'] === NULL) ? NULL : str_replace("\n", ', ', $ePoint['address']),
			$ePoint->hasPlaceInAddress() ? NULL : $ePoint['place']
		]);

		return ($parts === []) ? NULL : encode(implode(', ', $parts));

	}

	/**
	 * La tête de l'écran, posée en `mainTitle` par la vue comme sur les autres écrans du collectif
	 * (`ProducerUi::getTitle()`, `CustomerUi::getTitle()`). Aucune saison ne s'y choisit : l'écran est
	 * un calendrier qui part du mois en cours, et « Sélectionner » est à droite de son titre
	 * (`getCalendarTitle()`).
	 *
	 * La ligne de contexte compte les dates à venir (`getUpcomingContext()`) sur le résumé de la page
	 * (`DistributionLib::getSummary()`). `$seasonMissing` vient de `DistributionLib::getCollectionMissing()` :
	 * la roue lit ce verdict pour la même raison que le corps de l'écran. `$hasDistribution` dit que
	 * l'AMAP a déjà eu des dates, annulées et passées comprises, et `$hasUpcoming` qu'elle a une date à
	 * venir, annulée comprise : la roue ne propose « Modifier les dates » qu'à elle.
	 *
	 * `$months` sont les mois des dates que l'écran montre (`CsvLib::getMonths()`), que la roue exporte
	 * en livraisons. La roue se retire le temps de la sélection.
	 */
	public function getTitle(\structure\Structure $eStructure, array $summary, ?string $seasonMissing, bool $hasDistribution, bool $hasUpcoming, bool $seasonCreate, bool $select, array $months = [], int $level = 1, bool $help = FALSE): string {

		return \main\DesignUi::getPageHeader(
			s("Distributions"),
			self::getUpcomingContext($summary),
			tools: HelpUi::getButton('distributions', $help),
			settings: $select ? '' : self::getGear($eStructure, $hasDistribution, $hasUpcoming, $seasonCreate, $seasonMissing, $months),
			level: $level
		);

	}

	/**
	 * « 4 distributions à venir jusqu'au jeudi 17/12/2026, dont 1 annulée » : ce que le calendrier porte
	 * d'ici à la dernière date posée, avec son année puisqu'aucune période ne la situe. Rien sans date à
	 * venir, le bloc d'appel disant alors la dernière.
	 */
	public static function getUpcomingContext(array $summary): string {

		if($summary['upcomingAll'] === 0) {
			return '';
		}

		$h = p("{value} distribution à venir le {date}", "{value} distributions à venir jusqu'au {date}", $summary['upcomingAll'], [
			'date' => lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($summary['lastUpcoming'])))).' '.\util\DateUi::numeric($summary['lastUpcoming'], \util\DateUi::DATE)
		]);

		if($summary['canceledUpcoming'] > 0) {
			$h .= p(", dont {value} annulée", ", dont {value} annulées", $summary['canceledUpcoming']);
		}

		return $h;

	}

	/**
	 * Le rappel d'une AMAP dont toutes les dates sont passées, le même sur l'écran et sur le bloc
	 * « Prochaines distributions » du tableau de bord (`DashboardUi`).
	 */
	public static function getLastSentence(string $last, bool $withYear): string {
		return s("La dernière distribution a eu lieu le {value}.", lcfirst(self::getDayTitle($last, $withYear)));
	}

	/**
	 * L'adresse de l'écran, en lecture ou en sélection, avec ou sans les mois passés. Le succès et ce
	 * que la pose ou la modification des dates vient de faire suivent, pour l'écran où elles mènent.
	 */
	public static function urlList(\structure\Structure $eStructure, bool $past = FALSE, bool $select = FALSE, string $success = '', array $updated = []): string {

		$parameters = [];

		if($past) {
			$parameters['past'] = 1;
		}

		if($select) {
			$parameters['select'] = 1;
		}

		if($success !== '') {
			$parameters['success'] = $success;
		}

		// Ce que la pose ou la modification des dates vient de faire, que l'écran dit (`getCollectionUpdated()`).
		$parameters += array_filter($updated);

		return \structure\StructureUi::urlAmapDistributions($eStructure).($parameters === [] ? '' : '?'.http_build_query($parameters));

	}

	/**
	 * Le corps de l'écran : la pile des distributions, comme une boutique empile ses livraisons
	 * (`shop\DateUi::getDecks()`), puis leur calendrier. Aucune boutique ne s'y choisit, l'AMAP n'en
	 * ayant qu'une, née avec elle.
	 *
	 * Les collections, le calendrier et la distribution dépliée viennent de la page, qui les tire d'une
	 * seule lecture : `$cDistributionShown` porte les dates que l'écran montre, du mois en cours à la
	 * dernière ou toutes (`$past`), `$cDistributionFollowing` ce qui suit la distribution dépliée
	 * (`DistributionLib::getFollowing()`), `$cDistributionComing` les deux premières d'entre elles,
	 * en onglets après elle (`getComing()`), `$calendar` les dates montrées en pages de mois (`getCalendar()`), `$pointLegend`
	 * la légende de leurs points de retrait (`DistributionLib::getPointLegend()`), `$upcoming`
	 * le nombre des dates à venir et `$cDistributionCanceled` celles d'entre elles qui sont annulées
	 * (`getCanceled()`). `$hasPast` dit qu'une date tombe avant le mois en cours. `$summary` vient de
	 * `DistributionLib::getSummary()`, qui compte toutes les dates, et `$seasonMissing` de
	 * `DistributionLib::getCollectionMissing()`, qui pèse seul ce que la pose demande.
	 * `$hasDistribution` choisit les mots du bloc d'appel quand un fait manque (`getCollectionMissingWording()`).
	 * `$duties` dit si l'AMAP tient des permanences, que la fiche de chaque date à venir résume.
	 */
	public function getScreen(\structure\Structure $eStructure, \Collection $cDistributionShown, \Collection $cDistributionFollowing, \Collection $cDistributionComing, array $calendar, array $pointLegend, \Collection $cDistributionCanceled, int $upcoming, Distribution $eDistributionUnfolded, bool $duties, array $summary, ?string $seasonMissing, bool $hasDistribution, bool $seasonCreate, bool $select, bool $past, bool $hasPast): string {

		// Fermée, l'AMAP ne pose plus de dates (`Structure::acceptAmapDates()`) : aucun bloc d'appel n'y mène.
		$closed = ($seasonCreate === FALSE);

		if($summary['count'] === 0) {

			if($closed) {
				return '<div class="util-empty">'.s("L'AMAP est fermée et n'a posé aucune distribution.").'</div>';
			}

			if($seasonMissing !== NULL) {

				$wording = self::getCollectionMissingWording($eStructure, $seasonMissing, $hasDistribution);

				return self::getCallToAction($eStructure, $wording['title'], $wording['text'], $wording['button'], $wording['url']);

			}

			return self::getCallToAction(
				$eStructure,
				s("L'AMAP n'a pas encore de distribution"),
				s("Les adhérents ne voient aucune date à laquelle retirer leurs produits."),
				s("Poser les dates")
			);

		}

		$h = '';

		if(
			$summary['upcoming'] === 0 and
			$closed === FALSE
		) {

			if($seasonMissing !== NULL) {

				$wording = self::getCollectionMissingWording($eStructure, $seasonMissing, $hasDistribution);

				$h .= self::getCallToAction($eStructure, $wording['title'], $wording['text'], $wording['button'], $wording['url']);

			} else if($summary['last'] === NULL) {

				// La collection n'est pas vide et ne retient pourtant aucune date active : il n'y en a donc
				// pas de dernière à dater.
				$h .= self::getCallToAction(
					$eStructure,
					s("Aucune distribution active"),
					s("Toutes les distributions sont annulées."),
					s("Poser les dates")
				);

			} else {

				$h .= self::getCallToAction(
					$eStructure,
					s("Aucune distribution à venir"),
					self::getLastSentence($summary['last'], $summary['lastWithYear']),
					s("Poser les dates")
				);

			}

		}

		$h .= $this->getDecks($eStructure, $cDistributionShown, $cDistributionFollowing, $cDistributionComing, $calendar, $pointLegend, $cDistributionCanceled, $upcoming, $eDistributionUnfolded, $duties, $select, $past, $hasPast);

		if($select) {
			$h .= $this->getBatch();
		}

		return $h;

	}

	protected static function getCallToAction(\structure\Structure $eStructure, string $title, string $text, string $button, ?string $url = NULL): string {

		return \main\DesignUi::getBlockEmpty($title, $text, '<a href="'.($url ?? self::urlCreateCollection($eStructure)).'" class="btn btn-primary">'.$button.'</a>', cta: TRUE);

	}

	/**
	 * Une action dont la précondition manque ne s'ouvre pas, elle mène à ce qui manque (décidé le
	 * 24/09/2026) : tout ce qui, sur cet écran, mènerait au panneau passe donc par ici, et
	 * `page/distribution.p.php` y renvoie ceux qui atteignent sa route autrement.
	 *
	 * Quel fait manque, dans quel ordre et pesé sur quoi, c'est `DistributionLib::getCollectionMissing()` qui
	 * le dit, seul : ici on ne fait que nommer celui qu'il rend et mener où il se pose. Publique, l'écran
	 * des permanences disant le même fait (`DutyUi::getScreen()`).
	 *
	 * ⚠️ **Deux jeux de titres, et c'est `$hasDistribution` qui choisit** (voie C de la planche
	 * « encore, ou pas », tranchée le 28/09/2026). Une AMAP qui n'a jamais distribué n'a « pas encore »
	 * ce qui lui manque ; une AMAP qui a déjà eu des dates les a perdues, et « pas encore » y écrirait
	 * un titre faux. Le troisième fait change de sujet d'un jeu à l'autre, « n'a plus réglé » ne se
	 * disant pas. Le texte, le bouton et la raison ne bougent pas : ce qui manque est le même, seule la
	 * façon de le dire suit l'histoire du collectif.
	 *
	 * Le fait arrive en donnée, préparé par la page. L'écran des distributions le lit sur le compte déjà
	 * fait (`DistributionLib::getSummary()`, qui compte les annulées et les passées) ; celui des
	 * permanences le compte (`DistributionLib::countByAmap()`), la collection qu'il sert ne portant que
	 * la saison à venir.
	 *
	 * `$missing` n'est pas nullable : `NULL` n'est pas un fait manquant, il n'a donc pas de branche, et
	 * la garde reste chez l'appelant.
	 */
	public static function getCollectionMissingWording(\structure\Structure $eStructure, string $missing, bool $hasDistribution): array {

		return match($missing) {

			Distribution::MISSING_POINT => [
				'title' => match($hasDistribution) {
					FALSE => s("L'AMAP n'a pas encore de point de retrait"),
					TRUE => s("L'AMAP n'a plus de point de retrait")
				},
				'text' => s("Les adhérents n'ont aucun lieu où venir retirer leurs produits."),
				'button' => s("Ajouter un point de retrait"),
				'reason' => s("Il faut d'abord un point de retrait."),
				'url' => self::urlCreatePoint($eStructure)
			],

			Distribution::MISSING_DAY => [
				'title' => match($hasDistribution) {
					FALSE => s("L'AMAP n'a pas encore de jour de distribution"),
					TRUE => s("L'AMAP n'a plus de jour de distribution")
				},
				'text' => s("Les adhérents ne savent pas quel jour venir retirer leurs produits."),
				'button' => s("Choisir le jour"),
				'reason' => s("Il faut d'abord choisir le jour de distribution."),
				'url' => ConfigurationUi::urlUpdate($eStructure)
			]

		};

	}

	/**
	 * Le contrat qu'aucun producteur n'a ouvert n'empêche pas de poser des dates, et reste donc hors de ce
	 * que `DistributionLib::getCollectionMissing()` pèse : les dates se posent d'abord, les contrats s'y
	 * adossent ensuite.
	 *
	 * « Poser les dates » part du lendemain de la dernière date, refait il prolonge ; « Modifier les
	 * dates » ajoute, rétablit ou annule sur les dates à venir (décidé le 2026-11-21). Un geste refusé
	 * garde sa place et dit pourquoi.
	 *
	 * Les livraisons d'un mois s'exportent ici, sous la garde des exports CSV, un mois par entrée : le
	 * bureau les cherche avec ses distributions, et non dans les paramètres. Le bilan d'une période
	 * aussi, qui remplace celui de la saison close (planche distributions-bureau du chantier sans
	 * saison) : son panneau choisit les deux bornes.
	 */
	protected static function getGear(\structure\Structure $eStructure, bool $hasDistribution, bool $hasUpcoming, bool $seasonCreate, ?string $seasonMissing, array $months): string {

		$gestures = [s("Poser les dates") => self::urlCreateCollection($eStructure)];

		if($hasUpcoming) {
			$gestures[s("Modifier les dates")] = self::urlUpdateDates($eStructure);
		}

		if($seasonCreate === FALSE) {
			$reason = s("L'AMAP est fermée.");
		} else if($seasonMissing !== NULL) {
			// Le chemin vers ce qui manque est le bouton du bloc, juste en dessous, et une roue qui le
			// répéterait serait un doublon.
			$reason = self::getCollectionMissingWording($eStructure, $seasonMissing, $hasDistribution)['reason'];
		} else {
			$reason = NULL;
		}

		$items = '';

		foreach($gestures as $label => $url) {

			if($reason === NULL) {
				$items .= '<a href="'.$url.'" class="dropdown-item">'.$label.'</a>';
			} else {
				$items .= '<a class="dropdown-item disabled">';
					$items .= '<div class="util-item-label">'.$label.'</div>';
					$items .= '<div class="util-item-more">'.$reason.'</div>';
				$items .= '</a>';
			}

		}

		if($hasDistribution and $eStructure->canPersonalData()) {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<a href="'.ReviewUi::url($eStructure).'" class="dropdown-item">'.s("Bilan de l'année").'</a>';
			$items .= '<a href="'.BalanceUi::urlPeriod($eStructure).'" class="dropdown-item">'.s("Exporter le bilan").'</a>';
		}

		if($months !== [] and $eStructure->canPersonalData()) {

			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<div class="dropdown-title">'.s("Exporter les livraisons du mois").'</div>';

			foreach($months as $month) {
				$items .= '<a href="/amap/csv:exportDeliveries?id='.$eStructure['id'].'&month='.$month.'" data-ajax-download data-waiter class="dropdown-item">'.mb_ucfirst(\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR)).'</a>';
			}

		}

		return \main\DesignUi::getGear($items);

	}

	public static function urlCreateCollection(\structure\Structure $eStructure): string {
		return '/amap/distribution:createCollection?amap='.$eStructure['id'];
	}

	public static function urlUpdateDates(\structure\Structure $eStructure): string {
		return '/amap/distribution:updateDates?amap='.$eStructure['id'];
	}

	/**
	 * Le message qui accueille l'écran après « Poser les dates » ou « Modifier les dates », en tête du
	 * corps de la page et non dans son titre, qui reste collé en haut au défilement : les dates posées
	 * et rétablies, et les producteurs prévenus. Les nombres viennent de l'adresse, et seul un
	 * changement réel se nomme. Aucun producteur ne tient d'office une date neuve, chacun choisit les
	 * siennes ensuite. « Modifier les dates » envoyé sans rien changer (`$unchanged`) le dit, en
	 * information.
	 */
	public function getCollectionUpdated(?int $added, ?int $restored, ?int $notified, bool $unchanged = FALSE): string {

		if($unchanged) {
			return '<div class="util-block-info mb-2">'.s("Aucune date n'a été modifiée.").'</div>';
		}

		$message = self::getCollectionMessage($added, $restored, $notified);

		if($message === '') {
			return '';
		}

		return '<div class="util-block-success mb-2">'.$message.'</div>';

	}

	/**
	 * Le texte de ce message, que le tableau de bord reprend quand les dates y sont posées, depuis la
	 * mise en route (`AlertUi::getSuccess()`, `Distribution::createdCollection`).
	 */
	public static function getCollectionMessage(?int $added, ?int $restored, ?int $notified): string {

		$messages = [];

		if($added !== NULL and $added > 0) {
			$messages[] = p("{value} distribution posée. Aucun producteur ne la livre encore.", "{value} distributions posées. Aucun producteur ne les livre encore.", $added);
		}

		if($restored !== NULL and $restored > 0) {
			$messages[] = p("{value} distribution rétablie.", "{value} distributions rétablies.", $restored);
		}

		if($notified !== NULL and $notified > 0) {
			$messages[] = p("{value} producteur prévenu par e-mail.", "{value} producteurs prévenus par e-mail.", $notified);
		}

		return implode(' ', $messages);

	}

	public static function urlCreatePoint(\structure\Structure $eStructure): string {
		return '/shop/point:create?structure='.$eStructure['id'].'&type='.\shop\Point::PLACE;
	}

	/**
	 * La fiche de la distribution dépliée et celles des deux dates qui la suivent, en onglets, puis le calendrier
	 * des dates montrées, du mois en cours à la dernière, ou depuis la première avec « Mois passés »
	 * (décidé le 2026-11-21). Les producteurs ne se nomment que sur une fiche : une ligne ne dit que sa
	 * date et ce qui la distingue.
	 *
	 * Le calendrier marque une date annulée sans dire ce que deviennent ses paniers : un groupe fermé
	 * le suit, qui porte les annulées à venir sur leur ligne, avec leur pastille et la suite de leurs
	 * paniers. Sans annulée, il n'y a pas de groupe. Au téléphone, un jour du calendrier ne fait pas la
	 * largeur d'un doigt : les mêmes dates s'y lisent en liste, chacune vers sa feuille.
	 *
	 * En sélection, les dates à venir reviennent en liste à toutes les largeurs, une case par ligne.
	 */
	protected function getDecks(\structure\Structure $eStructure, \Collection $cDistributionShown, \Collection $cDistributionFollowing, \Collection $cDistributionComing, array $calendar, array $pointLegend, \Collection $cDistributionCanceled, int $upcoming, Distribution $eDistributionUnfolded, bool $duties, bool $select, bool $past, bool $hasPast): string {

		$h = '<div id="amap-distribution-decks"'.($select ? ' data-batch="#batch-distribution"' : '').'>';

			if($eDistributionUnfolded->notEmpty()) {

				$tabs = self::getComingTab($eDistributionUnfolded, TRUE, $eDistributionUnfolded['status'] === Distribution::CANCELED);
				$panels = self::getComingPanel($eDistributionUnfolded, TRUE, $this->getRecordNext($eDistributionUnfolded, $duties));

				foreach($cDistributionComing as $eDistribution) {
					$tabs .= self::getComingTab($eDistribution, FALSE, $eDistribution['status'] === Distribution::CANCELED);
					$panels .= self::getComingPanel($eDistribution, FALSE, $this->getRecordNext($eDistribution, $duties));
				}

				$h .= self::getComing($tabs, $panels, TRUE);

			}

			if($cDistributionShown->notEmpty()) {

				$h .= self::getCalendarTitle($eStructure, $upcoming, $select, $past, $hasPast);

				if($select) {

					$h .= self::getDeckList($this->getDeckRows($cDistributionFollowing, TRUE));

				} else {

					$h .= '<div class="hide-xs-down">';
						$h .= self::getHolderToChooseTodo(self::getHolderToChoose($cDistributionShown));
						$h .= self::getPointLegend($pointLegend);
						$h .= self::getCalendar($calendar);

						if($cDistributionCanceled->notEmpty()) {

							$h .= self::getDeckGroup(
								s("Distributions annulées à venir"),
								p("{value} distribution", "{value} distributions", $cDistributionCanceled->count()),
								$cDistributionCanceled->count(),
								$this->getDeckRows($cDistributionCanceled, FALSE),
								FALSE
							);

						}

					$h .= '</div>';

					$h .= '<div class="hide-sm-up">';
						$h .= self::getDeckList($this->getDeckRows($cDistributionShown, FALSE));
					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	// Les gestes du titre rouvrent l'écran sur le calendrier qu'ils changent, et non en haut de page.
	public static function getCalendarId(): string {
		return 'amap-distribution-list-calendar';
	}

	/**
	 * « Calendrier » et le compte des dates à venir, puis ses deux gestes à droite, comme la liste des
	 * livraisons d'une boutique : « Mois passés » quand une date tombe avant le mois en cours, hors
	 * sélection, « Sélectionner » pour les actions groupées. Sans date à venir, ni compte, un nombre
	 * nul se taisant, ni geste : le calendrier montre déjà tout le passé, et aucune action groupée ne
	 * prend une date passée. En sélection, « Terminé » reprend l'icône du geste qui l'a ouverte, pour
	 * se lire comme le même bouton dans son autre état.
	 */
	protected static function getCalendarTitle(\structure\Structure $eStructure, int $upcoming, bool $select, bool $past, bool $hasPast): string {

		$tools = '';

		if($upcoming > 0) {

			// En sélection, la liste ne porte que les dates à venir : les mois passés n'y changeraient rien.
			if($hasPast and $select === FALSE) {
				$tools .= '<a href="'.self::urlList($eStructure, $past === FALSE, $select).'#'.self::getCalendarId().'" class="btn btn-outline-primary">'.\Asset::icon('clock-history').' '.($past ? s("Masquer les mois passés") : s("Mois passés")).'</a> ';
			}

			$tools .= '<a href="'.self::urlList($eStructure, $past, $select === FALSE).'#'.self::getCalendarId().'" class="btn btn-outline-primary">'.\Asset::icon('check2-square').' '.($select ? s("Terminé") : s("Sélectionner")).'</a>';

		}

		$h = \main\DesignUi::getTitle('h3', s("Calendrier").($upcoming > 0 ? ' '.\main\DesignUi::getCounter($upcoming) : ''), $tools !== '' ? '<div>'.$tools.'</div>' : '', 'mt-2', ['id' => self::getCalendarId()]);

		return $h;

	}

	/** Une liste de dates sans tête de groupe : le titre du calendrier la porte. */
	protected static function getDeckList(string $rows): string {

		return \main\DesignUi::getDeckFold($rows, 'util-deck-3 mb-2');

	}

	protected function getDeckRows(\Collection $cDistribution, bool $select): string {

		$rows = '';

		foreach($cDistribution as $eDistribution) {
			$rows .= $this->getDeckRow($eDistribution, $select);
		}

		return $rows;

	}

	/**
	 * Les dates montrées en pages de mois. Chaque date ouvre sa feuille de distribution, la seule page
	 * d'une date, dont la roue mène au panneau. Une date à venir est pleine, une date passée neutre et
	 * une date annulée barrée, passée ou non : elle garde sa place, celle d'une date qui existe sans
	 * être retenue. Une date à qui il reste à choisir des producteurs ouvre « Choisir des producteurs »
	 * (`isHolderToChoose()`), comme sa ligne au téléphone.
	 */
	protected static function getCalendar(array $calendar): string {

		return \main\DesignUi::getCalendarSheets($calendar, fn(int $day, Distribution $eDistribution) => self::getCalendarDay($eDistribution), spaced: TRUE);

	}

	/**
	 * Les dates à qui il reste à choisir des producteurs (`isHolderToChoose()`), dans l'ordre de la
	 * collection : celles que le calendrier marque d'un jour orange.
	 */
	protected static function getHolderToChoose(\Collection $cDistribution): \Collection {

		return $cDistribution->find(fn(Distribution $eDistribution) => self::isHolderToChoose($eDistribution), clone: FALSE);

	}

	/**
	 * Au-dessus du calendrier, le compte des dates sans producteur et « Choisir des producteurs » sur la
	 * première, le même bloc que celui des dates ajoutées que le producteur lit au-dessus du sien
	 * (`getHeldAdded()`). Une date à la fois : l'enregistrement rouvre l'écran, qui recompte. Au
	 * téléphone, la ligne de chaque date porte déjà le geste, et le bloc part avec le calendrier.
	 */
	protected static function getHolderToChooseTodo(\Collection $cDistributionToChoose): string {

		if($cDistributionToChoose->empty()) {
			return '';
		}

		$eDistributionFirst = $cDistributionToChoose->first();
		$count = $cDistributionToChoose->count();

		$h = '<div class="util-block-todo mb-2">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.p("Une distribution sans producteur", "{value} distributions sans producteur", $count).'</div>';
				$h .= '<div class="util-block-info-help">'.p("Elle a lieu le {date}.", "La prochaine a lieu le {date}.", $count, ['date' => self::getDayInSentence($eDistributionFirst['shopDate']['deliveryDate'], $eDistributionFirst['withYear'])]).'</div>';
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.self::urlUpdateHolders($eDistributionFirst).'" class="btn">'.s("Choisir des producteurs").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les points de retrait du calendrier et leur nombre de dates, au-dessus de lui : le point par défaut
	 * a la marque d'un jour tenu, chaque autre point celle d'un jour tenu ailleurs. Rien quand aucune
	 * date n'est ailleurs. Au téléphone, la légende part avec le calendrier, et la ligne de chaque date
	 * nomme son point (`getRowName()`).
	 */
	protected static function getPointLegend(array $pointLegend): string {

		if($pointLegend === []) {
			return '';
		}

		$entries = [];

		foreach($pointLegend as ['point' => $ePoint, 'dates' => $dates, 'elsewhere' => $elsewhere]) {

			$entries[] = \main\DesignUi::getLegendItem(s("{point}, {dates}", ['point' => encode($ePoint['name']), 'dates' => p("{value} date", "{value} dates", $dates)]), \main\DesignUi::getCalendarSheetMark('held', $elsewhere));

		}

		$h = \main\DesignUi::getLegend($entries, class: 'mb-1');

		return $h;

	}

	protected static function getCalendarDay(Distribution $eDistribution): ?array {

		if($eDistribution->empty()) {
			return NULL;
		}

		// Annulée, passée ou à venir : la date se barre. Passée et tenue, elle passe au neutre ; à venir, elle
		// reste pleine.
		if($eDistribution['status'] === Distribution::CANCELED) {
			$state = 'skipped';
		} else if($eDistribution['shopDate']['deliveryDate'] < \Clock::date()) {
			$state = 'muted';
		} else {
			$state = 'held';
		}

		// La teinte du badge « Aucun producteur », trop large pour la case, et son geste.
		$warning = self::isHolderToChoose($eDistribution);

		return [
			'state' => $state,
			// Tenue ailleurs qu'au point par défaut, la date garde son état et prend la marque du lieu, que la
			// légende nomme.
			'elsewhere' => $eDistribution['ePointElsewhere']->notEmpty(),
			'warning' => $warning,
			'attributes' => ['href' => $warning ? self::urlUpdateHolders($eDistribution) : SheetUi::url($eDistribution)]
		];

	}

	/**
	 * Le nombre de feuilles sous le groupe dit combien il en contient, comme sur une boutique
	 * (`shop\DateUi::getDeckGroup()`).
	 */
	public static function getDeckGroup(string $title, string $summary, int $count, string $rows, bool $open): string {

		$layers = match(min($count, 4)) {
			1 => '',
			2 => ' util-deck-1',
			3 => ' util-deck-2',
			4 => ' util-deck-3'
		};

		$h = '<div class="util-deck'.$layers.($open ? ' util-deck-open' : '').' mb-2">';

			$h .= \main\DesignUi::getDeckHeadVisual('', $title, $summary, toggle: \main\DesignUi::getDeckToggle());

			$h .= '<div class="util-deck-fold">'.$rows.'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de la pile.
	 *
	 * En lecture, la ligne d'une date de la saison mène à sa feuille, comme son jour du calendrier
	 * qu'elle remplace au téléphone, passée comme à venir puisque la feuille sert aussi à rattraper un
	 * émargement, sauf une date à qui il reste à choisir des producteurs (`isHolderToChoose()`), qui
	 * porte « Choisir des producteurs ». En sélection, la ligne cesse d'être un lien et porte sa case,
	 * sauf si aucune action groupée ne l'accepte : une case éteinte demanderait d'expliquer pourquoi elle
	 * refuse de se cocher.
	 */
	protected function getDeckRow(Distribution $eDistribution, bool $select): string {

		$name = '<div class="util-deck-row-name">'.self::getRowName($eDistribution).'</div>';

		if($select) {

			$batch = self::getBatchAccepted($eDistribution);

			$h = '<div class="util-deck-row">';
				if($batch !== []) {
					$h .= \main\DesignUi::getCheckbox('label', self::getBatchCheckbox($eDistribution, $batch));
				}
				$h .= $name;
			$h .= '</div>';

			return $h;

		}

		if(self::isHolderToChoose($eDistribution)) {

			$h = '<div class="util-deck-row">';
				$h .= $name;
				$h .= self::getUpdateHoldersLink($eDistribution);
			$h .= '</div>';

			return $h;

		}

		$h = '<a href="'.SheetUi::url($eDistribution).'" class="util-deck-row">';
			$h .= $name;
			$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Les dates à venir sous leur titre, un onglet chacune, chaque panneau avec la carte de sa date.
	 * `$tabs` et `$panels` viennent de l'écran qui les montre (`getComingTab()`, `getComingPanel()`).
	 * Sans `$tabsOnPhone`, le titre et la rangée d'onglets sont cachés au téléphone, où seul le panneau
	 * ouvert paraît : l'onglet Distributions d'un contrat y garde sa liste des dates.
	 */
	public static function getComing(string $tabs, string $panels, bool $tabsOnPhone): string {

		$hide = $tabsOnPhone ? '' : ' hide-xs-down';

		$h = \main\DesignUi::getTitle('h3', s("À venir"), class: $tabsOnPhone ? '' : 'hide-xs-down');

		$h .= '<div class="tabs tabs-h mb-4">';
			$h .= '<div class="tabs-item'.$hide.'">'.$tabs.'</div>';
			$h .= $panels;
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'onglet d'une date à venir : son jour en court, barré quand `$struck` le dit. Ce qui barre est à
	 * l'écran qui la montre : au bureau, une distribution annulée ; dans un contrat, une date que le
	 * contrat a perdue, qui peut rester active quand le producteur a annulé sa livraison.
	 */
	public static function getComingTab(Distribution $eDistribution, bool $selected, bool $struck): string {

		$date = $eDistribution['shopDate']['deliveryDate'];
		$label = \util\DateUi::getDayNameShort((int)date('N', strtotime($date))).' '.\util\DateUi::dayMonthShort($date);

		if($struck) {
			$label = '<span class="util-strikethrough">'.$label.'</span>';
		}

		return \main\DesignUi::getTabItem(self::getComingId($eDistribution), $label, $selected);

	}

	public static function getComingPanel(Distribution $eDistribution, bool $selected, string $content): string {

		return '<div class="tab-panel'.($selected ? ' selected' : '').'" '.attr('data-tab', self::getComingId($eDistribution)).'>'.$content.'</div>';

	}

	protected static function getComingId(Distribution $eDistribution): string {
		return 'amap-distribution-coming-'.$eDistribution['id'];
	}

	public static function urlUpdate(Distribution $eDistribution): string {
		return '/amap/distribution:update?id='.$eDistribution['id'];
	}

	public static function urlUpdateHolders(Distribution $eDistribution): string {
		return '/amap/distribution:updateHolders?id='.$eDistribution['id'];
	}

	protected static function getUpdateHoldersLink(Distribution $eDistribution): string {
		return '<a href="'.self::urlUpdateHolders($eDistribution).'" class="btn btn-sm btn-outline-primary">'.s("Choisir des producteurs").'</a>';
	}

	public static function getRecordNextId(Distribution $eDistribution): string {
		return 'amap-distribution-next-'.$eDistribution['id'];
	}

	/**
	 * Le jour et ses paniers, puis dans une seconde colonne ce qui le distingue : son point quand ce n'est
	 * pas celui par défaut, ses marques et ce que `getHolderLine()` en dit. Une date ordinaire n'y porte
	 * rien d'autre que ses marques.
	 *
	 * Des `div` et non des `span` : les paniers passent sous le jour au bureau, en bloc, et le suivent
	 * sur sa ligne sous 768 px (`util-annotation-inline-sm-down`).
	 *
	 * ⚠️ Les deux vivent **dans** la cellule du nom et non côte à côte dans la ligne : `util-deck-row`
	 * est un `flex` sans `flex-wrap`, et `util-deck-row-name` y est en `flex: 1` de base nulle, donc une
	 * colonne posée à côté de lui prend sa largeur de contenu et ne lui laisse que le reste. Mesuré
	 * sur la planche : 232 px aux porteurs et 43 px au jour, qui tombait sur trois lignes.
	 */
	protected static function getRowName(Distribution $eDistribution): string {

		$h = '<div class="amap-row-split">';
			$h .= '<div>'.self::getDistributionTitle($eDistribution).self::getRowBaskets($eDistribution).'</div>';
			$h .= '<div>'.self::getPointElsewhere($eDistribution).self::getMarks($eDistribution).self::getHolderLine($eDistribution).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le point d'une date tenue ailleurs qu'au point par défaut (`DistributionLib::fillPointElsewhere()`),
	 * en tête des marques : la ligne le nomme là où le calendrier ne pose qu'un point à l'encre. Absent
	 * du titre de la fiche dépliée, qui lit `getMarks()` et nomme les points de la date en toutes lettres
	 * (`getPointsLines()`).
	 */
	protected static function getPointElsewhere(Distribution $eDistribution): string {

		if($eDistribution['ePointElsewhere']->empty()) {
			return '';
		}

		return ' <span class="badge badge-info badge-dot">'.encode($eDistribution['ePointElsewhere']['name']).'</span>';

	}

	/**
	 * Les paniers que la feuille sert ce jour-là (`SubscriptionDistributionLib::fillBasketsServedByDistributions()`),
	 * rien quand elle n'en sert aucun, donc rien sur une date annulée.
	 */
	protected static function getRowBaskets(Distribution $eDistribution): string {

		if($eDistribution['basketsServed'] === 0) {
			return '';
		}

		// L'espace qui précède est la seule coupure entre le jour et ses paniers quand l'annotation suit
		// sur sa ligne : sans elle, une colonne de jour trop étroite coupe dans le jour.
		return ' <div class="util-annotation util-annotation-inline-sm-down">'.p("{value}&nbsp;livraison", "{value}&nbsp;livraisons", $eDistribution['basketsServed']).'</div>';

	}

	/**
	 * Ce que la ligne d'une date dit de ses porteurs, ou '' quand elle n'a rien à en dire : leurs noms
	 * ne sont que sur la fiche de chaque onglet et dans le panneau de la date. Chaque morceau
	 * porte l'espace qui le sépare de ce qui le précède, comme les marques (`getMarks()`).
	 *
	 * Une date à venir que personne ne tient le dit en orange, et rien d'autre : il reste à y choisir
	 * des producteurs, ce que sa ligne, son jour du calendrier et sa fiche proposent
	 * (`isHolderToChoose()`). Une date passée sans porteur n'appelle plus aucun geste et se tait. Sur
	 * une autre date, un producteur qui ne livre pas ou reporte se lit dans son badge
	 * (`getHolderOff()`), comme celui qui ne tient pas une date de son rythme (`getHolderOffRhythm()`).
	 * Quand tous ont annulé ou reporté, la date dit « Aucun producteur » et qui s'est retiré, sans les
	 * badges du rythme (`isHolderWithdrawn()`).
	 *
	 * Une date annulée n'en montre aucun, comme elle ne montre ni ses commandes ni son créneau : elle
	 * ne porte plus que son état, et ses désignations lui reviennent si elle est rétablie. Celle dont
	 * les paniers sont partis ailleurs dit où (G9-19 T2) : c'est ce que les adhérents demanderont au
	 * bureau. Une date proposée au producteur dit qu'elle attend sa réponse, qu'il l'a refusée (G9-21
	 * T2), ou qu'elle est restée sans réponse quand il ne peut plus la donner : annoncer une attente
	 * ferait patienter le bureau pour des paniers qui n'ont plus de date.
	 */
	protected static function getHolderLine(Distribution $eDistribution): string {

		if($eDistribution['status'] === Distribution::CANCELED) {

			$days = fn(\Collection $cDistributionHost) => implode(', ', $cDistributionHost->makeArray(fn(Distribution $eDistributionHost) => lcfirst(self::getDistributionTitle($eDistributionHost))));

			$lines = [];

			if($eDistribution['cDistributionPostponedTo']->notEmpty()) {
				$lines[] = s("Livraisons reportées au {value}", $days($eDistribution['cDistributionPostponedTo']));
			}

			if($eDistribution['cDistributionAwaitedTo']->notEmpty()) {
				$lines[] = s("Report proposé au {value}, en attente du producteur", $days($eDistribution['cDistributionAwaitedTo']));
			}

			if($eDistribution['cDistributionUnansweredTo']->notEmpty()) {
				$lines[] = s("Report proposé au {value}, resté sans réponse, livraisons sans date", $days($eDistribution['cDistributionUnansweredTo']));
			}

			if($eDistribution['cDistributionRefusedTo']->notEmpty()) {
				$lines[] = s("Report au {value} refusé par le producteur, livraisons sans date", $days($eDistribution['cDistributionRefusedTo']));
			}

			return implode('<br/>', array_map(fn(string $line) => ' <span class="color-muted">'.$line.'</span>', $lines));

		}

		if(self::isHolderNone($eDistribution)) {
			return self::getHolderNone();
		}

		if(self::isHolderWithdrawn($eDistribution)) {
			return self::getHolderNone().self::getHolderOff($eDistribution['cDistributionHolderOff']);
		}

		return self::getHolderOff($eDistribution['cDistributionHolderOff']).self::getHolderOffRhythm($eDistribution['cProducerOffRhythm']);

	}

	/**
	 * Une date à qui il reste à choisir des producteurs et dont le bureau peut les choisir : son jour du
	 * calendrier, sa ligne et sa fiche mènent à « Choisir des producteurs » (`updateHolders()`), seule
	 * voie vers ce panneau pour une date que les onglets ne montrent pas.
	 */
	protected static function isHolderToChoose(Distribution $eDistribution): bool {
		return (self::isHolderNone($eDistribution) and $eDistribution->assertUpdateHolders());
	}

	/**
	 * Une date active à venir que personne ne livre, à qui il reste à choisir des producteurs. Celle dont
	 * un producteur a annulé ou reporté sa livraison n'en est pas : ses badges (`getHolderOff()`) disent
	 * qui, et c'est ce que le bureau doit lire avant tout autre geste.
	 */
	protected static function isHolderNone(Distribution $eDistribution): bool {

		return (
			$eDistribution['status'] === Distribution::ACTIVE and
			$eDistribution['cDistributionHolder']->empty() and
			$eDistribution['cDistributionHolderOff']->empty() and
			$eDistribution['shopDate']->isPast() === FALSE
		);

	}

	/**
	 * Une date active à venir que personne ne livre plus, chacun de ses producteurs ayant annulé ou
	 * reporté : « Aucun producteur » et le badge de chacun, sans ceux qui ne la tiennent pas de leur
	 * rythme (`getHolderOffRhythm()`), comme une date que personne ne tient.
	 */
	protected static function isHolderWithdrawn(Distribution $eDistribution): bool {

		return (
			$eDistribution['status'] === Distribution::ACTIVE and
			$eDistribution['cDistributionHolder']->empty() and
			$eDistribution['cDistributionHolderOff']->notEmpty() and
			$eDistribution['shopDate']->isPast() === FALSE
		);

	}

	protected static function getHolderNone(): string {
		return ' <span class="badge badge-warning">'.s("Aucun producteur").'</span>';
	}

	/**
	 * Les producteurs qui ont annulé ou reporté leur livraison de la date (G9-21), chacun dans son
	 * badge : le bureau doit le lire sans ouvrir la date, c'est à lui que l'adhérent le demandera à la
	 * distribution. Une information et non une alerte : rien n'y attend de geste du bureau, l'orange
	 * restant à ce qui en demande un (arbitrage du 2026-10-16).
	 */
	protected static function getHolderOff(\Collection $cDistributionHolderOff): string {

		$h = '';

		foreach($cDistributionHolderOff as $eDistributionHolder) {

			$producer = encode($eDistributionHolder['producer']['producer']['name']);

			$text = match($eDistributionHolder['status']) {
				DistributionHolder::CANCELED => s("{producer} ne livre pas", ['producer' => $producer]),
				DistributionHolder::POSTPONED => self::getHolderPostponed($eDistributionHolder, $producer)
			};

			$h .= ' <span class="badge badge-info">'.$text.'</span>';

		}

		return $h;

	}

	/** Le badge d'une livraison reportée, qui nomme la date d'accueil et dit si elle précède la sienne. */
	protected static function getHolderPostponed(DistributionHolder $eDistributionHolder, string $producer): string {

		if($eDistributionHolder['postponedTo']->empty()) {
			return s("{producer} reporte sa livraison", ['producer' => $producer]);
		}

		$values = ['producer' => $producer, 'day' => lcfirst(self::getDistributionTitle($eDistributionHolder['postponedTo']))];

		return $eDistributionHolder['advanced']
			? s("{producer} avance au {day}", $values)
			: s("{producer} reporte au {day}", $values);

	}

	/**
	 * Les producteurs dont c'est une date du rythme et qui ne la tiennent pas
	 * (`DistributionHolderLib::fillOffRhythm()`) : le bureau l'a décochée, une exception à son rythme,
	 * ou l'a oubliée. Une information comme `getHolderOff()`, que la ligne garde jusqu'au jour de la date.
	 */
	protected static function getHolderOffRhythm(\Collection $cProducerOffRhythm): string {

		$h = '';

		foreach($cProducerOffRhythm as $eProducer) {
			$h .= ' <span class="badge badge-info">'.s("Sans {producer}", ['producer' => encode($eProducer['producer']['name'])]).'</span>';
		}

		return $h;

	}

	/**
	 * Les structures productrices de ces porteurs, dans leur ordre, sans celle d'un producteur à qui
	 * l'écran parle et qui n'a pas à se lire parmi les autres.
	 *
	 * @return \structure\Structure[]
	 */
	protected static function getHolderStructures(\Collection $cDistributionHolder, Producer $eProducerExcluded = new Producer()): array {

		$producers = [];

		foreach($cDistributionHolder as $eDistributionHolder) {

			if($eDistributionHolder['producer']->is($eProducerExcluded) === FALSE) {
				$producers[] = $eDistributionHolder['producer']['producer'];
			}

		}

		return $producers;

	}

	/**
	 * La fiche d'une date à venir, dans son onglet au-dessus de la pile et non dedans, même position que
	 * `shop\DateUi::getDeck()` pour sa livraison en cours (`isSlotDeck()`). Une fiche et non un deck : elle
	 * porte tout ce qui se rattache à la date, chaque information sur sa branche, la feuille de
	 * distribution en geste principal tant que la date n'est pas annulée, et son titre y mène aussi.
	 * Ses autres gestes sont des disques à côté d'elle (`getRecordDiscs()`).
	 */
	public function getRecordNext(Distribution $eDistribution, bool $duties): string {

		$slot = self::getSlotSharedValue($eDistribution);

		$record = '<div class="util-record-main">';

			$record .= '<div class="util-record-head">';
				$record .= \util\DateUi::calendar($eDistribution['shopDate']['deliveryDate']);
				$record .= '<div class="util-record-identity">';
					$record .= '<h3 class="util-record-title"><a href="'.SheetUi::url($eDistribution).'">'.self::getDistributionTitle($eDistribution).'</a>'.self::getMarks($eDistribution).'</h3>';
					foreach(self::getPointsLines($eDistribution) as $line) {
						$record .= '<div class="util-record-context">'.$line.'</div>';
					}
				$record .= '</div>';
			$record .= '</div>';

			$record .= '<div class="util-record-actions">';

				if($eDistribution['status'] === Distribution::ACTIVE) {
					$record .= '<a href="'.SheetUi::url($eDistribution).'" class="btn btn-primary">'.\Asset::icon('file-earmark-text').' '.s("Feuille de distribution").'</a>';
				}

			$record .= '</div>';

		$record .= '</div>';

		$items = '';

		// Une date annulée ne porte plus que son état et, quand ses paniers sont partis ailleurs, où
		// ils vont, comme sa ligne (`getHolderLine()`).
		if($eDistribution['status'] === Distribution::CANCELED) {

			$postponed = self::getHolderLine($eDistribution);

			if($postponed !== '') {
				$items .= \main\DesignUi::getRecordItem(s("Livraisons"), $postponed);
			}

		} else {

			if($slot !== NULL) {
				$items .= \main\DesignUi::getRecordItem(s("Créneau"), $slot);
			}

			$items .= \main\DesignUi::getRecordItem(s("Producteurs"), self::getRecordProducers($eDistribution));

			if($eDistribution['basketsServed'] > 0) {
				$items .= \main\DesignUi::getRecordItem(s("Livraisons"), p("{value}&nbsp;livraison", "{value}&nbsp;livraisons", $eDistribution['basketsServed']));
			}

			if(
				$duties and
				$eDistribution['cDuty']->notEmpty()
			) {
				$items .= \main\DesignUi::getRecordItem(s("Permanence"), DutyUi::getDeckBadge($eDistribution).' <a href="'.DutyUi::urlList($eDistribution['amap']).'" class="btn btn-sm btn-outline-primary">'.s("Voir les permanences").'</a>');
			}

		}

		if($items !== '') {
			$record .= '<ul class="util-record-list">'.$items.'</ul>';
		}

		$discs = self::getRecordDiscs($eDistribution);

		if($discs === '') {
			return \main\DesignUi::getRecord($record, attributes: ['id' => self::getRecordNextId($eDistribution)]);
		}

		return '<div id="'.self::getRecordNextId($eDistribution).'" class="util-record-side">'.\main\DesignUi::getRecord($record).$discs.'</div>';

	}

	/**
	 * Tous les producteurs de la date en une seule liste, puis ceux qui ne livrent pas ou reportent.
	 * Une date que personne ne tient le dit comme sa ligne, et propose d'y choisir des producteurs
	 * quand le bureau le peut.
	 */
	protected static function getRecordProducers(Distribution $eDistribution): string {

		if(self::isHolderToChoose($eDistribution)) {
			return self::getHolderNone().' '.self::getUpdateHoldersLink($eDistribution);
		}

		$producers = self::getHolderStructures($eDistribution['cDistributionHolder']);

		if($producers === []) {

			$h = self::getHolderNone();
			$h .= self::getHolderOff($eDistribution['cDistributionHolderOff']);
			$h .= ' <a href="'.\structure\StructureUi::urlAmapProducers($eDistribution['amap']).'" class="btn btn-sm btn-outline-primary">'.s("Voir les producteurs").'</a>';

			return $h;

		}

		$h = ProducerUi::getVignettes($producers);
		$h .= self::getHolderOff($eDistribution['cDistributionHolderOff']);
		$h .= self::getHolderOffRhythm($eDistribution['cProducerOffRhythm']);

		return $h;

	}

	/**
	 * Les gestes d'une seule distribution, ceux de la barre de sélection, en disques à côté de sa fiche et sous les mots
	 * du panneau qu'ils ouvrent : « Modifier la distribution » quoi que le panneau propose, puisque son titre le reprend.
	 * L'écriture vient en tête, puis les gestes de la date, dans l'ordre de la roue du contrat (`ContractUi::getGear()`),
	 * où ce qui détruit vient en dernier.
	 */
	protected static function getRecordDiscs(Distribution $eDistribution): string {

		$h = '';

		if($eDistribution['eCampaign']->notEmpty()) {
			$h .= CampaignUi::getDisc($eDistribution['eCampaign'], s("Écrire aux adhérents de permanence"), s("Aucun adhérent de permanence ne peut recevoir d'e-mail."));
		}

		if($eDistribution->assertUpdate()) {
			$h .= \main\DesignUi::getDiscLink(s("Modifier la distribution"), 'pencil', ['href' => self::urlUpdate($eDistribution)]);
		}

		if($eDistribution->assertRestore() and $eDistribution->acceptContractsOpen()) {
			$h .= \main\DesignUi::getDiscLink(s("Rétablir"), 'arrow-counterclockwise', ['data-ajax' => '/amap/distribution:doRestoreCollection', 'post-ids' => $eDistribution['id']]);
		}

		// Reporter une livraison n'a de sens que pour une date à venir où un adhérent est engagé : le
		// panneau relit la règle de chaque livraison (`DistributionHolder::acceptCancel()`).
		if(
			$eDistribution->assertCancel() and
			$eDistribution->acceptContractsOpen() and
			$eDistribution['subscriptionsEngaged'] > 0 and
			$eDistribution['shopDate']['deliveryDate'] >= \Clock::date()
		) {
			$h .= \main\DesignUi::getDiscLink(s("Reporter une livraison"), 'arrow-left-right', ['href' => '/amap/distribution:postpone?id='.$eDistribution['id']]);
		}

		if($eDistribution->assertCancel() and $eDistribution->acceptContractsOpen()) {
			$h .= \main\DesignUi::getDiscLink(s("Annuler la distribution"), 'calendar-x', self::getCancelAttributes($eDistribution));
		}

		if($h === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	/**
	 * Le geste qui annule une seule date, pour son disque, pour son panneau et pour la roue de sa feuille.
	 * Sans souscription engagée, rien n'est déduit ni rendu, et la confirmation suffit ; sinon le panneau
	 * d'annulation nomme les paniers, propose de les reporter et de prévenir (G11-05). L'un et l'autre
	 * rechargent l'écran d'où le geste part.
	 */
	public static function getCancelLink(Distribution $eDistribution, string $label, string $class): string {
		return '<a '.attrs(self::getCancelAttributes($eDistribution) + ['class' => $class]).'>'.$label.'</a>';
	}

	protected static function getCancelAttributes(Distribution $eDistribution): array {

		$eDistribution->expects(['subscriptionsEngaged']);

		if($eDistribution['subscriptionsEngaged'] > 0) {
			return ['href' => '/amap/distribution:cancel?id='.$eDistribution['id']];
		}

		return [
			'data-ajax' => '/amap/distribution:doCancelCollection',
			'post-ids' => $eDistribution['id'],
			'data-confirm' => self::getCancelConfirm($eDistribution)
		];

	}

	/**
	 * Public depuis M1 : le calendrier publié sur le site de l'AMAP marque la date annulée comme le
	 * back-office la marque, faute de quoi les deux écritures divergeraient.
	 */
	public static function getCanceledBadge(): string {

		return '<span class="badge badge-canceled badge-dot">'.s("Annulée").'</span>';

	}

	/**
	 * L'état de la distribution prend sa teinte propre, l'écart au réglage de la saison prend celle de
	 * la section : l'orange et le rouge sont des alertes, et un créneau qui diffère n'en est pas une.
	 * Une distribution annulée ne porte que son état, n'ayant plus ni commandes ni créneau à annoncer.
	 */
	protected static function getMarks(Distribution $eDistribution): string {

		if($eDistribution['status'] === Distribution::CANCELED) {
			return ' '.self::getCanceledBadge();
		}

		$eShopDate = $eDistribution['shopDate'];

		$h = '';

		if($eShopDate->isPast()) {
			$h .= ' <span class="badge badge-delivered badge-dot">'.s("Distribuée").'</span>';
		} else if($eDistribution->isOrderOpen()) {
			$h .= ' <span class="badge badge-confirmed badge-dot">'.self::getOrderOpenLabel($eDistribution).'</span>';
		}

		if($eDistribution['isShifted']) {
			$h .= ' <span class="badge badge-info badge-dot">'.s("Jour décalé").'</span>';
		}

		$slot = self::getSlotLine($eDistribution['slotStart'], $eDistribution['slotEnd']);

		if($slot !== NULL) {
			$h .= ' <span class="badge badge-info badge-dot">'.$slot.'</span>';
		}

		return $h;

	}

	/**
	 * La fermeture que le badge annonce est la plus tardive des contrats en commande par date
	 * (`Distribution::isOrderOpen()`) : jusque-là, au moins un producteur prend encore des commandes.
	 */
	protected static function getOrderOpenLabel(Distribution $eDistribution): string {

		$ordersDeadline = $eDistribution['ordersDeadline'];

		return s("Commandes ouvertes jusqu'au {day} à {hour}", [
			'day' => \util\DateUi::textual(substr($ordersDeadline, 0, 10), $eDistribution['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH),
			'hour' => substr($ordersDeadline, 11, 5)
		]);

	}

	/**
	 * Le créneau de la date entière (`Distribution::getSlot()`) : le propre de la distribution, et à
	 * défaut celui de ses points de retrait, du premier qui ouvre au dernier qui ferme.
	 *
	 * Public depuis F3 : les trois courriels des permanences rendent la même ligne, et `\amap\MailUi`
	 * la prend ici plutôt que de la recopier, faute de quoi les deux écritures divergeraient.
	 */
	public static function getSlotValue(Distribution $eDistribution): ?string {
		return self::getSlotLine(...$eDistribution->getSlot());
	}

	/**
	 * Le créneau de la date, quand tous ses points le partagent. Des points à des heures différentes
	 * portent chacun la leur sur leur ligne (`getPointsLines()`), et l'amplitude écrite au-dessus dirait
	 * à celui de la halle qu'on l'attend à l'heure où ouvre la cour.
	 */
	public static function getSlotSharedValue(Distribution $eDistribution): ?string {
		return $eDistribution->hasSlotShared() ? self::getSlotValue($eDistribution) : NULL;
	}

	/** Le créneau d'un point de retrait à cette date, celui de l'adhérent qui y retire son panier. */
	public static function getPointSlotValue(Distribution $eDistribution, \shop\Point $ePoint): ?string {
		return self::getSlotLine(...$eDistribution->getPointSlot($ePoint));
	}

	public static function getSlotFigure(Distribution $eDistribution): string {

		$slot = self::getSlotValue($eDistribution);

		if($slot === NULL) {
			return '';
		}

		return \main\DesignUi::getDeckFigure(s("Créneau"), $slot);

	}

	public static function getSlotLine(?string $slotStart, ?string $slotEnd): ?string {

		if($slotStart === NULL) {
			return NULL;
		}

		return s("de {start} à {end}", [
			'start' => substr($slotStart, 0, 5),
			'end' => substr($slotEnd, 0, 5)
		]);

	}

	/** Ce que les routes groupées accepteront de cette distribution, dit à la case qui la porte. */
	protected static function getBatchAccepted(Distribution $eDistribution): array {

		$batch = [];

		if($eDistribution->assertUpdate()) {
			$batch[] = 'accept-slot';
		}

		if($eDistribution->assertCancel() and $eDistribution->acceptContractsOpen()) {
			$batch[] = 'accept-cancel';
		}

		if($eDistribution->assertRestore() and $eDistribution->acceptContractsOpen()) {
			$batch[] = 'accept-restore';
		}

		return $batch;

	}

	protected static function getBatchCheckbox(Distribution $eDistribution, array $batch): string {

		return new \util\FormUi()->inputCheckbox('batch[]', $eDistribution['id'], [
			'oninput' => 'AmapDistribution.changeSelection()',
			'data-batch' => implode(' ', $batch)
		]);

	}

	/**
	 * La confirmation d'une annulation sans panneau, faute de souscription engagée : elle dit qui reçoit
	 * tout de même un e-mail, les inscrits des permanences retirées (`DutyLib::notifyCanceled()`).
	 */
	public static function getCancelConfirm(Distribution $eDistribution): string {

		$eDistribution->expects(['dutiesWithdrawn']);

		$notified = $eDistribution['dutiesWithdrawn']['notified'];

		$h = s("Annuler cette distribution ?");

		if($notified > 0) {
			$h .= ' '.p("La personne inscrite à ses permanences sera prévenue par e-mail.", "Les {value} personnes inscrites à ses permanences seront prévenues par e-mail.", $notified);
		}

		return $h;

	}

	public function getBatch(): string {

		$count = fn(string $test) => ' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => $test, 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']);

		$menu = '<a data-ajax="/amap/distribution:updateSlotCollection" data-ajax-method="get" data-batch-test="accept-slot" data-batch-contains="get" data-batch-not-contains="hide" class="batch-item">';
			$menu .= \Asset::icon('clock');
			$menu .= '<span>'.s("Modifier le créneau").$count('accept-slot').'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax="/amap/distribution:doRestoreCollection" data-batch-test="accept-restore" data-batch-contains="post" data-batch-not-contains="hide" class="batch-item">';
			$menu .= \Asset::icon('arrow-counterclockwise');
			$menu .= '<span>'.s("Rétablir").$count('accept-restore').'</span>';
		$menu .= '</a>';

		$danger = '<a data-ajax="/amap/distribution:cancelCollection" data-ajax-method="get" data-batch-test="accept-cancel" data-batch-contains="get" data-batch-not-contains="hide" class="batch-item">';
			$danger .= \Asset::icon('x-circle');
			$danger .= '<span>'.s("Annuler").$count('accept-cancel').'</span>';
		$danger .= '</a>';

		return \util\BatchUi::group('batch-distribution', $menu, $danger, title: s("Pour les distributions sélectionnées"), hide: 'AmapDistribution.hideSelection()');

	}

	/**
	 * « Poser les dates » : où et quand les paniers seront retirés, quand les commandes ferment, la
	 * période, puis les cases du calendrier de la boutique, rendues par le socle. Ces trois faits se
	 * rappellent ici parce que ce sont eux qui commandent les dates proposées et celles que le socle
	 * désactive ; ils ne se saisissent pas, une valeur figée étant du texte et non un champ verrouillé.
	 *
	 * La période part du lendemain de la dernière date posée, sur 52 semaines, et reste libre
	 * (décidé le 2026-11-21) : refaire le geste prolonge. Les dates se posent avant que les producteurs
	 * arrivent, sans catalogue, et les contrats s'y adossent ensuite ; aucun producteur ne tient d'office
	 * une date neuve, d'où la case qui les prévient de venir choisir les leurs.
	 *
	 * Les trois faits sont acquis quand on arrive ici : la route ne sert ce panneau que si
	 * `DistributionLib::getCollectionMissing()` ne rend rien, et l'écran ne le propose pas avant.
	 */
	public function createCollection(\structure\Structure $eStructure, array $calendar, int $weekday, \shop\Point $ePointDefault, Configuration $eConfiguration, int $producers): \Panel {

		$form = self::getCollectionFormUi();

		// Au pied, collé en bas : une liste de 52 dates sépare sinon la période du bouton
		// (décidé le 2026-11-21).
		return new \Panel(
			id: 'panel-distribution-create',
			title: s("Poser les dates"),
			dialogOpen: $form->openAjax('/amap/distribution:doCreateCollection', ['id' => 'amap-distribution-create', 'class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: self::getCollectionBody($form, $eStructure, $calendar, $weekday, $ePointDefault, $eConfiguration, $eConfiguration->acceptUpdateWindow(), $producers, pointLink: TRUE),
			footer: self::getCollectionSubmit($form, $calendar)
		);

	}

	/**
	 * « Poser les dates » dans l'étape de la mise en route : les mêmes champs, envoyés à la même route,
	 * qui ramène au tableau de bord (`origin`). L'étape suit celle du lieu, qui vient de poser le point :
	 * le chemin vers les points de retrait n'y a pas sa place.
	 *
	 * Le tableau de bord ne passe que des scalaires (`amap\StartLib::getByAmap()`) : le point et la
	 * fenêtre de commande se rebâtissent ici des seules valeurs que les rangées lisent.
	 */
	public function getCollectionForm(\structure\Structure $eStructure, array $calendar, int $weekday, string $point, int $orderEndWeekday, int $orderEndDays, string $orderEndTime, bool $window, int $producers): string {

		$ePointDefault = new \shop\Point([
			'name' => $point
		]);

		$eConfiguration = new Configuration([
			'orderEndWeekday' => $orderEndWeekday,
			'orderEndDays' => $orderEndDays,
			'orderEndTime' => $orderEndTime
		]);

		$form = self::getCollectionFormUi();

		$h = $form->openAjax('/amap/distribution:doCreateCollection', ['id' => 'amap-distribution-create']);
			$h .= $form->hidden('origin', 'dashboard');
			$h .= self::getCollectionBody($form, $eStructure, $calendar, $weekday, $ePointDefault, $eConfiguration, $window, $producers, pointLink: FALSE);
			$h .= '<div class="flex-buttons">'.self::getCollectionSubmit($form, $calendar).'</div>';
		$h .= $form->close();

		return $h;

	}

	protected static function getCollectionFormUi(): \util\FormUi {

		return new \util\FormUi([
			'columnBreak' => 'md',
			'firstColumnSize' => 25
		]);

	}

	protected static function getCollectionBody(\util\FormUi $form, \structure\Structure $eStructure, array $calendar, int $weekday, \shop\Point $ePointDefault, Configuration $eConfiguration, bool $window, int $producers, bool $pointLink): string {

		$h = $form->hidden('amap', $eStructure);

		$h .= self::getCollectionFacts($form, $eStructure, $weekday, $ePointDefault, $eConfiguration, $window, $pointLink);

		// Sous la période et avant la liste : le bouton est au pied, et la case, cochée d'avance, doit
		// paraître avant qu'il parte (décidé le 2026-11-21).
		$notify = ($producers > 0)
			? $form->group(content: $form->checkbox('notify', 1, [
				'checked' => TRUE,
				'callbackLabel' => fn(string $input) => $input.' '.s("Prévenir les producteurs")
			]))
			: '';

		$rhythm = $form->dynamicField(new Producer(['datesFrequency' => $calendar['frequency']]), 'datesFrequency');

		$h .= self::getCollectionPeriod($form, $calendar, $notify, checkAll: TRUE, rhythm: $rhythm);

		return $h;

	}

	/**
	 * Sans date cochée, le bouton ne propose pas d'en créer zéro : il se grise sous un libellé sans
	 * nombre, que le script reprend (`AmapDistribution.setCount()`).
	 */
	protected static function getCollectionSubmit(\util\FormUi $form, array $calendar): string {

		$checked = count($calendar['datesChecked']);

		return $form->submit(
			($checked === 0) ? s("Créer les distributions") : p("Créer {value} distribution", "Créer {value} distributions", $checked),
			[
				'disabled' => ($checked === 0) ? TRUE : NULL,
				'data-label-none' => s("Créer les distributions"),
				'data-label-singular' => s("Créer {value} distribution", ['value' => '{value}']),
				'data-label-plural' => s("Créer {value} distributions", ['value' => '{value}'])
			]
		);

	}

	/**
	 * « Modifier les dates » : le même calendrier, d'aujourd'hui à la dernière date posée, deux ans au plus,
	 * où chaque distribution à venir est une case. Un jour libre se coche pour poser une date, une distribution
	 * se décoche pour être annulée, une distribution annulée se coche pour être rétablie
	 * (`DistributionLib::getUpdateCalendar()`). L'annulation passe ensuite par son panneau, qui demande
	 * quoi faire des paniers.
	 */
	public function updateDates(\structure\Structure $eStructure, array $calendar, int $weekday, \shop\Point $ePointDefault, Configuration $eConfiguration): \Panel {

		$form = new \util\FormUi([
			'columnBreak' => 'md',
			'firstColumnSize' => 25
		]);

		$h = $form->hidden('amap', $eStructure);

		$h .= self::getCollectionFacts($form, $eStructure, $weekday, $ePointDefault, $eConfiguration, $eConfiguration->acceptUpdateWindow());
		// Changer la période ou le jour redessine les cases sans toucher aux distributions posées : l'aide
		// le dit sous la période (décidé le 2026-11-22).
		$h .= self::getCollectionPeriod($form, $calendar, help: s("Changer la période ou le jour ne déplace aucune date posée."));

		// Au pied, comme « Poser les dates » : sur un an de dates, le bouton tombait à 1 248 px d'une
		// fenêtre de 737 au téléphone (mesuré le 2026-11-21 sur une AMAP de 52 dates).
		return new \Panel(
			id: 'panel-distribution-update',
			title: s("Modifier les dates"),
			dialogOpen: $form->openAjax('/amap/distribution:doUpdateDates', ['id' => 'amap-distribution-update', 'class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Enregistrer"))
		);

	}

	/**
	 * Le point, le jour et, sur une AMAP qui règle sa fenêtre de commande (`$window`,
	 * `Configuration::acceptUpdateWindow()`), la fermeture des commandes que reçoit chaque date neuve.
	 */
	protected static function getCollectionFacts(\util\FormUi $form, \structure\Structure $eStructure, int $weekday, \shop\Point $ePointDefault, Configuration $eConfiguration, bool $window, bool $pointLink = TRUE): string {

		$h = $form->group(s("Point de retrait"), self::getCollectionPoint($eStructure, $ePointDefault, $pointLink));
		$h .= $form->group(s("Jour"), self::getCollectionDay($eStructure, $weekday));

		if($window) {
			$h .= $form->group(ConfigurationUi::p('orderEndDays')->label, self::getCollectionOrderEnd($eStructure, $eConfiguration));
		}

		return $h;

	}

	/**
	 * La période, avec son aide (`$help`), puis ce qui doit se lire avant la liste (`$afterPeriod`), puis
	 * les cases du calendrier que le script redemande quand la période change. Un rythme (`$rhythm`)
	 * coiffe les cases dans un même groupe, comme dans « Choisir les dates », dont il reprend le champ.
	 *
	 * « Tout cocher / Tout décocher » (`$checkAll`) sert à poser les dates, pas à les modifier : dans
	 * « Modifier les dates », chaque distribution à venir décochée part à l'annulation, et l'annulation
	 * en nombre passe par la sélection de la liste.
	 */
	protected static function getCollectionPeriod(\util\FormUi $form, array $calendar, string $afterPeriod = '', bool $checkAll = FALSE, ?string $help = NULL, ?string $rhythm = NULL): string {

		$period = '<div class="input-group">';
			$period .= $form->addon(s("Du"));
			$period .= $form->date('periodStart', $calendar['periodStart']);
			$period .= $form->addon(s("au"));
			$period .= $form->date('periodEnd', $calendar['periodEnd']);
		$period .= '</div>';

		if($help !== NULL) {
			$period .= '<p class="util-annotation">'.$help.'</p>';
		}

		$h = $form->group(s("Période").$form->asterisk(), $period, ['data-wrapper' => 'periodStart periodEnd']);

		$h .= $afterPeriod;

		$dates = '<div id="amap-distribution-calendar" data-wrapper="dates">'.new \shop\DateUi()->getCollectionCalendar($calendar, $checkAll, amap: TRUE).'</div>';

		if($rhythm === NULL) {
			$h .= $form->group(s("Distributions"), $dates);
		} else {
			$h .= $form->group(s("Rythme"), $rhythm.$dates, ['data-wrapper' => 'datesFrequency']);
		}

		return $h;

	}

	/**
	 * Le point de retrait que chaque date neuve reçoit, le point par défaut, et le chemin vers l'écran
	 * qui le change. La ligne jumelle de celle du jour, dans l'ordre de la mise en route : où avant
	 * quand.
	 */
	protected static function getCollectionPoint(\structure\Structure $eStructure, \shop\Point $ePointDefault, bool $pointLink): string {

		$h = '<b>'.encode($ePointDefault['name']).'</b>';

		if($pointLink) {
			$h .= ' <span class="util-annotation"><a href="/shop/point:manage?structure='.$eStructure['id'].'">'.s("Gérer les points de retrait").'</a></span>';
		}

		return $h;

	}

	/**
	 * Le point de retrait par défaut, en tête de l'écran des distributions : c'est celui que reçoit
	 * chaque date neuve (décidé le 2026-11-20), et l'écran le dit avant que la saison soit posée.
	 * Rien sur une AMAP sans point, dont le bloc d'appel demande d'abord d'en créer un.
	 */
	public function getPointDefault(\structure\Structure $eStructure, \shop\Point $ePointDefault): string {

		if($ePointDefault->empty()) {
			return '';
		}

		$address = self::getPointAddress($ePointDefault);

		$value = encode($ePointDefault['name']);

		if($address !== NULL) {
			$value .= '<div class="util-annotation">'.$address.'</div>';
		}

		$value .= '<div class="util-annotation"><a href="/shop/point:manage?structure='.$eStructure['id'].'">'.s("Gérer les points de retrait").'</a></div>';

		$h = '<dl class="util-presentation util-presentation-1 mb-2">';
			$h .= '<div class="util-presentation-row"><dt>'.s("Point de retrait par défaut").'</dt><dd>'.$value.'</dd></div>';
		$h .= '</dl>';

		return $h;

	}

	/**
	 * Le jour réglé, et le chemin vers le calendrier qui le change : une valeur figée est du texte, et le
	 * geste qui la reprend est une annotation, non un bouton.
	 */
	protected static function getCollectionDay(\structure\Structure $eStructure, int $weekday): string {

		$h = '<b>'.s("Le {value}", mb_strtolower(\util\DateUi::getDayName($weekday))).'</b> ';
		$h .= '<span class="util-annotation"><a href="'.ConfigurationUi::urlUpdate($eStructure).'">'.s("Modifier dans le calendrier").'</a></span>';

		return $h;

	}

	/**
	 * La fermeture des commandes, dans les mots de l'écran des réglages (`ConfigurationUi::getWindowField()`) :
	 * le panneau relit à l'utilisateur la ligne qu'il y a écrite, ce qui dit d'où elle vient sans avoir
	 * à l'énoncer. Seul le nombre diffère, écrit ici dans la phrase et accordé (« 1 jour avant »), quand
	 * les réglages le posent dans un champ devant elle. Le rang a sa propre sortie, vers le panneau
	 * « La prise des commandes » que la rangée du même nom ouvre dans Paramètres, le calendrier ne
	 * réglant que le jour. Le lien n'a pas de garde à lui, comme celui du jour : le panneau demande
	 * d'administrer l'AMAP, comme les trois écrans qui posent ce rang, et la boutique allumée, sans
	 * laquelle le rang n'existe pas.
	 *
	 * ⚠️ `font-weight: bolder` est relatif, et le nom du jour compte donc une graisse de plus que la ligne
	 * qui le porte : `getWindowLabel()` est partagé avec l'écran des réglages et pose lui-même un `<b>`
	 * autour de lui, que le rang réemploie tel quel au lieu de le nettoyer, pour que la ligne soit la
	 * même des deux côtés. Ce `<b>` est redondant sous celui du rang, mais le retirer porterait sur
	 * `getWindowLabel()`, donc sur les deux écrans, et non sur cette méthode.
	 */
	protected static function getCollectionOrderEnd(\structure\Structure $eStructure, Configuration $eConfiguration): string {

		$label = ConfigurationUi::getWindowLabel(lcfirst(\util\DateUi::getDayName($eConfiguration['orderEndWeekday'])), $eConfiguration['orderEndDays']);

		$h = '<b>'.$label.' '.substr($eConfiguration['orderEndTime'], 0, 5).'</b> ';
		$h .= '<span class="util-annotation"><a href="'.ConfigurationUi::urlWindow($eStructure).'">'.s("Modifier la prise des commandes").'</a></span>';

		return $h;

	}

	/**
	 * Le créneau d'une sélection : le même panneau que celui d'une distribution, sans son jour.
	 * `$pointsSeveral` dit qu'une des dates choisies a plusieurs points de retrait.
	 */
	public function updateSlotCollection(\Collection $cDistribution, bool $pointsSeveral): \Panel {

		$form = new \util\FormUi();

		$eDistribution = new Distribution([
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$h = $form->openAjax('/amap/distribution:doUpdateSlotCollection');

			foreach($cDistribution as $eDistributionSelected) {
				$h .= $form->hidden('ids[]', $eDistributionSelected);
			}

			$h .= $form->dynamicGroup($eDistribution, 'slotStart', function(\PropertyDescriber $d) use($pointsSeveral) {

				if($pointsSeveral) {
					$d->labelAfter = \util\FormUi::info(s("Il remplace celui de chacun des points de retrait de ces dates."));
				}

			});

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-distribution-slot-collection',
			title: p("Le créneau de {value} distribution", "Le créneau de {value} distributions", $cDistribution->count()),
			body: $h
		);

	}

	/**
	 * L'annulation d'une sélection de plusieurs dates (G11-05), une seule date ouvrant le sien : le
	 * corps commun de l'annulation (`getCancelForm()`), dont chaque panier perdu dit la date qui le
	 * retire, et le choix de prévenir adhérents et producteurs, comme au déplacement. Comme le panneau
	 * d'une date, il dit qu'aucun adhérent n'est engagé quand aucun panier n'est perdu ni reporté, et
	 * les permanences retirées, une ligne par date qui en a.
	 */
	public function cancelCollection(\Collection $cDistribution, \Collection $cSubscriptionDistributionDeducted, float $amountDeducted, \Collection $cSubscriptionDistributionFollowing, \Collection $cCustomerNotified, \Collection $cProducerNotified, \Collection $cCustomerUnreachable, ?string $origin, bool $help = FALSE): \Panel {

		$cDistribution->expects(['withYear', 'shopDate' => ['deliveryDate'], 'dutiesWithdrawn']);

		$distributions = $cDistribution->count();

		$form = self::getCancelFormUi($cProducerNotified);

		$head = '';

		foreach($cDistribution as $eDistribution) {
			$head .= $form->hidden('ids[]', $eDistribution);
		}

		if($origin !== NULL) {
			$head .= $form->hidden('origin', $origin);
		}

		if($cSubscriptionDistributionDeducted->empty() and $cSubscriptionDistributionFollowing->empty()) {
			$head .= '<p>'.s("Aucun adhérent n'est engagé sur ces dates.").'</p>';
		}

		// Une ligne par date plutôt qu'un total : une personne inscrite sur deux dates reçoit un e-mail
		// pour chacune, et une somme la compterait deux fois parmi les personnes inscrites.
		$withdrawn = [];

		foreach($cDistribution as $eDistribution) {

			if($eDistribution['dutiesWithdrawn']['duties'] > 0) {
				$withdrawn[] = self::getDistributionTitle($eDistribution).'<span class="util-presentation-detail"> · '.self::getDutiesWithdrawn($eDistribution['dutiesWithdrawn']).'</span>';
			}

		}

		$notify = '';

		if($withdrawn) {
			$notify .= self::getDutiesWithdrawnPresentation(implode('<br/>', $withdrawn));
		}

		$notify .= self::getCancelNotify($form, $cCustomerNotified, $cProducerNotified, $cCustomerUnreachable);

		$h = $this->getCancelForm($form, '/amap/distribution:doCancelCollection', $head, $cSubscriptionDistributionDeducted, $amountDeducted, $cSubscriptionDistributionFollowing, $cDistribution, $notify, p("Annuler la distribution", "Annuler les distributions", $distributions));

		$days = [];

		foreach($cDistribution as $eDistribution) {
			$days[] = lcfirst(self::getDistributionTitle($eDistribution));
		}

		return new \Panel(
			id: 'panel-distribution-cancel-collection',
			title: HelpUi::getTitle(p("Annuler {value} distribution", "Annuler {value} distributions", $distributions), 'distribution-cancel', $help),
			subTitle: ucfirst(implode(', ', $days)),
			body: $h
		);

	}

	/**
	 * « Les distributions que vous livrez », sur l'écran de la structure qui livre, dans la forme de
	 * l'écran des distributions du bureau (`getDecks()`) : la fiche d'une date, la prochaine à
	 * l'ouverture, puis ses dates en un seul calendrier, à la suite, que le téléphone lit en liste. Un
	 * jour ou une ligne charge sa date dans la fiche (`heldDeck`), qui n'en tient qu'une à la fois : la
	 * prochaine seule a ses ventes lues par la page, chaque autre coûtant l'arbre de lecture de
	 * `fillSales()`. Le producteur choisit ses dates lui-même parmi celles que le bureau a posées
	 * (décidé le 2026-11-20) : « Choisir mes dates » quand il n'en tient aucune, « Modifier mes dates »
	 * à droite du titre ensuite, le même panneau que le bureau (`updateHolder()`).
	 *
	 * L'ancre est celle du bloc de la fiche vue du bureau, le même sujet à l'autre bout : elle est la
	 * cible du renvoi de la marche 2 du tunnel et du conseil qui l'accompagne. Les deux blocs ne
	 * paraissent jamais sur le même écran, donc le même identifiant les sert tous les deux.
	 *
	 * Les dates que le bureau a annulées (`$cDistributionCanceled`, G11-05) et celles où il a annulé
	 * sa livraison gardent leur jour, barrées au calendrier comme parmi les jetons, sans s'ouvrir ni
	 * compter : il n'y livre plus, mais lit qu'elle a sauté au lieu de la voir disparaître. Celui qui
	 * ne tient plus aucune date lit celles que le bureau a annulées, avant d'en choisir.
	 *
	 * `$months` vient de `DistributionLib::getHeldMonths()`. `$cDistributionAdded` porte les dates que
	 * l'AMAP a ajoutées après les siennes (`DistributionLib::getAdded()`), que le bloc
	 * sous le calendrier propose de choisir.
	 */
	public function getHeld(Producer $eProducer, Distribution $eDistributionNext, \Collection $cDistributionCanceled, array $months, \Collection $cDistributionDesignable, \Collection $cDistributionAdded): string {

		if($eDistributionNext->empty()) {

			$h = '<h3 id="'.self::getHeldBlockId($eProducer).'" class="mt-2">'.s("Les distributions que vous livrez").'</h3>';

			foreach($cDistributionCanceled as $eDistributionCanceled) {
				$h .= self::getHeldDeckCanceled($eDistributionCanceled);
			}

			return $h.self::getHeldNoDate($eProducer, $cDistributionDesignable);

		}

		$h = \main\DesignUi::getTitle(
			NULL,
			'<h3 id="'.self::getHeldBlockId($eProducer).'">'.s("Les distributions que vous livrez").'</h3>',
			$eProducer->assertUpdateDates() ? '<a href="'.self::urlUpdateHolder($eProducer).'&origin=producer" class="btn btn-outline-primary">'.\Asset::icon('calendar-check').' '.s("Modifier mes dates").'</a>' : '',
			'mt-2'
		);

		$h .= '<div id="'.self::getHeldRecordId($eProducer).'">';
			$h .= $this->getHeldDeck($eProducer, $eDistributionNext);
		$h .= '</div>';

		$h .= $this->getHeldMonths($eProducer, $months, Contract::PRODUCER);

		if($eProducer->assertUpdateDates()) {
			$h .= self::getHeldAdded($eProducer, $cDistributionAdded);
		}

		return $h;

	}

	/**
	 * Le calendrier des dates que le producteur livre, en jetons au téléphone, le même des deux côtés :
	 * sur son écran (`getHeld()`) et sur sa fiche vue du collectif (`getHeldBlock()`). Ce qui change
	 * d'un côté à l'autre tient au droit de qui le lit (`getHeldOpen()`) et au titre.
	 *
	 * Le producteur le lit sous la fiche d'une date, donc sous un titre qui compte ses dates tenues.
	 * Ce titre vaut pour les deux formes, que l'annulée ne compte pas : un second titre au téléphone
	 * recompterait les jetons, deux nombres voisins pour une même liste (décidé le 2026-10-28). Sur la
	 * fiche, le titre du bloc porte déjà ce compte, et le calendrier vient sans le sien, pour la même
	 * raison.
	 *
	 * Sous le titre, des deux côtés, une ligne dit qui a annulé quoi (`getHeldSkipped()`) : le jour
	 * barré est le même dans les deux cas, et aux deux largeurs.
	 */
	protected function getHeldMonths(Producer $eProducer, array $months, string $side): string {

		// Le jeton des dates est celui de la fiche de souscription, d'où sa feuille.
		\Asset::css('amap', 'subscription.css');

		$held = 0;
		$cDistributionSkipped = new \Collection();
		$cDistributionCanceled = new \Collection();

		foreach($months as $sheet) {
			foreach($sheet['days'] as $eDistribution) {

				if($eDistribution->empty()) {
					continue;
				}

				if($eDistribution['status'] === Distribution::CANCELED) {
					$cDistributionCanceled[] = $eDistribution;
				} else if($eDistribution['skipped']) {
					$cDistributionSkipped[] = $eDistribution;
				} else {
					$held++;
				}

			}
		}

		$h = '';

		if($side === Contract::PRODUCER) {

			$h .= '<h4 class="mt-2">'.s("Calendrier");

			if($held > 0) {
				$h .= ' '.\main\DesignUi::getCounter($held);
			}

			$h .= '</h4>';

		}

		$h .= self::getHeldSkipped($eProducer, $cDistributionSkipped, $cDistributionCanceled, $side);

		$h .= '<div class="hide-xs-down">';
			$h .= \main\DesignUi::getCalendarSheets($months, fn(int $day, Distribution $eDistribution) => self::getHeldCalendarDay($eProducer, $eDistribution, $side), spaced: TRUE);
		$h .= '</div>';

		// Au téléphone, un jour du calendrier ne fait pas la largeur d'un doigt : les dates s'y lisent en
		// jetons rangés par mois, la prochaine comprise, pour qu'on y revienne après en avoir ouvert une
		// autre.
		$h .= '<div class="hide-sm-up">';
			$h .= '<div class="util-dates amap-subscription-dates">';

				foreach($months as $sheet) {

					$tokens = '';

					foreach($sheet['days'] as $eDistribution) {

						if($eDistribution->notEmpty()) {
							$tokens .= self::getHeldToken($eProducer, $eDistribution, $side);
						}

					}

					// Un mois sans date garde sa page au calendrier, où il se lit comme un trou ; une liste
					// n'a pas de trou à montrer.
					if($tokens !== '') {
						$h .= '<div class="util-dates-month">';
							$h .= '<div class="util-label mb-1">'.mb_ucfirst(\util\DateUi::textual($sheet['month'].'-01', \util\DateUi::MONTH_YEAR)).'</div>';
							$h .= '<div class="util-dates-grid">'.$tokens.'</div>';
						$h .= '</div>';
					}

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Sous le calendrier, les distributions que l'AMAP a ajoutées après les siennes, à choisir : le
	 * panneau s'ouvre sur la première (`from`), et non sur la période de son rythme, qui ne les
	 * montrerait pas (décidé le 2026-11-21, planche saisons-navigation). Rien quand l'AMAP n'en a
	 * ajouté aucune.
	 */
	protected static function getHeldAdded(Producer $eProducer, \Collection $cDistributionAdded): string {

		if($cDistributionAdded->empty()) {
			return '';
		}

		$first = $cDistributionAdded->first()['shopDate']['deliveryDate'];

		$text = p("Choisissez si vous livrez la distribution ajoutée par l'AMAP le {first}.", "Choisissez celles que vous livrez parmi les {value} distributions ajoutées par l'AMAP, du {first} au {last}.", $cDistributionAdded->count(), [
			'first' => lcfirst(self::getDayTitle($first, TRUE)),
			'last' => lcfirst(self::getDayTitle($cDistributionAdded->last()['shopDate']['deliveryDate'], TRUE))
		]);

		$h = '<div class="util-block-todo mt-3">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.p("Une nouvelle distribution à choisir", "De nouvelles distributions à choisir", $cDistributionAdded->count()).'</div>';
				$h .= '<div class="util-block-info-help">'.$text.'</div>';
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.self::urlUpdateHolder($eProducer).'&origin=producer&from='.$first.'" class="btn">'.\Asset::icon('calendar-check').' '.s("Choisir mes dates").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La ligne sous le titre du calendrier du producteur, qui dit les dates où il ne livre plus et
	 * qui les a annulées : lui (`skipped`) ou l'AMAP. Le producteur la lit à la deuxième personne, le
	 * bureau sous « Les distributions qu'il livre » avec le producteur pour sujet. Rien quand aucune
	 * date à venir n'est annulée.
	 */
	protected static function getHeldSkipped(Producer $eProducer, \Collection $cDistributionSkipped, \Collection $cDistributionCanceled, string $side): string {

		$sentences = [];

		if($cDistributionSkipped->notEmpty()) {

			[$days, $last] = self::getHeldSkippedDays($cDistributionSkipped, fn(string $day) => s("le {day}", ['day' => $day]));

			$producer = encode($eProducer['producer']['name']);

			$sentences[] = match($side) {
				Contract::PRODUCER => ($days === []) ?
					s("Vous ne livrez pas {day}.", ['day' => $last]) :
					s("Vous ne livrez pas {list} ni {last}.", ['list' => implode(', ', $days), 'last' => $last]),
				Contract::AMAP => ($days === []) ?
					s("{producer} ne livre pas {day}.", ['producer' => $producer, 'day' => $last]) :
					s("{producer} ne livre pas {list} ni {last}.", ['producer' => $producer, 'list' => implode(', ', $days), 'last' => $last])
			};

		}

		if($cDistributionCanceled->notEmpty()) {

			[$days, $last] = self::getHeldSkippedDays($cDistributionCanceled, fn(string $day) => s("du {day}", ['day' => $day]));

			if($days === []) {
				$sentences[] = s("L'AMAP a annulé la distribution {day}.", ['day' => $last]);
			} else {
				$sentences[] = s("L'AMAP a annulé les distributions {list} et {last}.", ['list' => implode(', ', $days), 'last' => $last]);
			}

		}

		if($sentences === []) {
			return '';
		}

		return '<p class="util-helper">'.implode(' ', $sentences).'</p>';

	}

	/**
	 * Les jours d'une phrase de `getHeldSkipped()`, chacun précédé de son article (`$day`) : tous sauf
	 * le dernier, puis le dernier, que la phrase joint aux autres par sa conjonction.
	 */
	protected static function getHeldSkippedDays(\Collection $cDistribution, \Closure $day): array {

		$days = [];

		foreach($cDistribution as $eDistribution) {
			$days[] = $day(self::getDayInSentence($eDistribution['shopDate']['deliveryDate'], $eDistribution['withYear']));
		}

		$last = array_pop($days);

		return [$days, $last];

	}

	public static function getHeldRecordId(Producer $eProducer): string {
		return 'amap-producer-held-record-'.$eProducer['id'];
	}

	/**
	 * Le jour d'une date au calendrier du producteur : celle qu'il tient s'ouvre (`getHeldOpen()`).
	 * Celle que le bureau a annulée et celle où il a annulé sa livraison sont barrées, comme une
	 * distribution annulée au calendrier du bureau (`getCalendarDay()`), et ne s'ouvrent pas : il n'y
	 * livre plus, et une livraison annulée ne se rétablit pas, comme l'annonce le panneau
	 * d'annulation (`DistributionHolderUi`).
	 */
	protected static function getHeldCalendarDay(Producer $eProducer, Distribution $eDistribution, string $side): ?array {

		if($eDistribution->empty()) {
			return NULL;
		}

		if($eDistribution['status'] === Distribution::CANCELED or $eDistribution['skipped']) {
			return ['state' => 'skipped'];
		}

		return [
			'state' => 'held',
			'attributes' => self::getHeldOpen($eProducer, $eDistribution, $side) ?? []
		];

	}

	/**
	 * Le jeton d'une date dans la liste du téléphone, sur le modèle du jour du calendrier
	 * (`getHeldCalendarDay()`) : celle qu'il tient s'ouvre, celle que le bureau a annulée et celle où
	 * il a annulé sa livraison sont barrées et n'ouvrent rien.
	 */
	protected static function getHeldToken(Producer $eProducer, Distribution $eDistribution, string $side): string {

		$time = strtotime($eDistribution['shopDate']['deliveryDate']);
		$label = \main\DesignUi::getDateLabel((int)date('N', $time), (int)date('j', $time));

		if($eDistribution['status'] === Distribution::CANCELED or $eDistribution['skipped']) {
			return '<span class="util-date util-date-skipped">'.$label.'</span>';
		}

		$open = self::getHeldOpen($eProducer, $eDistribution, $side);

		if($open === NULL) {
			return '<span class="util-date">'.$label.'</span>';
		}

		return '<a '.attrs($open).' class="util-date">'.$label.'</a>';

	}

	/**
	 * Ce qu'ouvre une date tenue, selon qui lit le calendrier. Le producteur la charge dans la fiche
	 * d'une date de son écran (`heldDeck`, une route de sa structure). Le collectif n'a pas cette
	 * route : le bureau ouvre la feuille de la distribution (`getSheetOpen()`).
	 */
	protected static function getHeldOpen(Producer $eProducer, Distribution $eDistribution, string $side): ?array {

		return match($side) {
			Contract::PRODUCER => ['data-ajax' => self::urlHeldDeck($eProducer, $eDistribution), 'data-ajax-method' => 'get'],
			Contract::AMAP => self::getSheetOpen($eProducer, $eDistribution)
		};

	}

	/**
	 * Le lien d'une date vers sa feuille côté collectif, sous le droit que pose sa page
	 * (`page/sheet.p.php`, `canManage()` sur l'AMAP) : un référent qui n'est pas du bureau lit la date
	 * sans l'ouvrir, et reçoit `NULL`.
	 */
	public static function getSheetOpen(Producer $eProducer, Distribution $eDistribution): ?array {
		return $eProducer['amap']->canManage() ? ['href' => SheetUi::url($eDistribution)] : NULL;
	}

	/**
	 * Le producteur qui ne tient aucune date, sous le titre des distributions tenues : il choisit les
	 * siennes parmi les distributions actives à venir de l'AMAP (`$cDistributionDesignable`,
	 * `DistributionLib::getUpcomingByAmap()`), et rien ne lui est proposé tant que le bureau n'en a pas
	 * posé. Avant ses dates, aucun contrat ne s'ouvre : il porte sur elles (décidé le 2026-11-20).
	 */
	public static function getHeldNoDate(Producer $eProducer, \Collection $cDistributionDesignable): string {

		if($cDistributionDesignable->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune distribution à venir"), ($eProducer->acceptUpdate() and $eProducer->canUpdateDates()) ? s("Vous choisirez les vôtres quand l'AMAP en aura posé.") : '');
		}

		$count = $cDistributionDesignable->count();

		$values = [
			'first' => lcfirst(self::getDayTitle($cDistributionDesignable->first()['shopDate']['deliveryDate'], TRUE)),
			'last' => lcfirst(self::getDayTitle($cDistributionDesignable->last()['shopDate']['deliveryDate'], TRUE))
		];

		// Un rattachement retiré par l'AMAP reste à l'écran tant qu'il doit des paniers ou attend un
		// règlement (`ProducerLib::getByProducer()`) : plus personne n'y choisit de dates.
		if($eProducer->acceptUpdate() === FALSE) {
			return \main\DesignUi::getBlockEmpty(s("Vous ne livrez aucune des distributions à venir"));
		}

		// Seul qui gère la structure choisit ses dates : un vendeur lit ce qui reste à choisir, sans geste.
		if($eProducer->assertUpdateDates() === FALSE) {
			return \main\DesignUi::getBlockEmpty(s("Vous ne livrez aucune des distributions à venir"), p("Qui gère la structure choisit s'il livre la distribution de l'AMAP du {first}.", "Qui gère la structure les choisit parmi les {value} distributions de l'AMAP, du {first} au {last}.", $count, $values));
		}

		$text = p("Choisissez si vous livrez la distribution de l'AMAP du {first}.", "Choisissez celles que vous livrez parmi les {value} distributions de l'AMAP, du {first} au {last}.", $count, $values);

		$button = '<a href="'.self::urlUpdateHolder($eProducer).'&origin=producer" class="btn btn-primary">'.\Asset::icon('calendar-check').' '.s("Choisir mes dates").'</a>';

		return \main\DesignUi::getBlockEmpty(s("Vous ne livrez aucune des distributions à venir"), $text, $button, cta: TRUE);

	}

	/**
	 * La fiche d'une date qu'il tient : la prochaine à l'ouverture de l'écran, une autre quand il
	 * l'ouvre au calendrier (`getHeld()`). Elle se dessine comme sa sœur côté bureau, la distribution du
	 * moment (`getRecordNext()`) : la date en tête, une information par branche.
	 *
	 * Un seul geste plein, celui que l'état de la date appelle (`getHeldDeckNext()`), et la feuille en
	 * contour quand ce n'est pas elle : le producteur lit d'abord ce qui se fait d'abord. Quand des
	 * ventes attendent son geste (`isHeldDeckSalesDue()`), ce plein passe sur la rangée Ventes, qui le
	 * porte au bout de sa ligne teintée : la tête garde ses gestes en contour, la fiche un seul plein.
	 *
	 * `$eContract` borne la fiche à un contrat, celle de l'onglet Distributions de ce contrat
	 * (`DistributionHolderLib::getHeldDeck()`) : les gestes de la fiche le gardent, pour que le panneau
	 * qu'ils ouvrent et la fiche qu'ils redessinent restent bornés au même contrat.
	 */
	public function getHeldDeck(Producer $eProducer, Distribution $eDistribution, Contract $eContract = new Contract()): string {

		$next = self::getHeldDeckNext($eDistribution);
		$due = self::isHeldDeckSalesDue($eDistribution);
		$moved = self::getMovedBadge($eDistribution);

		$record = '<div class="util-record-main">';

			$record .= '<div class="util-record-head">';
				$record .= \util\DateUi::calendar($eDistribution['shopDate']['deliveryDate']);
				$record .= '<div class="util-record-identity">';
					$record .= '<h3 class="util-record-title"><a href="'.SheetUi::url($eDistribution, $eProducer).'">'.self::getDistributionTitle($eDistribution).'</a>'.($moved === '' ? '' : ' '.$moved).'</h3>';
					foreach(self::getPointsLines($eDistribution) as $line) {
						$record .= '<div class="util-record-context">'.$line.'</div>';
					}
				$record .= '</div>';
			$record .= '</div>';

			$record .= '<div class="util-record-actions">';

				$record .= match($next) {
					'content' => self::getContentHeadLink($eProducer, $eDistribution, $eContract, $due ? 'btn-outline-primary' : 'btn-primary'),
					'sales' => $due ? '' : self::getCreateSalesLink($eProducer, $eDistribution, $eContract, 'btn-primary'),
					'sheet' => self::getSheetLink($eProducer, $eDistribution, s("Feuille de distribution"), 'btn-primary')
				};

				if($next !== 'sheet') {
					$record .= self::getSheetLink($eProducer, $eDistribution, s("Feuille"), 'btn-outline-primary');
				}

			$record .= '</div>';

		$record .= '</div>';

		$record .= '<ul class="util-record-list">'.self::getHeldDeckItems($eProducer, $eDistribution, $eContract, $next).'</ul>';

		return '<div id="'.self::getHeldDeckId($eDistribution).'" class="util-record-side mb-4">'.\main\DesignUi::getRecord($record).self::getHeldDeckDiscs($eProducer, $eDistribution).'</div>';

	}

	/**
	 * Le geste que l'état de la date appelle, le seul en plein sur la fiche : le contenu des paniers
	 * tant qu'il reste à annoncer, puisqu'il s'écrit avant que les ventes ne se créent ; puis la
	 * création des ventes, dès qu'elle est offerte (`acceptHeldDeckSales()`) ; la feuille de
	 * distribution sinon, qui se lit jusqu'au jour de la distribution.
	 */
	protected static function getHeldDeckNext(Distribution $eDistribution): string {

		if($eDistribution['contentState'] === DistributionContent::TO_ANNOUNCE) {
			return 'content';
		} else if(self::acceptHeldDeckSales($eDistribution)) {
			return 'sales';
		} else {
			return 'sheet';
		}

	}

	/**
	 * La création des ventes s'offre sur la date ouverte à la création (`salesOpen`,
	 * `DistributionHolderLib::getSalesOpen()`), la seule que son panneau accepte, quand elle laisse des
	 * adhérents à servir et que leur date limite est passée (`Distribution::acceptCreateSales()`) : une
	 * vente créée plus tôt leur retirerait ce que l'écran leur laisse modifier. Dans l'onglet
	 * Distributions d'un contrat, ce sont les adhérents de ce contrat qui décident : la fiche ne
	 * propose le geste qu'au contrat qui attend une vente, et le geste sert alors toute la date.
	 */
	protected static function acceptHeldDeckSales(Distribution $eDistribution): bool {
		return ($eDistribution['pendingCustomers'] > 0 and $eDistribution->acceptCreateSales());
	}

	/**
	 * Des ventes à créer attendent le geste du producteur : la création est offerte, et elle fera naître
	 * au moins une vente, sur une date qui n'en a encore aucune ou à côté de celles qui existent. Une
	 * date dont les ventes existent toutes et attendent seulement le panier du contrat garde le geste
	 * dans la tête : compléter une vente ne demande pas qu'on la remarque avant le reste.
	 */
	protected static function isHeldDeckSalesDue(Distribution $eDistribution): bool {
		return (
			self::acceptHeldDeckSales($eDistribution) and
			($eDistribution['salesCount'] === 0 or $eDistribution['pendingSalesCreated'] > 0)
		);
	}

	/**
	 * Ouvretaferme créera les ventes qui restent, le jour que `salesDueAt` donne
	 * (`SaleLib::getDueAtAhead()`), et le producteur n'a rien à faire d'ici là : la phrase, l'accent de
	 * la carte et la raison de la date limite lisent ce seul prédicat, pour dire la même chose.
	 */
	protected static function isHeldDeckSalesLater(Distribution $eDistribution): bool {
		return (
			$eDistribution['pendingCustomers'] > 0 and
			$eDistribution->acceptCreateSales() === FALSE and
			$eDistribution['salesDueAt'] !== NULL
		);
	}

	/**
	 * La fiche et la carte disent que les commandes sont ouvertes, sauf sur une date déjà servie : celles
	 * des contrats en commande par date du seul producteur (`Distribution::isOrderOpen()`, posé sur sa
	 * portée par `SaleLib`), chacun à son délai, et non la fenêtre de l'AMAP. Un adhérent non servi
	 * passe l'accent à « à faire » (`getHeldDeckState()`) sans retirer la fenêtre : la rangée
	 * « Commandes », la bande et la raison de la date limite la lisent ici, pas dans l'accent.
	 */
	protected static function isHeldDeckOrderShown(Distribution $eDistribution): bool {
		return (
			$eDistribution->isOrderOpen() and
			self::getHeldDeckState($eDistribution) !== 'success'
		);
	}

	/**
	 * Les branches de la fiche, dans l'ordre où la date se prépare : le créneau, le contenu, la fenêtre
	 * de commande, les ventes, ce qu'il y a à préparer et qui d'autre livre. Un geste qui n'est pas
	 * celui de la tête se pose en contour : « Écrire le contenu » se reprend une fois le contenu écrit,
	 * au bout de sa branche, et la création des ventes s'offre aussi sous un contenu encore à annoncer.
	 * Les gestes des ventes et des non servis passent sous la phrase de leur rangée. Seules des ventes
	 * à créer (`isHeldDeckSalesDue()`) mettent leur geste en plein, sur la rangée qui attend le
	 * producteur.
	 */
	protected static function getHeldDeckItems(Producer $eProducer, Distribution $eDistribution, Contract $eContract, string $next): string {

		$h = '';

		// Des points à des heures différentes portent chacun la leur dans la tête.
		$slot = self::getSlotSharedValue($eDistribution);

		if($slot !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Créneau"), mb_ucfirst($slot));
		}

		if($eDistribution['contentState'] !== NULL) {

			// « Écrire le contenu » n'a rien à ouvrir sur une date sans formule simple, et ne se répète pas
			// quand il est déjà en tête.
			$contentLink = (
				$eDistribution['contentWritable'] === FALSE or
				($next === 'content' and self::getContentMissingComposition($eDistribution)->empty())
			) ? '' : self::getContentLink($eProducer, $eDistribution, $eContract, 'btn-sm btn-outline-primary');

			$h .= \main\DesignUi::getRecordItem(s("Contenu"), self::getContentState($eDistribution), $contentLink);

		}

		if(self::isHeldDeckOrderShown($eDistribution)) {
			$h .= \main\DesignUi::getRecordItem(s("Commandes"), self::getHeldDeckOrder($eDistribution));
		}

		$urlSales = self::urlHeldSales($eProducer, $eDistribution, $eContract);
		$sales = self::getHeldDeckSales($eDistribution, $urlSales);

		// « Voir les ventes » vient avec la première vente : avant, le montant mène au même panneau. Une
		// date dont tous les adhérents sont arrêtés par une vente close n'a pas de phrase de ventes, et
		// le lien passe sur la rangée qui les nomme, pour que le panneau reste ouvrable de la fiche.
		$see = '<a href="'.$urlSales.'" class="btn btn-sm btn-outline-primary">'.s("Voir les ventes").'</a>';

		if($sales !== '') {

			$actions = '';

			if(self::isHeldDeckSalesDue($eDistribution)) {
				$actions .= self::getCreateSalesLink($eProducer, $eDistribution, $eContract, 'btn-sm btn-primary');
			} else if($next !== 'sales' and self::acceptHeldDeckSales($eDistribution)) {
				$actions .= self::getCreateSalesLink($eProducer, $eDistribution, $eContract, 'btn-sm btn-outline-primary');
			}

			if($eDistribution['salesCount'] > 0) {
				$actions .= $see;
			}

			$class = [];

			if(self::acceptHeldDeckSales($eDistribution)) {
				$class[] = 'util-record-item-todo';
			}

			// Les gestes des ventes se lisent après la phrase qui dit ce qui reste à créer ou ce qui est créé,
			// donc sous elle, comme le dépôt d'une déclaration de TVA (`VatUi`).
			if($actions !== '') {
				$actions = '<div class="flex-buttons">'.$actions.'</div>';
				$class[] = 'util-record-item-action-below';
			}

			$h .= \main\DesignUi::getRecordItem(s("Ventes"), $sales, $actions, implode(' ', $class));

		}

		// Une vente close est le seul cas où le producteur doit agir hors de la fiche : la rangée prend la
		// teinte de ce qui reste à faire, sans geste, celui qu'on y proposerait étant celui que la vente
		// refuse (`getSaleRefusal()`).
		if($eDistribution['lockedCustomers'] > 0) {
			$h .= \main\DesignUi::getRecordItem(
				p("Non servi", "Non servis", $eDistribution['lockedCustomers']),
				self::getHeldDeckLocked($eDistribution),
				($sales === '') ? '<div class="flex-buttons">'.$see.'</div>' : '',
				($sales === '') ? 'util-record-item-todo util-record-item-action-below' : 'util-record-item-todo'
			);
		}

		$h .= \main\DesignUi::getRecordItem(s("À préparer"), self::getHeldDeckPreparation($eDistribution));

		// La branche dit « Avec vous » et non « Livrée par » : lui-même en est retiré, ce qu'il a besoin
		// de savoir avant de charger, c'est qui d'autre sera au point de retrait.
		$producers = self::getHolderStructures($eDistribution['cDistributionHolder'], $eProducer);

		if($producers !== []) {
			$h .= \main\DesignUi::getRecordItem(s("Avec vous"), ProducerUi::getVignettes($producers));
		}

		return $h;

	}

	/**
	 * L'état du contenu des paniers, et le jour où les adhérents le lisent tant qu'il est à venir,
	 * puisque c'est lui qui borne ce que le producteur a encore le temps d'écrire. L'état et le jour
	 * viennent de la page (`DistributionContentLib::fillByProducer()`).
	 */
	protected static function getContentState(Distribution $eDistribution): string {

		$h = match($eDistribution['contentState']) {
			DistributionContent::TO_ANNOUNCE => s("À annoncer"),
			DistributionContent::WRITTEN => s("Écrit"),
			DistributionContent::ANNOUNCED => s("Annoncé")
		};

		if($eDistribution['contentReadFrom'] !== NULL) {
			$h = s("{state}, visible par les adhérents à partir du {day}", [
				'state' => $h,
				'day' => lcfirst(self::getDayTitle($eDistribution['contentReadFrom'], $eDistribution['withYear']))
			]);
		}

		$cContractProductWithoutComposition = $eDistribution['cContractProductWithoutComposition'];

		if($cContractProductWithoutComposition->notEmpty()) {

			$day = \util\DateUi::textual($eDistribution['shopDate']['deliveryDate'], $eDistribution['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH);

			$h .= '<div class="util-annotation">'.($cContractProductWithoutComposition->count() === 1
				? s("{product} n'a pas de composition au {day}", ['product' => encode($cContractProductWithoutComposition->first()['product']['name']), 'day' => $day])
				: s("{value} produits n'ont pas de composition au {day}", ['value' => $cContractProductWithoutComposition->count(), 'day' => $day])
			).'</div>';

		}

		return $h;

	}

	/**
	 * La fin des commandes de ce producteur sur cette date, la plus tardive de ses contrats en commande
	 * par date (`ordersDeadline`), tant qu'elles sont ouvertes. La branche s'intitule déjà
	 * « Commandes » : la valeur ne redit ni le mot ni l'ouverture, que `getOrderOpenLabel()` et
	 * `getOrderWindow()` portent parce qu'elles se lisent seules. Le jour s'écrit comme dans
	 * `getOrderWindow()`, avec l'année quand elle n'est pas celle en cours.
	 */
	protected static function getHeldDeckOrder(Distribution $eDistribution): string {

		$ordersDeadline = $eDistribution['ordersDeadline'];

		return s("Ouvertes jusqu'au {day} à {hour}", [
			'day' => self::getDayInSentence($ordersDeadline, $eDistribution['withYear']),
			'hour' => substr($ordersDeadline, 11, 5)
		]);

	}

	/**
	 * Les ventes de la date dans les mots de la bande de la liste des AMAP (`getSalesMembers()`),
	 * celles du seul contrat dans son onglet Distributions (`SaleLib::fillSales()`) : la phrase, puis
	 * chaque précision sous elle. `$url` ouvre le panneau des ventes depuis le montant, tant qu'aucune
	 * vente n'existe pour porter « Voir les ventes ».
	 *
	 * Sur la date ouverte dont la date limite des adhérents n'est pas passée, Ouvretaferme créera les
	 * ventes une fois cette limite franchie, et la branche dit laquelle dans les mots du refus que le
	 * geste rendrait (`getSalesDeadlineReason()`), sauf quand cette limite est la fermeture même que la
	 * branche Commandes écrit juste au-dessus : un délai de commande du contrat l'avance, et elle se
	 * dit alors.
	 */
	protected static function getHeldDeckSales(Distribution $eDistribution, string $url): string {

		[$sentence, $annotations] = self::getSalesMembers($eDistribution, $url);

		if($sentence === '') {
			return '';
		}

		$closingShown = (
			self::isHeldDeckOrderShown($eDistribution) and
			$eDistribution['salesDeadline'] === $eDistribution['ordersDeadline']
		);

		if(
			$closingShown === FALSE and
			$eDistribution['salesOpen'] and
			self::isHeldDeckSalesLater($eDistribution)
		) {
			// Sous « Créées automatiquement », qu'elle explique.
			array_splice($annotations, 1, 0, [self::getSalesDeadlineReason($eDistribution)]);
		}

		$h = $sentence;

		foreach($annotations as $annotation) {
			$h .= '<div class="util-annotation">'.$annotation.'</div>';
		}

		return $h;

	}

	/**
	 * Ce que le producteur prépare de chaque produit sur la date, tous adhérents réunis.
	 */
	protected static function getHeldDeckPreparation(Distribution $eDistribution): string {

		if($eDistribution['cProduct']->empty()) {
			return '<span class="util-empty">'.s("Aucun adhérent sur cette date").'</span>';
		}

		$h = '';

		foreach($eDistribution['cProduct'] as $eProduct) {
			$h .= '<div>'.self::getProductNumber($eProduct).'</div>';
		}

		return $h;

	}

	/**
	 * Un produit et ce qu'il y a à en préparer, écrits d'une seule façon dans la branche À préparer et
	 * en titre de groupe du panneau des ventes, qui disent le même nombre. Il se formate comme la
	 * colonne « Quantité » du tableau des ventes, une quantité pouvant porter deux décimales.
	 */
	protected static function getProductNumber(\product\Product $eProduct): string {
		return self::getProductName($eProduct).' <span class="color-muted">· '.\util\TextUi::number($eProduct['numberDistribution'], NULL).'</span>';
	}

	/**
	 * Le nom d'un produit, précédé de sa vignette quand il a une image : sans image, `getVignette()`
	 * rend un disque gris qui n'en dit rien.
	 */
	protected static function getProductName(\product\Product $eProduct): string {

		$h = ($eProduct['vignette'] === NULL) ? '' : \product\ProductUi::getVignette($eProduct, '1.5rem', public: TRUE).' ';
		$h .= encode($eProduct['name']);

		return $h;

	}

	/**
	 * Le geste de tête d'une date au contenu à annoncer : « Ajouter la composition » quand il ne
	 * manque que la composition d'un seul produit, qui mène à l'écran du produit ; « Écrire le
	 * contenu » sinon, dont le panneau donne à chaque produit sans composition son propre lien.
	 */
	protected static function getContentHeadLink(Producer $eProducer, Distribution $eDistribution, Contract $eContract, string $class): string {

		$cContractProductMissing = self::getContentMissingComposition($eDistribution);

		if($cContractProductMissing->empty()) {
			return self::getContentLink($eProducer, $eDistribution, $eContract, $class);
		}

		return '<a href="'.\product\ProductUi::url($cContractProductMissing->first()['product']).'" class="btn '.$class.'">'.\Asset::icon('plus-circle').' '.s("Ajouter la composition").'</a>';

	}

	/**
	 * Le seul produit de la date qui attend sa composition, quand tout le reste du contenu est écrit,
	 * vide sinon.
	 */
	protected static function getContentMissingComposition(Distribution $eDistribution): \Collection {

		return (
			$eDistribution['contentUnwritten'] === 0 and
			$eDistribution['cContractProductWithoutComposition']->count() === 1
		) ? $eDistribution['cContractProductWithoutComposition'] : new \Collection();

	}

	/** « Écrire le contenu » ouvre le panneau du contenu des paniers (`DistributionContentUi`). */
	protected static function getContentLink(Producer $eProducer, Distribution $eDistribution, Contract $eContract, string $class): string {
		return '<a href="'.DistributionContentUi::url($eProducer, $eDistribution, $eContract).'" class="btn '.$class.'">'.\Asset::icon('basket').' '.s("Écrire le contenu").'</a>';
	}

	/**
	 * Le geste passe par un panneau et non par un `data-confirm` : une vente nouvelle prend un numéro
	 * de document que rien ne rend, `\selling\SaleLib::create()` appelant `getNextDocumentSales()`
	 * sans condition. Ce que le producteur a besoin de lire avant de cliquer, combien de ventes, pour
	 * quel montant et pour qui, ne tient pas dans une boite de dialogue du navigateur.
	 *
	 * Un `href` nu et aucun `data-ajax` : le délégué du cadriciel ouvre le panneau sur un lien
	 * ordinaire, et une route de panneau ne répond qu'en GET (`SmartPanelTemplate::build()`,
	 * `framework/core/Template.php:426`).
	 */
	protected static function getCreateSalesLink(Producer $eProducer, Distribution $eDistribution, Contract $eContract, string $class): string {
		return '<a href="'.self::urlCreateSales($eProducer, $eDistribution, $eContract).'" class="btn '.$class.'">'.\Asset::icon('cart3').' '.p("Créer la vente", "Créer les ventes", $eDistribution['pendingCustomersDate']).'</a>';
	}

	/**
	 * La feuille de la date, réduite aux rangs de ce producteur, sur toute date qu'il tient : elle
	 * s'imprime la veille, et les paniers à préparer s'y comptent par produit.
	 */
	protected static function getSheetLink(Producer $eProducer, Distribution $eDistribution, string $label, string $class): string {
		return '<a href="'.SheetUi::url($eDistribution, $eProducer).'" class="btn '.$class.'">'.\Asset::icon('file-earmark-text').' '.$label.'</a>';
	}

	/**
	 * Une date qu'il devait livrer et que le bureau a annulée (G11-05) : la tête seule, sans geste, le
	 * jour barré et la mention que l'adhérent lit sur son accueil (`HomeUi`).
	 */
	protected static function getHeldDeckCanceled(Distribution $eDistribution): string {

		$h = '<div class="util-deck mb-2">';
			$h .= \main\DesignUi::getDeckHeadVisual(\util\DateUi::calendar($eDistribution['shopDate']['deliveryDate']), '<span class="util-strikethrough">'.self::getDistributionTitle($eDistribution).'</span> <span class="badge badge-canceled badge-dot">'.s("Annulée par l'AMAP").'</span>');
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le jour que le collectif a fait quitter à une date (`Distribution.movedFrom`) : le producteur y
	 * lit que ce jour-là remplace celui qu'il avait noté, sur ses dates comme devant l'état de ses ventes
	 * (`ContractUi`).
	 */
	public static function getMovedBadge(Distribution $eDistribution): string {

		$eDistribution->expects(['movedFrom', 'withYear']);

		if($eDistribution['movedFrom'] === NULL) {
			return '';
		}

		return '<span class="badge badge-info badge-dot">'.s("Déplacée du {value}", \util\DateUi::textual($eDistribution['movedFrom'], $eDistribution['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH)).'</span>';

	}

	/**
	 * Les disques d'une date qu'il livre, à côté de sa fiche : « Reporter ma livraison » et « Annuler ma livraison »
	 * (G9-21). Le panneau tient les gardes de l'écriture, comme la porte « Créer les ventes ».
	 */
	protected static function getHeldDeckDiscs(Producer $eProducer, Distribution $eDistribution): string {

		$h = \main\DesignUi::getDiscLink(s("Reporter ma livraison"), 'arrow-left-right', ['href' => DistributionHolderUi::urlPostpone($eProducer, $eDistribution)]);
		$h .= \main\DesignUi::getDiscLink(s("Annuler ma livraison"), 'calendar-x', ['href' => DistributionHolderUi::urlCancel($eProducer, $eDistribution)]);

		return '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	public static function getHeldDeckId(Distribution $eDistribution): string {
		return 'amap-distribution-held-'.$eDistribution['id'];
	}

	/**
	 * Ce que la création des ventes a laissé de côté, faute de taux de TVA sur un produit
	 * (`SaleLib::createByDistribution()`), à la place du succès : tout n'est pas fait. Le geste qui le
	 * lève s'accorde au nombre de produits, pas de souscriptions.
	 *
	 * @param array<int, int> $skipped le nombre de souscriptions sautées, par identifiant de produit
	 */
	public function getSalesSkipped(Distribution $eDistribution, array $skipped): string {

		if($skipped === []) {
			return '';
		}

		$subscriptions = array_sum($skipped);

		$h = '<div id="'.self::getSalesSkippedId($eDistribution).'" class="util-block-warning">';
			$h .= p("Les ventes de cette distribution sont créées, sauf pour {value} souscription dont un produit n'a pas de taux de TVA.", "Les ventes de cette distribution sont créées, sauf pour {value} souscriptions dont un produit n'a pas de taux de TVA.", $subscriptions);
			$h .= ' '.p("Paramétrez sa TVA, puis créez de nouveau les ventes.", "Paramétrez leur TVA, puis créez de nouveau les ventes.", count($skipped));
		$h .= '</div>';

		return $h;

	}

	public static function getSalesSkippedId(Distribution $eDistribution): string {
		return 'amap-distribution-skipped-'.$eDistribution['id'];
	}

	/**
	 * Le refus de la création des ventes quand toutes les souscriptions à servir portent un produit sans
	 * taux de TVA : rien n'est créé, donc la phrase de `getSalesSkipped()` ne vaut pas.
	 *
	 * @param array<int, int> $skipped le nombre de souscriptions sautées, par identifiant de produit
	 */
	public static function getSalesVatRefusal(array $skipped): string {

		$h = p("Aucune vente n'a été créée, car la souscription de cette distribution porte un produit qui n'a pas de taux de TVA.", "Aucune vente n'a été créée, car les {value} souscriptions de cette distribution portent un produit qui n'a pas de taux de TVA.", array_sum($skipped));
		$h .= ' '.p("Paramétrez sa TVA, puis créez de nouveau les ventes.", "Paramétrez leur TVA, puis créez de nouveau les ventes.", count($skipped));

		return $h;

	}

	/** L'adresse qui ouvre une date dans la fiche, depuis le calendrier de l'écran de l'AMAP. */
	public static function urlHeldDeck(Producer $eProducer, Distribution $eDistribution): string {
		return '/amap/index:heldDeck?id='.$eProducer['producer']['id'].'&producer='.$eProducer['id'].'&distribution='.$eDistribution['id'];
	}

	/** Le panneau des ventes de la date, ouvert depuis la branche Ventes de la fiche, borné au même contrat. */
	public static function urlHeldSales(Producer $eProducer, Distribution $eDistribution, Contract $eContract = new Contract()): string {
		return '/amap/index:heldSales?id='.$eProducer['producer']['id'].'&producer='.$eProducer['id'].'&distribution='.$eDistribution['id'].($eContract->empty() ? '' : '&contract='.$eContract['id']);
	}

	/**
	 * L'accent de la carte d'une AMAP, qui dit l'état de sa prochaine date.
	 *
	 * Quatre états : une date dont tout est vendu est « ce qui est fait », une date qu'une vente close
	 * empêche de servir à un adhérent « ce qui reste à faire », même ouverte à la commande, une autre
	 * date encore ouverte à la commande « ce qui se commande », une date close qui laisse des
	 * adhérents à servir « ce qui reste à faire », et seule une date sans rien de tout cela reste
	 * grise, le gris d'une carte voulant dire « rien ». La bande d'état lit `--accent`, donc c'est cet
	 * accent qui la distingue, jamais une bordure ni une couleur écrites ici.
	 *
	 * La carte de la liste des AMAP (`ListUi::getList()`) le prend ici, à côté de la bande qu'il
	 * colore, pour que la couleur et la phrase partent du même état.
	 */
	public static function getHeldDeckAccent(Distribution $eDistribution): string {

		$state = self::getHeldDeckState($eDistribution);

		return ($state === NULL) ? '' : ' util-deck-accent-'.$state;

	}

	/**
	 * L'état que l'accent de la carte colore, une seule décision pour la carte et la fiche, sans quoi la
	 * couleur et la phrase pourraient dire deux choses. Une date dont Ouvretaferme créera les ventes
	 * (`isHeldDeckSalesLater()`) ne laisse rien à faire au producteur, et reste grise. Un adhérent
	 * qu'une vente close empêche de servir est à faire, comme la rangée « Non servi » de la fiche,
	 * même quand toutes les autres ventes sont créées, et passe avant la commande ouverte : attendre
	 * la fin des commandes ne le servira pas. La fiche et la carte disent encore les commandes
	 * ouvertes (`isHeldDeckOrderShown()`).
	 */
	protected static function getHeldDeckState(Distribution $eDistribution): ?string {

		if($eDistribution['salesCount'] > 0 and $eDistribution['pendingCustomers'] === 0 and $eDistribution['lockedCustomers'] === 0) {
			return 'success';
		} else if($eDistribution['lockedCustomers'] > 0) {
			return 'todo';
		} else if($eDistribution->isOrderOpen()) {
			return 'order';
		} else if($eDistribution['pendingCustomers'] > 0 and self::isHeldDeckSalesLater($eDistribution) === FALSE) {
			return 'todo';
		} else {
			return NULL;
		}

	}

	/**
	 * La bande d'état de la carte de la liste des AMAP (`ListUi::getList()`) : la phrase de la branche
	 * Ventes de la fiche et ses précisions, sur une ligne. L'accent porte l'état. Les commandes
	 * ouvertes et les adhérents non servis, qu'aucune phrase des ventes ne dit, y sont ajoutés. Sans
	 * le compte des non servis, leur carte dirait les mots d'une date faite, et n'aurait plus de bande
	 * pour montrer son accent quand aucune vente ne porte de ligne d'abonnement.
	 */
	public static function getSalesBand(Distribution $eDistribution): string {

		$members = [];

		if(self::isHeldDeckOrderShown($eDistribution)) {
			$members[] = '<b>'.s("Les commandes sont ouvertes").'</b>';
		}

		[$sentence, $annotations] = self::getSalesMembers($eDistribution);

		if($sentence !== '') {

			$members[] = $sentence;

			foreach($annotations as $annotation) {
				$members[] = mb_lcfirst($annotation);
			}

		}

		if($eDistribution['lockedCustomers'] > 0) {
			$members[] = p("{value} adhérent non servi", "{value} adhérents non servis", $eDistribution['lockedCustomers']);
		}

		if($members === []) {
			return '';
		}

		// ⚠️ Les membres tiennent dans un seul enfant du flex. `util-deck-band` enveloppe
		// (`component.css`, `flex-wrap: wrap` et `gap`), donc un texte nu et un `<b>` y seraient deux
		// éléments flex : à la casse de ligne, le séparateur resterait en fin de ligne précédente et le
		// blanc du `gap` s'ouvrirait au-dessus du membre suivant.
		return '<div class="util-deck-band util-deck-band-state"><span>'.implode(' · ', $members).'</span></div>';

	}

	/**
	 * Ce que la date porte comme ventes, dans les mots que la carte de la liste des AMAP et la branche
	 * Ventes de la fiche partagent, une seule écriture gardant leurs phrases identiques : une phrase,
	 * et les précisions que la fiche pose sous elle et que la bande met à la suite.
	 *
	 * La phrase dit d'abord ce qui reste, ventes à créer et ventes qui existent déjà et attendent le
	 * panier du contrat, toutes deux comme dans le corps du panneau de création, qui est le même
	 * écran ; puis la valeur des paniers que le geste vendra. Les ventes déjà créées passent alors en
	 * précision. Quand Ouvretaferme créera les ventes (`isHeldDeckSalesLater()`), leur nombre et leur
	 * valeur suffisent, et « Créées automatiquement » dit que le producteur n'a rien à faire. Le jour
	 * n'en est pas dit : il se lisait comme la date de distribution (lot cartes-distribution, 05/10).
	 *
	 * `$url` met le montant en lien vers le panneau des ventes, tant qu'aucune vente n'existe pour
	 * porter « Voir les ventes ». La carte s'en passe, elle est déjà un lien.
	 *
	 * Les adhérents qu'une vente close empêche de servir n'y sont pas : la fiche les nomme dans une
	 * rangée à eux (`getHeldDeckLocked()`), la carte n'a pas la place de les nommer (arbitrage du
	 * 01/10) et les compte à la suite (`getSalesBand()`), et `SaleLib::fillSalesFigures()`
	 * les a déjà sortis des chiffres.
	 *
	 * Les chiffres viennent de la page (`SaleLib::fillSales()` pour la fiche,
	 * `SaleLib::fillSalesByDistributions()` pour la liste), qui les pose sur la distribution : rien
	 * ne se compte ni ne se demande ici.
	 *
	 * @return array{0: string, 1: string[]} la phrase, vide quand la date ne porte aucune vente, et
	 * ses précisions
	 */
	protected static function getSalesMembers(Distribution $eDistribution, string $url = ''): array {

		$created = '';

		if($eDistribution['salesCount'] > 0) {
			$created = p("{value} vente créée pour {amount}", "{value} ventes créées pour {amount}", $eDistribution['salesCount'], [
				'amount' => \util\TextUi::money($eDistribution['salesAmount'])
			]);
		}

		if($eDistribution['pendingCustomers'] === 0) {
			return [$created, []];
		}

		$amount = \util\TextUi::money($eDistribution['pendingAmount']);

		if($url !== '' and $eDistribution['salesCount'] === 0) {
			$amount = '<a href="'.$url.'">'.$amount.'</a>';
		}

		$annotations = [];

		if(self::isHeldDeckSalesLater($eDistribution)) {

			$sentence = p("{value} vente pour {amount}", "{value} ventes pour {amount}", $eDistribution['pendingCustomers'], ['amount' => $amount]);
			$annotations[] = p("Créée automatiquement", "Créées automatiquement", $eDistribution['pendingCustomers']);

		} else {

			$pending = [];

			if($eDistribution['pendingSalesCreated'] > 0) {
				$pending[] = p("{value} vente à créer", "{value} ventes à créer", $eDistribution['pendingSalesCreated']);
			}

			if($eDistribution['pendingSalesCompleted'] > 0) {
				$pending[] = p("{value} vente à compléter", "{value} ventes à compléter", $eDistribution['pendingSalesCompleted']);
			}

			$sentence = s("{sales} pour {amount}", ['sales' => implode(', ', $pending), 'amount' => $amount]);

		}

		if($created !== '') {
			$annotations[] = $created;
		}

		return [$sentence, $annotations];

	}

	public static function getHeldSalesPanelId(): string {
		return 'panel-amap-held-sales';
	}

	/**
	 * Les ventes d'une date, un rang par produit et par adhérent (`getHeldDeckAdherents()`), dans un
	 * panneau ouvert depuis la branche Ventes de la fiche : la fiche tient sur un écran, et la liste
	 * nominative se lit quand on la demande. La branche ne pose son lien que sur une date qui a des
	 * adhérents ; une adresse tapée sur une autre y mène aussi.
	 *
	 * Quand Ouvretaferme créera les ventes qui restent (`isHeldDeckSalesLater()`), le tableau est
	 * suivi des mots que la fiche pose sous sa phrase des ventes, sans date.
	 */
	public function getHeldSales(Producer $eProducer, Distribution $eDistribution): \Panel {

		$adherents = self::getHeldDeckAdherents($eDistribution);

		if(self::isHeldDeckSalesLater($eDistribution)) {
			$adherents .= '<p class="util-helper">'.p("Créée automatiquement", "Créées automatiquement", $eDistribution['pendingCustomers']).'</p>';
		}

		return new \Panel(
			id: self::getHeldSalesPanelId(),
			title: s("Les ventes du {value}", lcfirst(self::getDistributionTitle($eDistribution))),
			subTitle: \structure\StructureUi::getPanelHeader($eProducer['amap']),
			body: ($adherents === '') ? '<div class="util-empty">'.s("Aucun adhérent sur cette date").'</div>' : $adherents
		);

	}

	/**
	 * Les adhérents de la date, un rang par produit et par adhérent, dans le panneau des ventes.
	 *
	 * Les rangs viennent de la page (`SaleLib::fillSales()`) déjà regroupés et déjà triés : il n'y a
	 * ici ni somme, ni tri, ni filtre.
	 *
	 * La colonne `Vente` nomme la vente de chaque rang, et c'est le seul endroit où son état se lit :
	 * la vente qui tient ses lignes pour un adhérent servi, le motif en texte atténué pour celui qu'une
	 * vente close empêche de servir, et pour celui qui reste à servir la vente que le geste
	 * compléterait, quand il en a une. Une pastille d'état en plus du lien redirait ce que le lien dit
	 * déjà.
	 *
	 * Les absents viennent sous les rangs de leur produit, atténués et sans quantité ni montant : leur
	 * panier n'est pas servi à cette date.
	 *
	 * La ligne « Total » ferme le tableau sur les chiffres de la page (`engagedNumber`,
	 * `engagedAmount`), qui laissent dehors les absents, sans quantité ni montant à la date. Le montant
	 * n'est pas la somme des rangs affichés, pour la raison écrite sur `getCreateSalesTable()`.
	 */
	protected static function getHeldDeckAdherents(Distribution $eDistribution): string {

		if($eDistribution['cProduct']->empty()) {
			return '';
		}

		$h = '<div class="util-table util-table-even util-table-labels-sm-down amap-adherents">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div class="text-end">'.s("Quantité").'</div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
				$h .= '<div>'.s("Vente").'</div>';
			$h .= '</div>';

			foreach($eDistribution['cProduct'] as $eProduct) {

				$h .= '<div class="util-table-title">'.self::getProductNumber($eProduct).'</div>';

				foreach($eProduct['cCustomer'] as $eCustomer) {

					// Un adhérent non servi n'a plus rien à recevoir sur la date : son rang se lit comme celui
					// d'un absent, sans quantité ni montant.
					if($eCustomer['state'] === SaleLib::UNSERVED) {

						$h .= '<div class="util-table-row color-muted">';
							$h .= '<div>'.encode($eCustomer->getName()).self::getAdherentPoint($eDistribution, $eCustomer).'</div>';
							$h .= '<div></div>';
							$h .= '<div></div>';
							$h .= self::getAdherentSaleCell($eCustomer);
						$h .= '</div>';

						continue;

					}

					$h .= '<div class="util-table-row">';
						$h .= '<div>'.encode($eCustomer->getName()).($eCustomer['postponed'] ? ' <span class="color-muted">'.s("report reçu").'</span>' : '').self::getAdherentPoint($eDistribution, $eCustomer).'</div>';
						$h .= '<div class="text-end">'.\util\TextUi::number($eCustomer['numberDistribution'], NULL).'</div>';
						$h .= '<div class="text-end">'.\util\TextUi::money($eCustomer['amount'], precision: 2, dynamic: 2).'</div>';
						$h .= self::getAdherentSaleCell($eCustomer);
					$h .= '</div>';

				}

				foreach($eProduct['cCustomerAbsent'] as $eCustomer) {

					$h .= '<div class="util-table-row color-muted">';
						$h .= '<div>'.encode($eCustomer->getName()).self::getPostponedTo($eCustomer['eDistributionPostponed'], $eCustomer['deducted'], $eCustomer['advanced']).self::getAdherentPoint($eDistribution, $eCustomer).'</div>';
						$h .= '<div></div>';
						$h .= '<div></div>';
						$h .= '<div>'.s("absent").'</div>';
					$h .= '</div>';

				}

			}

			// Une date où tous sont absents n'a rien à totaliser.
			if($eDistribution['engagedCustomers'] > 0) {
				$h .= self::getSalesTotal($eDistribution['engagedNumber'], $eDistribution['engagedAmount']);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La ligne « Total » des deux tableaux de ventes, celui du panneau des ventes et celui du panneau
	 * de création, qui ont les mêmes colonnes.
	 */
	protected static function getSalesTotal(float $number, float $amount): string {

		$h = '<div class="util-table-row">';
			$h .= '<div><b>'.s("Total").'</b></div>';
			$h .= '<div class="text-end"><b>'.\util\TextUi::number($number, NULL).'</b></div>';
			$h .= '<div class="text-end"><b>'.\util\TextUi::money($amount).'</b></div>';
			$h .= '<div></div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le point où le rang se retire, sous son nom, dès que la date en compte plus d'un (`cPoint`,
	 * `DistributionLib::fillPoints()`), ou qu'elle n'en a aucun d'actif : à un seul point, la tête de la
	 * fiche le nomme déjà pour tous. Le lieu de la date l'emporte sur celui de chaque souscription du
	 * rang (`Subscription::getPointAmong()`).
	 */
	protected static function getAdherentPoint(Distribution $eDistribution, \selling\Customer $eCustomer): string {

		if($eDistribution['cPoint']->count() === 1) {
			return '';
		}

		$cPoint = new \Collection();

		foreach($eCustomer['cSubscriptionLine'] as $eSubscription) {

			$ePoint = $eSubscription->getPointAmong($eDistribution['cPoint']);
			$cPoint[$ePoint['id']] = $ePoint;

		}

		return '<div class="util-annotation">'.implode(', ', $cPoint->makeArray(fn(\shop\Point $ePoint) => encode($ePoint['name']))).'</div>';

	}

	/**
	 * Où part le panier d'un absent, à côté de son nom comme « report reçu » à côté du nom de celui
	 * qui le reçoit : les deux rangs se répondent d'une date à l'autre.
	 */
	protected static function getPostponedTo(Distribution $eDistributionPostponed, bool $deducted, bool $advanced): string {

		if($eDistributionPostponed->empty()) {
			return '';
		}

		$day = mb_strtolower(self::getDistributionTitle($eDistributionPostponed));

		if($advanced) {
			$label = $deducted ? s("livraison avancée au {value} puis déduite", $day) : s("livraison avancée au {value}", $day);
		} else {
			$label = $deducted ? s("livraison reportée au {value} puis déduite", $day) : s("livraison reportée au {value}", $day);
		}

		return ' <span class="color-muted">'.$label.'</span>';

	}

	/**
	 * La cellule `Vente` d'un rang engagé. Au téléphone, elle passe sous le nom et son `data-label` y
	 * imprime « Vente » devant la valeur, sur la seule cellule qui désigne une vente, « à créer » ou son
	 * numéro. « servi » sans vente et « non servi » disent l'adhérent, comme « absent », et n'ont pas
	 * de libellé : « Vente absent » ne veut rien dire.
	 */
	protected static function getAdherentSaleCell(\selling\Customer $eCustomer): string {

		$designatesSale = match($eCustomer['state']) {
			SaleLib::SERVED => $eCustomer['eSale']->notEmpty(),
			SaleLib::LOCKED, SaleLib::UNSERVED => FALSE,
			SaleLib::PENDING => TRUE
		};

		if($designatesSale) {
			return '<div data-label="'.s("Vente").'">'.self::getAdherentSale($eCustomer).'</div>';
		} else {
			return '<div>'.self::getAdherentSale($eCustomer).'</div>';
		}

	}

	/**
	 * L'état d'un rang dans la colonne `Vente`.
	 *
	 * Le lien est celui du dépôt pour désigner une vente, `SaleUi::link()`, et non un lien écrit ici :
	 * c'est lui qui porte le numéro de document et le jeton du nombre.
	 */
	protected static function getAdherentSale(\selling\Customer $eCustomer): string {

		return match($eCustomer['state']) {
			// Un rang servi n'a pas toujours de vente à nommer : il est servi dès qu'une ligne non annulée
			// porte sa souscription sur la date, alors que la vente n'est lue que si son statut est dans
			// la liste de `SaleLib::getByDistribution()`. Les deux bornes ne sont pas la même, et un lien
			// vers un élément vide lèverait au milieu du panneau des ventes.
			//
			// La garde dit que la vente existe, elle ne dit rien des colonnes : ce qui rend `link()` lisible
			// ici, c'est que les deux provenances de `eSale` chargent `document`, l'une en le listant sur la
			// vente de la ligne, l'autre par la sélection entière. `SaleUi::link()` sous une autre forme en
			// demande davantage, et la provenance des rangs servis ne porte que `document` et `customer`.
			SaleLib::SERVED => $eCustomer['eSale']->notEmpty() ? \selling\SaleUi::link($eCustomer['eSale']) : '<span class="color-muted">'.s("servi").'</span>',
			SaleLib::LOCKED => '<span class="color-muted">'.s("non servi, {value}", self::getSaleRefusal($eCustomer)).'</span>',
			SaleLib::UNSERVED => '<span class="color-muted">'.s("non servi").'</span>',
			// Un rang à servir porte le lien vers la vente que le geste compléterait, quand il en a une :
			// `createByDistribution()` reprend la vente existante dès qu'elle accepte une ligne de plus, et
			// c'est donc la même vente qui portera l'engagement après le geste. Une cellule vide devant une
			// vente qui existe ferait croire qu'il n'y en a pas.
			SaleLib::PENDING => $eCustomer['eSale']->notEmpty() ? \selling\SaleUi::link($eCustomer['eSale']) : '<span class="color-muted">'.s("à créer").'</span>'
		};

	}

	/**
	 * Pourquoi la vente de cet adhérent n'accueille pas la ligne du geste.
	 *
	 * Les quatre motifs sont les quatre refus que `\selling\Sale::getCreateItemsRefusal()` nomme, et
	 * c'est le seul endroit du package qui les traduit. Contrôle du couple constante / libellé :
	 * `test/SaleRefusalSentinel.t.php`.
	 *
	 * Le statut affine le refus de statut, parce qu'il n'y a pas qu'une façon de ne plus accueillir de
	 * ligne et que « vente fermée » ne dirait rien à qui cherche laquelle. Le `default` tient la
	 * liste ouverte : `SaleLib::getByDistribution()` décide des statuts qu'elle lit, et un statut de
	 * plus chez elle ne doit pas lever au milieu du panneau des ventes.
	 */
	protected static function getSaleRefusal(\selling\Customer $eCustomer): string {

		$eSale = $eCustomer['eSale'];

		// Le numéro de la vente nomme laquelle ouvrir, et c'est le seul moyen de la retrouver : un rang
		// bloqué ne porte pas de lien, puisque le geste qu'on y proposerait est celui que la vente
		// refuse.
		$sale = s("la vente n° {document}", ['document' => $eSale['document']]);

		return match($eCustomer['saleRefusal']) {
			\selling\Sale::CREATE_ITEMS_REFUSED_MARKET => s("{sale} est une vente de marché", ['sale' => $sale]),
			\selling\Sale::CREATE_ITEMS_REFUSED_INVOICED => s("{sale} est facturée", ['sale' => $sale]),
			\selling\Sale::CREATE_ITEMS_REFUSED_STATUS => match($eSale['preparationStatus']) {
				\selling\Sale::DELIVERED => s("{sale} est déjà livrée", ['sale' => $sale]),
				\selling\Sale::BASKET => s("{sale} est un panier de boutique en cours", ['sale' => $sale]),
				default => s("{sale} n'accepte plus de ligne", ['sale' => $sale])
			},
			\selling\Sale::CREATE_ITEMS_REFUSED_COMPOSITION_CLOSED => s("{sale} est une composition clôturée", ['sale' => $sale])
		};

	}

	/**
	 * Les adhérents que le geste ne servira pas, dans la rangée « Non servi » de la fiche : un nom par
	 * ligne, et sous lui le motif.
	 *
	 * Un nom plutôt qu'un nombre : le producteur a une vente à aller chercher, et un compte ne lui
	 * dit pas laquelle. Au-delà de trois, le compte reprend la main, quatre noms suivis de leur motif
	 * allongeant la fiche plus que ce qu'ils lui apprennent.
	 */
	protected static function getHeldDeckLocked(Distribution $eDistribution): string {

		if($eDistribution['lockedCustomers'] > 3) {
			return p("{value} adhérent", "{value} adhérents", $eDistribution['lockedCustomers']);
		}

		$h = '';

		foreach($eDistribution['cCustomer'] as $eCustomer) {

			if($eCustomer['state'] !== SaleLib::LOCKED) {
				continue;
			}

			$h .= '<div>';
				$h .= encode($eCustomer->getName());
				$h .= '<div class="util-annotation">'.mb_ucfirst(self::getSaleRefusal($eCustomer)).'</div>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Pourquoi les ventes d'une date ne se créent pas encore : la fermeture des commandes d'une
	 * commande par date (« le lundi 12 octobre à 20:00 »), le dernier jour d'absence d'un panier de
	 * saison. Le jour s'écrit comme la fenêtre de commande de la même fiche (`getDayInSentence()`). La
	 * branche Ventes de la fiche l'écrit tant que la création attend, sauf quand le jour est la
	 * fermeture que la branche Commandes vient d'écrire (`getHeldDeckSales()`), et le refus du geste le
	 * reprend (`AlertUi`, `Distribution::salesDeadline`).
	 */
	public static function getSalesDeadlineReason(Distribution $eDistribution): string {

		$eDistribution->expects(['salesDeadline', 'salesDeadlineProfile', 'withYear']);

		$day = self::getDayInSentence($eDistribution['salesDeadline'], $eDistribution['withYear']);

		return match($eDistribution['salesDeadlineProfile']) {
			Contract::ORDER_BY_DATE => s("Les commandes ferment le {day} à {hour}.", [
				'day' => $day,
				'hour' => substr($eDistribution['salesDeadline'], 11, 5)
			]),
			Contract::SEASON_BASKET => s("Le délai pour poser une absence court jusqu'au {day} inclus.",['day' => $day])
		};

	}

	public static function getCreateSalesPanelId(): string {
		return 'panel-amap-create-sales';
	}

	public static function urlCreateSales(Producer $eProducer, Distribution $eDistribution, Contract $eContract = new Contract()): string {
		return '/amap/index:createSales?id='.$eProducer['producer']['id'].'&producer='.$eProducer['id'].'&distribution='.$eDistribution['id'].($eContract->empty() ? '' : '&contract='.$eContract['id']);
	}

	/**
	 * Le panneau qui pèse le geste avant qu'il écrive.
	 *
	 * Le bloc pesé et non un `data-confirm` : une vente nouvelle prend un numéro de document que rien
	 * ne rend, et ce que le producteur a besoin de lire avant de cliquer, c'est combien de ventes,
	 * pour quel montant et pour qui. Le registre est `info` et non `warning` : le geste est celui
	 * qu'on vient faire sur cet écran, il ne détruit rien, et `Définitif` dit ce qui ne se reprend pas.
	 * La pastille n'est portée que quand une vente naît, une ligne ajoutée à une vente qui existe déjà
	 * se retirant.
	 *
	 * Le tableau suit le bloc et ne s'y range pas : `getWeigh()` ne porte que des phrases, et c'est
	 * l'inventaire nominatif qui répond à « pour qui ».
	 *
	 * Les boutons vont au pied du panneau et non sous le bloc, ce que la clause de longueur de
	 * `skills/ui/SKILL.md:170-177` prévoit : l'inventaire fait défiler le corps, donc un bouton posé
	 * dessous sortirait de l'écran, et le pied le garde sous la main. Précédent du dépôt pour un pied
	 * de panneau : `selling/ui/Item.u.php:973`.
	 */
	public function createSales(Producer $eProducer, Distribution $eDistribution, Contract $eContract = new Contract()): \Panel {

		$day = lcfirst(self::getDistributionTitle($eDistribution));

		// Un refus se dit avant le geste et non après : le panneau rend alors le refus seul, sans
		// inventaire ni bouton, parce qu'il n'y a rien à peser (même règle que `getDeletePanel()`). La
		// fiche ne mène ici que quand il y a des ventes à créer ; une adresse tapée, ou un écran
		// resté ouvert pendant qu'une autre fenêtre a servi la date, y mène aussi.
		if($eDistribution['pendingCustomers'] === 0) {

			return new \Panel(
				id: self::getCreateSalesPanelId(),
				title: s("Créer les ventes du {value}", $day),
				subTitle: \structure\StructureUi::getPanelHeader($eProducer['amap']),
				body: '<div class="util-block-info"><p>'.s("Aucune vente n'est à créer sur cette distribution.").'</p></div>'
			);

		}

		$intro = p(
			"Vous servez <b>{value} adhérent</b> sur les {engaged} engagés le {day}.",
			"Vous servez <b>{value} adhérents</b> sur les {engaged} engagés le {day}.",
			$eDistribution['pendingCustomers'],
			[
				'engaged' => $eDistribution['engagedCustomers'],
				'day' => $day
			]
		);

		$amount = \util\TextUi::money($eDistribution['pendingAmount']);

		// Les deux nombres quand les deux existent : « une par adhérent » ne vaut que si le geste n'ouvre
		// que des ventes. Le membre des ventes complétées porte son propre pluriel, qu'un `p()` accordé
		// sur le nombre de créations ne peut pas décider, d'où la phrase injectée.
		if($eDistribution['pendingSalesCreated'] > 0 and $eDistribution['pendingSalesCompleted'] > 0) {

			$completed = p(
				"<b>{value} vente existante</b> complétée",
				"<b>{value} ventes existantes</b> complétées",
				$eDistribution['pendingSalesCompleted']
			);

			$text = p(
				"<b>{value} vente</b> sera créée et {completed}, pour <b>{amount}</b>.",
				"<b>{value} ventes</b> seront créées et {completed}, pour <b>{amount}</b>.",
				$eDistribution['pendingSalesCreated'],
				['completed' => $completed, 'amount' => $amount]
			);

		} else if($eDistribution['pendingSalesCreated'] > 0) {

			$text = p(
				"<b>{value} vente</b> sera créée, une par adhérent, pour <b>{amount}</b>.",
				"<b>{value} ventes</b> seront créées, une par adhérent, pour <b>{amount}</b>.",
				$eDistribution['pendingSalesCreated'],
				['amount' => $amount]
			);

		} else {

			$text = p(
				"<b>{value} vente existante</b> sera complétée, pour <b>{amount}</b>.",
				"<b>{value} ventes existantes</b> seront complétées, pour <b>{amount}</b>.",
				$eDistribution['pendingSalesCompleted'],
				['amount' => $amount]
			);

		}

		$consequences = [
			[
				'icon' => 'cart3',
				'text' => $text
			]
		];

		$rest = [s("Les adhérents ne sont pas prévenus, aucun e-mail ne part.")];

		if($eDistribution['lockedCustomers'] > 0) {
			$rest[] = self::getCreateSalesUntouched($eDistribution);
		}

		// `Définitif` ne vaut que si une vente naît : elle prend alors un numéro de document que rien ne
		// rend, alors qu'une ligne ajoutée à une vente qui existe déjà se retire.
		$reversible = ($eDistribution['pendingSalesCreated'] > 0) ? FALSE : NULL;

		$body = \main\DesignUi::getWeigh('info', 'cart3', NULL, $intro, $consequences, $rest, $reversible);
		$body .= self::getCreateSalesTable($eDistribution);

		$footer = '<div class="flex-buttons">';
			$footer .= self::getCreateSalesAction($eProducer, $eDistribution, $eContract, 'btn-primary');
			$footer .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Annuler").'</a>';
		$footer .= '</div>';

		return new \Panel(
			id: self::getCreateSalesPanelId(),
			title: s("Créer les ventes du {value}", $day),
			subTitle: \structure\StructureUi::getPanelHeader($eProducer['amap']),
			body: $body,
			footer: $footer
		);

	}

	/**
	 * Ce que le geste ne touche pas, dans la liste du bloc pesé.
	 *
	 * La phrase nomme les ventes qui restent en place, au présent, parce que c'est ce qui ne change
	 * pas : le bloc pesé met le futur dans les conséquences et le présent dans le reste.
	 *
	 * Appelée sous `lockedCustomers > 0`, et elle ne tient que là : une liste vide n'a pas de premier
	 * nom, et une phrase qui ne nommerait personne n'aurait rien à dire dans un bloc pesé.
	 */
	protected static function getCreateSalesUntouched(Distribution $eDistribution): string {

		$names = [];

		foreach($eDistribution['cCustomer'] as $eCustomer) {

			if($eCustomer['state'] === SaleLib::LOCKED) {
				$names[] = '<b>'.encode($eCustomer->getName()).'</b>';
			}

		}

		$count = count($names);

		if($count > 1) {
			$last = array_pop($names);
			$list = s("{list} et {last}", ['list' => implode(', ', $names), 'last' => $last]);
		} else {
			$list = $names[0];
		}

		return p(
			"La vente de {names} n'est pas touchée.",
			"Les ventes de {names} ne sont pas touchées.",
			$count,
			['names' => $list]
		);

	}

	/**
	 * L'inventaire du panneau : ce que le geste va écrire, adhérent par adhérent, fermé par son total.
	 *
	 * Les rangs du panneau des ventes qu'il reste à servir, avec la même colonne `Vente` et la même
	 * grille : celui dont la vente existe déjà la nomme, le geste la complétant au lieu d'en ouvrir une.
	 *
	 * Le total du montant est le chiffre que la bande annonce et non la somme des rangs affichés, chacun
	 * arrondi pour lui-même : la raison est écrite sur `SaleLib::fillSales()`.
	 */
	protected static function getCreateSalesTable(Distribution $eDistribution): string {

		$h = '<div class="util-table util-table-even util-table-labels-sm-down amap-adherents">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div class="text-end">'.s("Quantité").'</div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
				$h .= '<div>'.s("Vente").'</div>';
			$h .= '</div>';

			foreach($eDistribution['cProductPending'] as $eProduct) {

				$h .= '<div class="util-table-title">'.self::getProductName($eProduct).'</div>';

				foreach($eProduct['cCustomer'] as $eCustomer) {

					$h .= '<div class="util-table-row">';
						$h .= '<div>'.encode($eCustomer->getName()).'</div>';
						$h .= '<div class="text-end">'.\util\TextUi::number($eCustomer['numberDistribution'], NULL).'</div>';
						$h .= '<div class="text-end">'.\util\TextUi::money($eCustomer['amount'], precision: 2, dynamic: 2).'</div>';
						// Tous les rangs de ce panneau sont à créer, donc la mention « à créer » du panneau des
						// ventes n'y distinguerait rien : seule la vente que le geste complétera se nomme.
						$h .= '<div data-label="'.s("Vente").'">'.($eCustomer['eSale']->notEmpty() ? \selling\SaleUi::link($eCustomer['eSale']) : '').'</div>';
					$h .= '</div>';

				}

			}

			$h .= self::getSalesTotal($eDistribution['pendingNumber'], $eDistribution['pendingAmount']);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bouton qui écrit, au pied du panneau. Il reposte le contrat de la fiche qui l'a ouvert, pour que
	 * la fiche redessinée après le geste reste bornée à ce contrat.
	 *
	 * ⚠️ Les noms d'attribut `post-*` sont en minuscules : l'analyseur HTML abaisse les noms
	 * d'attributs, donc un `post-shopDate` ne posterait rien.
	 */
	protected static function getCreateSalesAction(Producer $eProducer, Distribution $eDistribution, Contract $eContract, string $class): string {

		$h = '<a data-ajax="/amap/index:doCreateSales"';
			$h .= ' post-id="'.$eProducer['producer']['id'].'"';
			$h .= ' post-producer="'.$eProducer['id'].'"';
			$h .= ' post-distribution="'.$eDistribution['id'].'"';
			if($eContract->notEmpty()) {
				$h .= ' post-contract="'.$eContract['id'].'"';
			}
			$h .= ' data-waiter class="btn '.$class.'">';
			$h .= \Asset::icon('cart3').' '.p("Créer la vente", "Créer les {value} ventes", $eDistribution['pendingCustomers']);
		$h .= '</a>';

		return $h;

	}

	/**
	 * « Choisir des producteurs », le panneau d'une date que personne ne livre : les producteurs actifs
	 * de l'AMAP, chacun avec sa case, cochée quand il tient déjà la date
	 * (`DistributionHolderLib::getChoicesByDistribution()`). Cocher un producteur fait ce que ferait la
	 * date cochée dans le panneau des dates de sa fiche (`updateHolder()`), dont c'est la même écriture,
	 * à une différence près : une date hors de la période du producteur se coche ici, alors que sa
	 * fiche ne la montre pas, et il ne la retire de son côté qu'après avoir élargi sa période.
	 *
	 * Une case que l'enregistrement ne changerait pas se grise (`isLocked`), comme une date verrouillée
	 * du calendrier de ce panneau, et dit sous le nom du producteur ce qui la retient (`getHolderLock()`).
	 *
	 * Sans producteur actif, il n'y a rien à cocher : le panneau mène à la liste où l'on invite.
	 */
	public function updateHolders(Distribution $eDistribution, \Collection $cProducer): \Panel {

		if($cProducer->empty()) {

			$h = \main\DesignUi::getBlockEmpty(
				s("Aucun producteur dans l'AMAP"),
				s("Invitez d'abord un producteur depuis la liste des producteurs, puis choisissez-le pour cette date."),
				'<a href="'.\structure\StructureUi::urlAmapProducers($eDistribution['amap']).'" class="btn btn-primary">'.s("Voir les producteurs").'</a>'
			);

		} else {

			$form = new \util\FormUi();

			$h = $form->openAjax('/amap/distribution:doUpdateHolders', ['id' => 'amap-distribution-holders']);

				$h .= $form->hidden('id', $eDistribution);

				$values = [];
				$held = [];

				foreach($cProducer as $eProducer) {

					$values[$eProducer['id']] = [
						'label' => encode($eProducer['producer']['name']),
						'annotation' => $eProducer['isLocked'] ? self::getHolderLock($eProducer['eDistributionHolder']) : '',
						'image' => \structure\StructureUi::getLogo($eProducer['producer'], '4rem'),
						'attributes' => $eProducer['isLocked'] ? ['disabled' => 'disabled'] : []
					];

					if($eProducer['isHeld']) {
						$held[] = $eProducer['id'];
					}

				}

				$field = $form->choices('producers', $values, $held, ['multiple' => TRUE, 'class' => 'util-choices-fill']);

				$h .= $form->group(s("Producteurs"), $field, ['data-wrapper' => 'producers']);

				$h .= $form->group(content: $form->submit(s("Enregistrer")));

			$h .= $form->close();

		}

		return new \Panel(
			id: 'panel-distribution-holders',
			title: s("Choisir des producteurs"),
			subTitle: self::getDistributionTitle($eDistribution),
			body: $h
		);

	}

	/**
	 * Ce qui retient la case d'un producteur figé : son annulation ou son report, dit comme son badge
	 * sur la ligne de la date (`getHolderPostponed()`), un report qui attend ou a reçu sa réponse, ou
	 * ce qui retient la date qu'il tient (`getHolderLockServed()`).
	 */
	protected static function getHolderLock(DistributionHolder $eDistributionHolder): string {

		return match($eDistributionHolder['status']) {
			DistributionHolder::CANCELED => s("Ne livre pas"),
			DistributionHolder::POSTPONED => self::getHolderLockPostponed($eDistributionHolder),
			DistributionHolder::PROPOSED => s("Report proposé, en attente du producteur"),
			DistributionHolder::REFUSED => s("Report refusé par le producteur"),
			DistributionHolder::ACTIVE => self::getHolderLockServed($eDistributionHolder)
		};

	}

	protected static function getHolderLockPostponed(DistributionHolder $eDistributionHolder): string {

		if($eDistributionHolder['postponedTo']->empty()) {
			return s("Reporte sa livraison");
		}

		$values = ['day' => lcfirst(self::getDistributionTitle($eDistributionHolder['postponedTo']))];

		return $eDistributionHolder['advanced'] ? s("Avance au {day}", $values) : s("Reporte au {day}", $values);

	}

	/**
	 * Une date tenue que le retrait garderait (`DistributionHolderLib::getSubscribedSql()`) : un panier
	 * à préparer (`basket`), puis une livraison reportée vers elle (`hosting`), puis une absence
	 * (`absence`). Sans aucun des trois, la date ne garde que des paniers qui n'y sont plus servis.
	 */
	protected static function getHolderLockServed(DistributionHolder $eDistributionHolder): string {

		if($eDistributionHolder['basket']) {
			return s("Des adhérents y ont un panier");
		} else if($eDistributionHolder['hosting']) {
			return s("Accueille une livraison reportée");
		} else if($eDistributionHolder['absence']) {
			return s("Des adhérents y ont posé une absence");
		} else {
			return s("Des adhérents n'y sont plus servis");
		}

	}

	public static function urlUpdateHolder(Producer $eProducer): string {
		return '/amap/producer:updateHolder?id='.$eProducer['id'];
	}

	/**
	 * « Quelles distributions tient-il ? » : la période, puis le rythme qui porte le calendrier des
	 * dates actives et à venir, dans l'ordre de « Plusieurs dates » d'une boutique
	 * (`shop\DateUi::createCollection()`). Le calendrier se redemande quand le rythme ou la période
	 * changent (`AmapDistribution.refreshHolderCalendar()`).
	 *
	 * Le geste part de la fiche du producteur, jamais de la date : c'est lui qui porte son calendrier
	 * (arbitrage du 21/09). Le bureau l'ouvre depuis la fiche ou la tête des distributions, le
	 * producteur depuis son espace ou l'étape du contrat qui attend ses dates (`$origin`,
	 * `ProducerLib::HOLDER_ORIGINS`), et le dernier qui enregistre l'emporte (décidé le 2026-11-20).
	 * Sur la fiche, la réponse ne touche que son bloc.
	 *
	 * Le panneau ne s'ouvre que sur une AMAP qui a des distributions à venir : la route refuse sans elles,
	 * et aucun écran n'y mène alors (`Producer::acceptUpdateDates()`). Il ne fait que désigner sur ce
	 * qui existe déjà.
	 */
	public function updateHolder(Producer $eProducer, array $calendar, ?string $origin = NULL): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/producer:doUpdateHolder', ['id' => 'amap-producer-holder']);

			$h .= $form->hidden('id', $eProducer);

			if($origin !== NULL) {
				$h .= $form->hidden('origin', $origin);
			}

			$period = '<div class="input-group">';
				$period .= $form->addon(s("À partir du"));
				$period .= $form->date('datesStartAt', $calendar['periodStart']);
				$period .= $form->addon(s("jusqu'au"));
				$period .= $form->date('datesEndAt', $calendar['periodEnd']);
			$period .= '</div>';

			// Une période refusée se dit à la place du calendrier, que le script masque alors sans le
			// retirer (`AmapDistribution.refreshHolderCalendar()`) : son refus se pose donc sous le
			// calendrier, à l'envoi comme au recalcul, et non sous les deux dates. Le groupe de la
			// période porte un wrapper vide, sans quoi il prendrait le nom du dernier champ rendu
			// (`FormUi::group()`) et le refus s'y afficherait une seconde fois.
			$h .= $form->group(s("Période"), $period, ['data-wrapper' => '']);

			$rhythm = $form->dynamicField(new Producer(['datesFrequency' => $calendar['frequency']]), 'datesFrequency');
			$rhythm .= '<div data-wrapper="datesStartAt datesEndAt distributions">';
				$rhythm .= '<div id="amap-producer-holder-calendar">';
					$rhythm .= $this->getHolderCalendar($calendar);
				$rhythm .= '</div>';
			$rhythm .= '</div>';

			$h .= $form->group(s("Rythme"), $rhythm, ['data-wrapper' => 'datesFrequency']);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		// Le producteur ouvre le même panneau que le bureau, depuis son espace : il y lit les siennes.
		$title = match($origin) {
			'producer', 'tunnel' => s("Les distributions que vous livrez"),
			default => s("Les distributions livrées par {value}", encode($eProducer['producer']['name']))
		};

		return new \Panel(
			id: 'panel-producer-held',
			title: $title,
			body: $h
		);

	}

	/**
	 * Le calendrier du panneau, dans la forme de `shop\DateUi::getCollectionCalendar()` : un bloc par
	 * mois, une case par date, et le compte des dates cochées au-dessus, que le script réécrit à chaque
	 * case (`AmapDistribution.updateHolderCount()`).
	 *
	 * Chaque case dit si elle est une date du rythme (`data-rhythm`) : le script en déduit les gestes du
	 * bureau, une date du rythme décochée ou une date en plus, que le calendrier redemandé garde.
	 *
	 * Une date dont le producteur a annulé ou reporté la livraison reste cochée et ne se décoche pas :
	 * ses paniers sont déjà déduits ou servis ailleurs. Une date où un adhérent a un panier non plus :
	 * il lui est dû. La synchronisation les garde (`DistributionHolderLib::synchronizeByProducer()`),
	 * et l'icône de la case dit la cause (`shop\DateUi::getDateIcon()`) : une livraison annulée comme
	 * une date annulée de la boutique, un report et un panier comme une date qui ne se change pas.
	 *
	 * Sans `postEmpty` : tout décocher ne poste rien, `POST('distributions', 'array')` rend un tableau
	 * vide, et la synchronisation le lit comme « ce producteur ne tient plus rien dans la période ». Le
	 * champ caché y ajouterait une valeur vide, que l'étape `designable` refuserait. Régime déclaré
	 * dans `framework/util/test/CheckboxesEmpty.t.php`.
	 */
	public function getHolderCalendar(array $calendar): string {

		if($calendar['months'] === []) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucune distribution dans cette période"),
				s("La dernière distribution de l'AMAP a lieu le {date}.", ['date' => \util\DateUi::textual($calendar['last'], \util\DateUi::DATE)]),
				attributes: ['class' => 'mt-1']
			);

		}

		$form = new \util\FormUi();

		// Le compte se tient à jour à chaque case (`AmapDistribution.updateHolderCount()`) : le total, lui, ne
		// change qu'avec la période, qui redessine tout le calendrier.
		$labels = [
			'none' => s("Aucune distribution choisie sur {total}", ['total' => $calendar['total']]),
			'singular' => s("{value} distribution choisie sur {total}", ['value' => '{value}', 'total' => $calendar['total']]),
			'plural' => s("{value} distributions choisies sur {total}", ['value' => '{value}', 'total' => $calendar['total']])
		];

		// Les liens cochent les dates non verrouillées (`open`), comme ceux de « Poser les dates »
		// (`shop\DateUi::getCalendarCheckAll()`) : le rythme ne recoche pas une date décochée à la main.
		$h = \main\DesignUi::getTitle(
			NULL,
			'<h4 id="amap-producer-holder-count" data-label-none="'.$labels['none'].'" data-label-singular="'.$labels['singular'].'" data-label-plural="'.$labels['plural'].'">'.
				(($calendar['checked'] === 0) ? $labels['none'] : p("{value} distribution choisie sur {total}", "{value} distributions choisies sur {total}", $calendar['checked'], ['total' => $calendar['total']])).
			'</h4>',
			\shop\DateUi::hasCheckAll($calendar['open']) ? \shop\DateUi::getCalendarCheckAll('distributions[]') : '',
			'mt-2'
		);

		$h .= '<div class="util-dates">';

			foreach($calendar['months'] as $month => $distributions) {

				$h .= '<div class="util-dates-month">';
					$h .= '<div class="util-label mb-1">'.\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR).'</div>';
					$h .= '<div class="util-dates-grid">';

						foreach($distributions as $distribution => ['weekday' => $weekday, 'day' => $day, 'isRhythm' => $isRhythm, 'isLocked' => $isLocked, 'lock' => $lock, 'isChecked' => $isChecked]) {

							$icon = \shop\DateUi::getDateIcon(match($lock) {
								DistributionHolder::CANCELED => \shop\DateUi::DATE_CANCELED,
								DistributionHolder::POSTPONED, DistributionHolder::ACTIVE => \shop\DateUi::DATE_LOCKED,
								NULL => NULL
							});

							$label = \main\DesignUi::getDateLabel($weekday, $day, $icon);

							$h .= $form->checkbox('distributions[]', $distribution, [
								'checked' => $isChecked,
								'disabled' => $isLocked ? TRUE : NULL,
								'data-rhythm' => $isRhythm ? '1' : NULL,
								'callbackFieldAttributes' => [
									'class' => 'util-date'
								],
								'callbackLabel' => fn($input) => $input.$label
							]);

						}

					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public static function getHeldBlockId(Producer $eProducer): string {
		return 'amap-producer-held-'.$eProducer['id'];
	}

	/**
	 * « Les distributions qu'il livre », sur la fiche du producteur vue du bureau (`ProducerUi::getSheet()`,
	 * comme `ContractUi::getSheetBlock()`) : un bloc de dates, donc porté ici plutôt que par `ProducerUi`.
	 *
	 * Le titre et son geste s'écrivent avec ou sans date, comme ceux des contrats : le bloc vide ne
	 * fait que dire ce qui manque sous le titre, et l'identifiant porté par l'enveloppe laisse la
	 * réponse de « Choisir les dates » (`view/producer.v.php`) remplacer le tout dans les deux cas.
	 *
	 * Sous le titre, le calendrier du producteur (`getHeldMonths()`), et non un résumé de ses dates :
	 * les deux côtés lisent ses dates de la même façon (décidé le 2026-11-22). `$months` vient de
	 * `DistributionLib::getHeldMonths()`, que `page/producer.p.php` prépare comme l'écran du producteur.
	 *
	 * « Choisir les dates » ne s'offre que sur une AMAP qui a des distributions à venir
	 * (`Producer::acceptUpdateDates()`), et le bloc dit alors qu'il n'y a rien à choisir.
	 */
	public function getHeldBlock(Producer $eProducer, \Collection $cDistributionHeld, array $months): string {

		$update = $eProducer->assertUpdateDates();

		$h = '<div id="'.self::getHeldBlockId($eProducer).'">';

			$h .= \main\DesignUi::getTitle('h3', s("Les distributions qu'il livre").' '.\main\DesignUi::getCounter($cDistributionHeld->count()), $update ? '<a href="'.self::urlUpdateHolder($eProducer).'" class="btn btn-outline-primary">'.\Asset::icon('calendar-check').' '.s("Choisir les dates").'</a>' : '', 'mt-2');

			if($eProducer['distributionsDesignable'] === 0) {
				$h .= \main\DesignUi::getBlockEmpty(s("Aucune distribution à venir"), s("Ce producteur choisira les siennes quand l'AMAP en aura posé."));
			} else if($cDistributionHeld->empty()) {
				$h .= self::getHeldBlockEmpty($update);
			} else {
				$h .= $this->getHeldMonths($eProducer, $months, Contract::AMAP);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bloc de la fiche quand le producteur ne tient aucune date : il les choisit depuis son espace,
	 * et qui peut ouvrir le panneau lit qu'il peut aussi les choisir pour lui (décidé le 2026-11-20).
	 */
	protected static function getHeldBlockEmpty(bool $update): string {

		$text = s("Il les choisit depuis son espace.");

		if($update) {
			$text .= ' '.s("Vous pouvez aussi les choisir pour lui.");
		}

		return \main\DesignUi::getBlockEmpty(s("Ce producteur ne livre aucune des distributions à venir"), $text);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Distribution::model()->describer($property, [
			'slotStart' => s("Créneau")
		]);

		switch($property) {

			// Les deux heures dans un seul groupe, nommé pour les deux : un refus sur l'une ou l'autre
			// se pose sur lui. La colonne rend « 18:00:00 », que Firefox affiche avec ses secondes.
			// Forme reprise de `shop\PointUi`, dont ce créneau est la surcharge.
			case 'slotStart' :

				$d->wrapper = 'slotStart slotEnd';
				$d->field = fn(\util\FormUi $form, Distribution $e) => $form->inputGroup(
					$form->addon(s("de")).
					$form->time('slotStart', ($e['slotStart'] === NULL) ? NULL : substr($e['slotStart'], 0, 5)).
					$form->addon(s("à")).
					$form->time('slotEnd', ($e['slotEnd'] === NULL) ? NULL : substr($e['slotEnd'], 0, 5))
				);

				break;

		}

		return $d;

	}

}
?>
