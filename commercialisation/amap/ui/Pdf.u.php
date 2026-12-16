<?php
namespace amap;

/**
 * Les documents de l'AMAP en A4 sur la charte PDF du produit (`main\PdfUi`) : l'engagement d'une
 * souscription signée (G3, morceau 2) et le pointage d'une échéance.
 *
 * Ils se fabriquent à la demande et se lisent donc à jour : une absence posée après la signature
 * change les dates, et en déduction le montant et les échéances ; un règlement noté après
 * l'impression change le pointage. C'est pourquoi ils portent la date du jour où ils sont édités, et
 * pourquoi l'engagement ne part jamais joint à un courriel (règle 6 du cadrage G3).
 */
class PdfUi {

	public function __construct() {

		\Asset::css('amap', 'engagement.css');

	}

	public static function urlEngagement(Subscription $eSubscription): string {
		return '/amap/subscription:engagement?id='.$eSubscription['id'];
	}

	public static function getEngagementFilename(Subscription $eSubscription): string {
		return s("engagement-{value}", $eSubscription['id']).'.pdf';
	}

	/** Le pointage d'une échéance, filtré sur un moyen quand la page l'est (`SubscriptionPaymentLib::filterByMethod()`). */
	public static function urlPointage(Producer $eProducer, string $date, \payment\Method $eMethod = new \payment\Method()): string {
		return '/amap/subscriptionPayment:pdf?id='.$eProducer['id'].'&date='.$date.($eMethod->empty() ? '' : '&method='.$eMethod['id']);
	}

	public static function getPointageFilename(string $date): string {
		return s("pointage-{value}", $date).'.pdf';
	}

	/**
	 * `$cSubscriptionDistribution` et `$cSubscriptionPayment` arrivent préparés comme pour la fiche
	 * (`page/subscription.p.php`, `$prepareFigures`) : les montants des échéances sont ceux qu'elle
	 * affiche, et non un second calcul qui pourrait s'en écarter.
	 */
	public function getEngagement(Subscription $eSubscription, \Collection $cSubscriptionDistribution, \Collection $cSubscriptionPayment, string $date): string {

		$eContract = $eSubscription['contract'];
		$eStructureProducer = $eContract['producer']['producer'];
		$eStructureAmap = $eContract['producer']['amap'];

		$h = \main\PdfUi::getPage();

		$h .= '<div class="amap-engagement">';

			$h .= \main\PdfUi::getHeader();
			$h .= \main\PdfUi::getStructure(
				$eStructureProducer,
				s("Engagement · {value}", $eContract['name']),
				encode($eStructureAmap['name']).' · '.encode($eSubscription['customer']->getName())
			);

			$h .= '<p class="pdf-lede">';
				$h .= s("Entre {producer}, producteur, et {customer}, adhérent de {amap}.", [
					'producer' => '<b>'.encode($eStructureProducer['name']).'</b>',
					'customer' => '<b>'.encode($eSubscription['customer']->getName()).'</b>',
					'amap' => '<b>'.encode($eStructureAmap['name']).'</b>'
				]);
				$h .= ' '.s("Souscription signée le {value}.", \util\DateUi::textual($eSubscription['signedAt'], \util\DateUi::DATE));
			$h .= '</p>';

			$figureAmount = [\util\TextUi::money($eSubscription['amountShown']), ($eSubscription['status'] === Subscription::CANCELED) ? s("montant dû") : s("montant du contrat")];

			// Une commande par date n'a pas de prix de la distribution : chaque date porte ses produits,
			// listés plus bas, chacun à son prix figé.
			$h .= \main\PdfUi::getFigures(match($eContract['profile']) {
				Contract::SEASON_BASKET => [
					$figureAmount,
					[(string)$eSubscription['billedDistributions'], p("distribution", "distributions", $eSubscription['billedDistributions'])],
					[\util\TextUi::money($eSubscription['amountDistributionShown']), s("la distribution, prix figé")]
				],
				Contract::ORDER_BY_DATE => [
					$figureAmount,
					[(string)$eSubscription['billedDistributions'], s("distributions commandées")]
				]
			});

			// Une souscription résiliée avant sa première distribution finit le jour où elle commençait,
			// sans en avoir pris aucune : ses lignes le disent, et non sa date de fin.
			if($eSubscription['status'] === Subscription::CANCELED) {
				$h .= '<p>'.($cSubscriptionDistribution->empty()
					? s("Souscription résiliée le {date}, avant sa première distribution. Aucune distribution n'a été prise.", [
						'date' => \util\DateUi::textual($eSubscription['canceledAt'], \util\DateUi::DATE)
					])
					: s("Souscription résiliée le {date}. Les distributions sont prises jusqu'au {endAt}.", [
						'date' => \util\DateUi::textual($eSubscription['canceledAt'], \util\DateUi::DATE),
						'endAt' => \util\DateUi::textual($eSubscription['endAt'], \util\DateUi::DATE)
					])
				).'</p>';
			}

			$h .= $this->getEngagementFacts($eSubscription);
			$h .= $this->getEngagementDistributions($eSubscription, $cSubscriptionDistribution);
			$h .= $this->getEngagementPayment($eSubscription, $cSubscriptionPayment);

			if($eContract['conditions'] !== NULL) {
				$h .= '<h2>'.s("Conditions particulières du contrat").'</h2>';
				$h .= new \editor\EditorUi()->value($eContract['conditions']);
			}

			$h .= $this->getEngagementSignature($eSubscription);

			$h .= \main\PdfUi::getFooter($eStructureProducer, s("Document d'engagement, état au {value}", \util\DateUi::textual($date, \util\DateUi::DATE)));

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une commande par date dit ce qu'elle commande sur la saison, produit par produit
	 * (`SubscriptionDistributionLib::fillInContract()`), et son montant sans calcul : il est la somme
	 * de ses cases, que la liste des distributions détaille.
	 */
	protected function getEngagementFacts(Subscription $eSubscription): string {

		$period = [s("Période"), s("du {startAt} au {endAt}", [
			'startAt' => \util\DateUi::textual($eSubscription['startAt'], \util\DateUi::DATE),
			'endAt' => \util\DateUi::textual($eSubscription['endAt'], \util\DateUi::DATE)
		])];

		if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$facts = [
				[s("Commande"), SubscriptionUi::getOrderedProducts($eSubscription['cSubscriptionDistributionProductSeason'])],
				[s("Prix"), $this->getOrderedPrices($eSubscription['cSubscriptionDistributionProductSeason'])],
				[s("Point de retrait"), encode($eSubscription['shopPoint']['name'])],
				$period,
				[s("Montant"), '<b>'.\util\TextUi::money($eSubscription['amountShown']).'</b>']
			];

		} else {

			$facts = [
				[s("Produit"), SubscriptionUi::getFormula($eSubscription)],
				[s("Prix de la distribution"), s("{value}, figé à la signature", \util\TextUi::money($eSubscription['amountDistributionShown']))],
				[s("Point de retrait"), encode($eSubscription['shopPoint']['name'])],
				$period,
				// Le calcul ne précède le montant que s'il retombe dessus au centime (`SubscriptionLib::fillAmounts()`).
				[s("Montant"), ($eSubscription['calculationShown'] ? $eSubscription['billedDistributions'].'&nbsp;×&nbsp;'.\util\TextUi::money($eSubscription['amountDistributionShown']).' = ' : '').'<b>'.\util\TextUi::money($eSubscription['amountShown']).'</b>']
			];

		}

		if($eSubscription['customerSecond']->notEmpty()) {
			$facts[] = [s("Second adhérent"), encode($eSubscription['customerSecond']->getName())];
		}

		$h = '<h2>'.s("La souscription").'</h2>';

		$h .= '<table class="tr-even amap-engagement-facts">';
			$h .= '<tbody>';
				foreach($facts as [$label, $value]) {
					$h .= '<tr>';
						$h .= '<td>'.$label.'</td>';
						$h .= '<td>'.$value.'</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Le prix de chaque produit commandé, figé à sa première commande, dans l'ordre de la grille.
	 */
	protected function getOrderedPrices(\Collection $cSubscriptionDistributionProduct): string {

		$prices = [];

		foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {
			$prices[] = s("{product} à {price}", [
				'product' => encode($eSubscriptionDistributionProduct['product']['name']),
				'price' => \util\TextUi::money($eSubscriptionDistributionProduct['unitPrice'])
			]);
		}

		return s("{value}, figés à la commande", implode(', ', $prices));

	}

	/**
	 * Toutes les dates de la souscription, mois par mois et dans l'ordre de la fiche
	 * (`SubscriptionUi::getCommittedGrid()`), et ce qu'il advient de
	 * celles qui ne sont pas servies telles quelles. Une date d'absence est barrée, et son mot dit le
	 * report quand il y en a un. Une date d'une commande par date liste ses produits en tête de ses
	 * mots.
	 */
	protected function getEngagementDistributions(Subscription $eSubscription, \Collection $cSubscriptionDistribution): string {

		if($cSubscriptionDistribution->empty()) {
			return '';
		}

		$months = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$months[substr($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'], 0, 7)][] = $eSubscriptionDistribution;
		}

		$h = '<h2>'.s("Les distributions").'</h2>';

		$h .= '<div class="amap-engagement-months">';

			foreach($months as $month => $lines) {

				$h .= '<div class="amap-engagement-month">';
					$h .= '<div class="util-label">'.\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR).'</div>';

					foreach($lines as $eSubscriptionDistribution) {
						$h .= $this->getEngagementDistribution($eSubscription, $eSubscriptionDistribution);
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getEngagementDistribution(Subscription $eSubscription, SubscriptionDistribution $eSubscriptionDistribution): string {

		$day = DistributionUi::getDistributionTitle($eSubscriptionDistribution['distribution']);

		$absent = ($eSubscriptionDistribution['status'] === SubscriptionDistribution::ABSENT);

		$notes = [];

		if($eSubscriptionDistribution['cSubscriptionDistributionProduct']->notEmpty()) {
			$notes[] = SubscriptionUi::getOrderedProducts($eSubscriptionDistribution['cSubscriptionDistributionProduct']);
		}

		// « Hors période » ne nomme que la date que la période du contrat laisse dehors : une livraison
		// que le producteur annule sort aussi du contrat, et se nomme par sa cause plus bas.
		if($eSubscriptionDistribution['distribution']['status'] === Distribution::CANCELED) {
			$notes[] = s("annulée");
		} else if(
			$eSubscriptionDistribution['inContract'] === FALSE and
			$eSubscriptionDistribution['shownWithdrawn'] === FALSE
		) {
			$notes[] = s("hors période");
		}

		$advanced = $eSubscriptionDistribution['advanced'];

		// Une date d'accueil que le producteur n'a pas encore acceptée ne se nomme pas (G9-21 T2).
		if(
			$eSubscriptionDistribution['distribution']['status'] === Distribution::ACTIVE and
			$eSubscriptionDistribution['shownWithdrawn']
		) {
			// Une date que le producteur ne livre plus, ou qu'aucune vente ne sert plus, se lit comme sur la fiche
			// (`SubscriptionUi::getMemberBasket()`), avant tout autre état : la cause de son badge, puis
			// la déduction seulement quand la fiche la chiffre (`amountWithdrawn`).
			$notes[] = lcfirst(SubscriptionDistributionUi::getWithdrawnBy($eSubscriptionDistribution));
			if($eSubscriptionDistribution['amountWithdrawn'] > 0) {
				$notes[] = match($eSubscription['contract']['profile']) {
					Contract::SEASON_BASKET => s("distribution déduite"),
					Contract::ORDER_BY_DATE => s("commande déduite")
				};
			}
		} else if($eSubscriptionDistribution['status'] === SubscriptionDistribution::DEDUCTED) {
			// Un panier déduit porte toujours la date qui devait l'accueillir avant d'être retirée.
			$host = lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistribution['postponedTo']));
			$notes[] = $advanced ? s("panier avancé au {value} puis déduit", $host) : s("panier reporté au {value} puis déduit", $host);
		} else if($absent) {
			if($eSubscriptionDistribution['postponedTo']->empty()) {
				$notes[] = s("absence");
			} else if($eSubscriptionDistribution['shownWithdrawn']) {
				// Sortie du contrat avec sa date, l'absence ne sert plus son report
				// (`SubscriptionDistribution::getDistributionServed()`), et la déduction ne se dit que si la
				// fiche la chiffre (`amountWithdrawn`). Toujours d'un panier : une absence ne se pose pas
				// sur une commande par date (`Subscription::acceptAbsent()`).
				if($eSubscriptionDistribution['amountWithdrawn'] > 0) {
					$notes[] = s("distribution déduite");
				}
			} else if($eSubscriptionDistribution->isPostponedToProposed()) {
				$notes[] = s("absence, report proposé");
			} else {
				$host = lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistribution['postponedTo']));
				$notes[] = $advanced ? s("absence, panier avancé au {value}", $host) : s("absence, panier reporté au {value}", $host);
			}
		} else if(
			$eSubscriptionDistribution['postponedTo']->notEmpty() and
			$eSubscriptionDistribution->isPostponedToProposed()
		) {
			$notes[] = s("report proposé");
		} else if($eSubscriptionDistribution['postponedTo']->notEmpty()) {
			// Sur une distribution annulée, « annulée » est déjà noté et le report est celui du bureau.
			$host = lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistribution['postponedTo']));

			if($eSubscriptionDistribution['distribution']['status'] === Distribution::CANCELED) {
				$notes[] = $advanced ? s("panier avancé au {value}", $host) : s("panier reporté au {value}", $host);
			} else {
				$notes[] = $advanced ? s("panier avancé par le producteur au {value}", $host) : s("panier reporté par le producteur au {value}", $host);
			}
		}

		if($eSubscriptionDistribution['eSubscriptionDistributionHosted']->notEmpty()) {
			$notes[] = s("et le panier du {value}", lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistribution['eSubscriptionDistributionHosted']['distribution'])));
		}

		$h = '<div class="amap-engagement-day">';
			$h .= $absent ? '<span class="util-strikethrough">'.$day.'</span>' : $day;
			if($notes !== []) {
				$h .= ' <span class="color-muted">'.implode(', ', $notes).'</span>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les échéances du document, une date et un montant par ligne.
	 *
	 * @param array<array{string, ?float}> $dues
	 */
	protected function getEngagementDues(array $dues): string {

		$h = '<table class="tr-even amap-engagement-payments">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Échéance").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($dues as [$dueAt, $amount]) {

					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::textual($dueAt, \util\DateUi::DATE).'</td>';
						$h .= '<td class="text-end">'.SubscriptionUi::getAmountPlanned($amount).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * La phrase du mode, celle de la fiche de l'adhérent, puisque c'est sur ce document qu'il
	 * s'engage sur la façon dont il règle (D3). Puis les échéances telles que la fiche les affiche,
	 * quand il y a un échéancier (`SubscriptionPaymentLib::isScheduled()`), en un tableau à deux
	 * colonnes, les moyens acceptés, l'ordre du chèque tel que le producteur l'a écrit sur le
	 * contrat, et l'IBAN et le libellé du virement quand l'adhérent règle par virement
	 * (`Contract::hasPaymentTransfer()`). Le libellé des moyens tient au-dessus de leur liste, sans tournure « libellé : valeur ».
	 */
	protected function getEngagementPayment(Subscription $eSubscription, \Collection $cSubscriptionPayment): string {

		$eContract = $eSubscription['contract'];

		$h = '<h2>'.s("Le règlement").'</h2>';

		$h .= '<p>'.SubscriptionUi::getPaymentModeForCustomer($eSubscription['paymentModeEffective'], $eSubscription['invoicingEffective'], $eContract['walletOnline']).'</p>';

		if($eSubscription['scheduled'] and $cSubscriptionPayment->notEmpty()) {
			$h .= $this->getEngagementDues($cSubscriptionPayment->makeArray(fn(SubscriptionPayment $eSubscriptionPayment) => [$eSubscriptionPayment['dueAt'], $eSubscriptionPayment['amount']]));
		}

		$isWallet = ($eSubscription['paymentModeEffective'] === Contract::WALLET);

		if($eContract['cMethodAccepted']->notEmpty()) {
			$h .= '<p>'.($isWallet ? s("Moyens de recharge acceptés") : s("Moyens acceptés")).'<br/><b>'.ContractUi::getPaymentMethods($eContract['cMethodAccepted']).'</b></p>';
		}

		if($eContract['paymentCheckOrder'] !== NULL) {
			$h .= '<p>'.s("Chèque à l'ordre de {value}.", '<b>'.encode($eContract['paymentCheckOrder']).'</b>').'</p>';
		}

		if($eContract->hasPaymentTransfer($eSubscription['paymentModeEffective'])) {
			$h .= '<p>'.s("IBAN").'<br/><b>'.encode(MembershipUi::getIban($eContract['paymentIban'])).'</b></p>';
			$h .= '<p>'.s("Libellé du virement").'<br/><b>'.encode(MembershipUi::getTransferLabel($eContract['paymentTransferLabel'], $eSubscription['customer'])).'</b></p>';
		}

		return $h;

	}

	/**
	 * Ce que l'adhérent a coché en signant. Les deux cases sont exigées par la signature
	 * (`Subscription::properties()`), donc une souscription signée les porte toutes les deux ; le
	 * document les lit quand même sur la ligne, pour ne rien affirmer que la base ne dise. Sur un
	 * contrat sans conditions particulières, la case reste cochée mais n'engage sur aucun texte :
	 * le document ne la rapporte pas.
	 */
	protected function getEngagementSignature(Subscription $eSubscription): string {

		$h = '<h2>'.s("La signature").'</h2>';

		$h .= '<p>'.s("Signée en ligne le {date} à {time}.", [
			'date' => \util\DateUi::textual($eSubscription['signedAt'], \util\DateUi::DATE),
			'time' => \util\DateUi::numeric($eSubscription['signedAt'], \util\DateUi::TIME_HOUR_MINUTE)
		]).'</p>';

		if($eSubscription['acceptConditions'] and $eSubscription['contract']['conditions'] !== NULL) {
			$h .= '<p>'.\Asset::icon('check-square').' '.s("L'adhérent accepte les conditions particulières du contrat.").'</p>';
		}

		// L'adresse est absolue : le document se lit hors du site, téléchargé ou imprimé. Charte
		// éteinte, ce qui a été signé reste dit, sans lien vers une page fermée.
		if($eSubscription['acceptCharter']) {
			$h .= '<p>'.\Asset::icon('check-square').' '.($eSubscription['hasCharter']
				? s("L'adhérent a lu la <link>charte de l'AMAP</link>.", ['link' => '<a href="'.ConfigurationUi::urlCharterAbsolute($eSubscription['contract']['producer']['amap']).'" target="_blank">'])
				: s("L'adhérent a lu la charte de l'AMAP.")).'</p>';
		}

		return $h;

	}

	/**
	 * Le pointage d'une échéance, ce que le producteur a sous les yeux quand il range les chèques de la
	 * date : les échéances réglées, puis celles à régler, chacune avec son adhérent et son contrat,
	 * comme la page de l'échéance les lit (`SubscriptionPaymentLib::getByDate()`), les compte
	 * (`getDateFigures()`) et les sépare (`splitByPaid()`). Le contrat reste sur chaque rang même
	 * quand la date n'en porte qu'un : le papier circule sans l'écran qui le situe. Le retard est le
	 * même pour toutes les échéances de la date, il se dit une fois, sur la ligne du total. Une partie
	 * vide ne s'imprime pas. Filtré sur un moyen (`$eMethod`, `SubscriptionPaymentLib::filterByMethod()`),
	 * le document le dit sous son titre, pour qu'on ne le prenne pas pour toute l'échéance.
	 */
	public function getPointage(Producer $eProducer, string $date, bool $withYear, \Collection $cSubscriptionPaymentPaid, \Collection $cSubscriptionPaymentDue, array $figures, string $today, \payment\Method $eMethod = new \payment\Method()): string {

		\Asset::css('amap', 'sheet.css');

		$h = \main\PdfUi::getPage();

		$h .= '<div class="amap-sheet-pdf amap-sheet-pdf-summary">';

			$h .= \main\PdfUi::getHeader();
			$h .= \main\PdfUi::getStructure(
				$eProducer['producer'],
				s("Pointage de l'échéance du {value}", DistributionUi::getDayInSentence($date, $withYear)),
				implode(' · ', [
					encode($eProducer['amap']['name']),
					...($eMethod->empty() ? [] : [s("règlements par {value} seuls", \payment\MethodUi::getNameInSentence($eMethod))]),
					s("imprimé le {value}", \util\DateUi::numeric($today, \util\DateUi::DATE))
				])
			);

			$h .= '<p class="pdf-lede">'.s("Règlements reçus et règlements à régler. Le dépôt en banque n'y figure pas.").'</p>';

			if($cSubscriptionPaymentPaid->notEmpty()) {

				$h .= '<h3>'.s("Réglées").'</h3>';
				$h .= $this->getPointageTable(
					$cSubscriptionPaymentPaid,
					TRUE,
					p("{value} échéance", "{value} échéances", $figures['paidCount']),
					$figures['paid']
				);

			}

			if($cSubscriptionPaymentDue->notEmpty()) {

				$count = p("{value} échéance", "{value} échéances", $figures['dueCount']);

				if($figures['late'] > 0) {
					$count .= ' · '.p("{value} jour de retard", "{value} jours de retard", $figures['late']);
				}

				$h .= '<h3>'.s("À régler").'</h3>';
				$h .= $this->getPointageTable($cSubscriptionPaymentDue, FALSE, $count, $figures['due']);

			}

			$h .= \main\PdfUi::getFooter($eProducer['producer'], s("Pointage d'une échéance"));

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une partie du pointage. Les deux parties partagent la même grille (`colgroup`, `sheet.css`), pour
	 * pointer en descendant la page : « À régler » garde la place de la colonne Règlement, vide et sans
	 * entête. Les échéances réglées disent leur moyen et leur réception comme la page
	 * (`SubscriptionPaymentUi::getPaid()`). `$count` est du HTML.
	 */
	protected function getPointageTable(\Collection $cSubscriptionPayment, bool $paid, string $count, float $total): string {

		$h = '<table class="tr-even td-vertical-align-top amap-sheet-pdf-table amap-pointage-pdf-table">';

			$h .= '<colgroup>';
				$h .= '<col class="amap-pointage-pdf-member"/>';
				$h .= '<col class="amap-pointage-pdf-contract"/>';
				$h .= '<col/>';
				$h .= '<col class="amap-pointage-pdf-amount"/>';
			$h .= '</colgroup>';

			$h .= '<thead><tr>';
				$h .= '<th>'.s("Adhérent").'</th>';
				$h .= '<th>'.s("Contrat").'</th>';
				$h .= '<th>'.($paid ? s("Règlement") : '').'</th>';
				$h .= '<th class="text-end">'.s("Montant").'</th>';
			$h .= '</tr></thead>';

			$h .= '<tbody>';

				foreach($cSubscriptionPayment as $eSubscriptionPayment) {

					$h .= '<tr>';
						$h .= '<td>'.encode($eSubscriptionPayment['subscription']['customer']->getName()).'</td>';
						$h .= '<td>'.encode($eSubscriptionPayment['subscription']['contract']['name']).'</td>';
						$h .= '<td>'.($paid ? SubscriptionPaymentUi::getPaid($eSubscriptionPayment) : '').'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($eSubscriptionPayment['amount']).'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr>';
					$h .= '<td colspan="3"><b>'.$count.'</b></td>';
					$h .= '<td class="text-end"><b>'.\util\TextUi::money($total).'</b></td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

}
?>
