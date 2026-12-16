<?php
namespace amap;

/**
 * Le solde d'un contrat : ce qui reste ouvert avant de l'archiver, puis l'onglet Bilan du contrat
 * archivé (planche glacon-9 thème 6, cadre « Le bilan de saison du producteur », sans la saison), et
 * le panneau qui exporte le bilan d'une période (planche distributions-bureau du chantier sans saison).
 */
class BalanceUi {

	public function __construct() {
		\Asset::css('amap', 'distribution.css');
	}

	public static function urlPeriod(\structure\Structure $eStructure): string {
		return '/amap/csv:period?id='.$eStructure['id'];
	}

	/**
	 * Le panneau de l'export : deux bornes, celles de l'année du bilan (`BalanceLib::getPeriodDefault()`),
	 * que le bureau change à sa guise. Le formulaire part en GET et télécharge sans fermer le panneau,
	 * pour exporter une autre période dans la foulée.
	 */
	public function getPeriod(\structure\Structure $eStructure, string $startAt, string $endAt): \Panel {

		$form = new \util\FormUi();

		// L'AMAP dans l'adresse, que l'envoi garde : sans les bornes, l'adresse exporte la période proposée.
		// Aucune classe qui ferme le panneau après le téléchargement, à la différence du relevé bancaire
		// (`BankStatement`) : le bureau exporte souvent plusieurs périodes de suite.
		$dialogOpen = $form->openAjax('/amap/csv:exportPeriod?id='.$eStructure['id'], [
			'method' => 'get',
			'class' => 'panel-dialog',
			'data-ajax-download' => ''
		]);

		$period = $form->inputGroup(
			$form->addon(s("Du")).
			$form->date('startAt', $startAt).
			$form->addon(s("au")).
			$form->date('endAt', $endAt)
		);

		$h = $form->group(s("Période"), $period, ['data-wrapper' => 'startAt endAt']);

		$h .= \util\FormUi::info(s("Une ligne par contrat qui livre entre ces deux dates, avec le montant souscrit par ses adhérents pour tout le contrat et la part de ce montant calculée au prorata du nombre de distributions comprises entre elles."));

		$h .= $form->group(content: $form->submit(\Asset::icon('download').' '.s("Exporter le bilan"), ['data-waiter' => s("Export en cours...")]));

		return new \Panel(
			id: 'panel-amap-balance-period',
			title: s("Exporter le bilan"),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h
		);

	}

	/**
	 * Ce qui reste ouvert sur le contrat (`BalanceLib::getOpenByContract()`), une rangée par point,
	 * dans l'ordre où il se règle, et rien quand tout est soldé. Chaque rangée dit ce qui manque, en
	 * gras, et qui, en annotation. Un montant dû sur ce qui est déjà livré est un retard : il prend
	 * l'encre d'alerte, sans fond. Les ventes d'un adhérent tiennent en une rangée, et les ventes comme
	 * les échéances portent leurs jours sous les adhérents, à la même place.
	 *
	 * Le lien de la cagnotte mène à l'écran des cagnottes du côté `$side`.
	 */
	public function getOpenTable(Contract $eContract, array $open, string $side): string {

		$eContract->expects(['producer' => ['amap', 'producer']]);

		$urlWallets = match($side) {
			Contract::AMAP => SubscriptionPaymentUi::urlAmap($eContract['producer']['amap']),
			Contract::PRODUCER => SubscriptionPaymentUi::url($eContract['producer']['producer'], $eContract['producer'])
		};

		$rows = [];

		foreach($open['cCustomerUnpaid'] as $eCustomer) {
			$rows[] = self::getLate($eCustomer['unpaid'], $urlWallets).' <span class="color-muted">'.s("réglable après").'</span>'.
				'<div class="util-annotation">'.encode($eCustomer->getName()).'</div>';
		}

		foreach($open['salesUnpaidByCustomer'] as $group) {
			$rows[] = p("{amount} de vente livrée", "{amount} de ventes livrées", $group['sales'], ['amount' => self::getLate($group['amount'])]).
				'<div class="util-annotation">'.encode($group['eCustomer']->getName()).'</div>'.
				self::getDays($group['dateFirst'], $group['dateLast']);
		}

		foreach($open['scheduledUnpaidByProducer'] as $group) {
			$rows[] = p("{amount} d'échéance échue", "{amount} d'échéances échues", $group['payments'], ['amount' => self::getLate($group['amount'])]).
				self::getCustomers($group['items'], fn(array $item) => \util\TextUi::money($item['amount'])).
				self::getDays($group['dateFirst'], $group['dateLast']);
		}

		foreach($open['notCollectedByProducer'] as $group) {
			$rows[] = p("<b>{value}</b> livraison non retirée", "<b>{value}</b> livraisons non retirées", $group['baskets']).
				self::getCustomers($group['items'], fn(array $item) => $item['baskets']);
		}

		foreach($open['cDistributionHolderProposed'] as $eDistributionHolder) {
			$rows[] = s("Distribution du {day} proposée, sans réponse", ['day' => '<b>'.self::getDay($eDistributionHolder['distribution']['shopDate']['deliveryDate']).'</b>']).
				'<div class="util-annotation">'.encode($eDistributionHolder['producer']['producer']['name']).'</div>';
		}

		if($rows === []) {
			return '';
		}

		$h = '<div class="util-table util-table-middle util-table-stack amap-contract-archive mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Manque").'</div>';
			$h .= '</div>';

			foreach($rows as $row) {
				$h .= '<div class="util-table-row">';
					$h .= '<div>'.$row.'</div>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un montant dû sur ce qui est déjà livré : le retard, à l'encre d'alerte et en gras. Le lien, quand
	 * le montant en porte un, se pose dans l'encre, dont la règle du socle (`.util-text-state a:not(.btn)`) le
	 * colore et le souligne.
	 */
	protected static function getLate(float $amount, ?string $url = NULL): string {

		$amount = \util\TextUi::money($amount);

		return '<b class="util-text-state util-deck-accent-warning">'.($url === NULL ? $amount : '<a href="'.$url.'">'.$amount.'</a>').'</b>';

	}

	/**
	 * Les adhérents d'une rangée groupée, en annotation : « Agathe BONNET (165,00 €) et Camille DUFOUR
	 * (165,00 €) ». Seul, l'adhérent porte ce que dit la rangée ; à plusieurs, chacun suit de sa part
	 * (`$part`).
	 */
	protected static function getCustomers(array $items, \Closure $part): string {

		$customers = array_map(fn(array $item) => (count($items) === 1)
			? encode($item['eCustomer']->getName())
			: s("{customer} ({part})", ['customer' => encode($item['eCustomer']->getName()), 'part' => $part($item)]), $items);

		return '<div class="util-annotation">'.SubscriptionPaymentUi::getList($customers).'</div>';

	}

	/** Les jours d'une rangée de ventes ou d'échéances, sous les adhérents : le seul, ou le premier et le dernier. */
	protected static function getDays(string $dateFirst, string $dateLast): string {

		$days = ($dateFirst === $dateLast)
			? s("le {day}", ['day' => self::getDay($dateFirst)])
			: s("du {day} au {last}", ['day' => self::getDay($dateFirst), 'last' => self::getDay($dateLast)]);

		return '<div class="util-annotation">'.$days.'</div>';

	}

	/** « jeudi 21/01/2027 », l'année toujours portée : un contrat peut passer le 1er janvier. */
	protected static function getDay(string $date): string {
		return lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($date)))).' '.\util\DateUi::numeric($date, \util\DateUi::DATE);
	}

	/**
	 * L'onglet Bilan d'un contrat archivé (`BalanceLib::hasByContract()`), lu par le producteur comme
	 * par le collectif : le contrat et sa période, les chiffres, une ligne par adhérent, puis ce qui a
	 * changé dans le calendrier.
	 *
	 * Au téléphone, chaque adhérent se lit en carte : son nom et sa formule, puis ce qui est livré, la
	 * cagnotte et « Ce qui reste », chacun précédé de son nom de colonne. La colonne de la cagnotte ne
	 * paraît que pour qui lit les cagnottes (`Contract::canReadWallets()`).
	 */
	public function getProducerBalance(Contract $eContract, array $balance): string {

		$eContract->expects(['id', 'profile', 'startAt', 'endAt', 'producer' => ['amap' => ['name']]]);

		$h = \main\DesignUi::getTitle(
			NULL,
			'<div><span class="badge badge-neutral">'.s("Contrat archivé").'</span> '.s("Livré à {amap} du {start} au {end}.", [
				'amap' => encode($eContract['producer']['amap']['name']),
				'start' => \util\DateUi::numeric($eContract['startAt'], \util\DateUi::DATE),
				'end' => \util\DateUi::numeric($eContract['endAt'], \util\DateUi::DATE)
			]).'</div>',
			$eContract->canExportBalance() ? '<a href="/amap/contract:exportBalance?id='.$eContract['id'].'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('download').' '.s("Exporter le bilan").'</a>' : ''
		);

		$h .= $this->getProducerFigures($eContract, $balance['figures']);
		$h .= $this->getProducerSubscriptions($balance['cSubscription'], $balance['wallets']);
		$h .= $this->getProducerChanges($balance['cDistributionHolderPostponed'], $balance['cDistributionHolderWithdrawn']);

		return $h;

	}

	protected function getProducerFigures(Contract $eContract, array $figures): string {

		if($eContract['profile'] === Contract::SEASON_BASKET) {

			$formulas = array_map(fn(array $formula) => s("{value} en {formula}", ['value' => $formula['delivered'], 'formula' => encode($formula['name'])]), $figures['formulas']);

			$items = [[
				$figures['delivered'],
				p("livraison", "livraisons", $figures['delivered']).((count($formulas) > 1) ? ', '.SubscriptionPaymentUi::getList($formulas) : '')
			]];

		} else {
			$items = [[$figures['delivered'], p("livraison", "livraisons", $figures['delivered'])]];
		}

		$items[] = [\util\TextUi::money($figures['deliveredAmount']), s("livrés, sur {value} signés", \util\TextUi::money($figures['signed']))];

		if($figures['unpaid'] > 0.0) {
			$items[] = [\util\TextUi::money($figures['unpaid']), s("à régler sur les cagnottes")];
		}

		if($figures['owed'] > 0.0) {
			$items[] = [\util\TextUi::money($figures['owed']), ($figures['unpaid'] === NULL) ? s("à régler") : s("à régler hors des cagnottes")];
		}

		$values = [];
		foreach($items as [$value, $label]) {
			$values[] = \main\DesignUi::getFigure($value, $label);
		}

		return \main\DesignUi::getFigures($values, 'mb-2');

	}

	protected function getProducerSubscriptions(\Collection $cSubscription, bool $wallets): string {

		if($cSubscription->empty()) {
			return '';
		}

		$h = '<div class="util-table util-table-even amap-producer-balance'.($wallets ? '' : ' amap-producer-balance-without-wallets').' util-table-stack util-table-stack-compact util-list-cards mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div class="text-end">'.s("Livré").'</div>';
				if($wallets) {
					$h .= '<div class="text-end">'.s("Cagnotte").'</div>';
					$h .= '<div>'.s("Ce qui reste").'</div>';
				}
			$h .= '</div>';

			foreach($cSubscription as $eSubscription) {

				$delivered = p("{value} livraison", "{value} livraisons", $eSubscription['delivered']);

				$h .= '<div class="util-table-row">';
					$h .= '<div>';
						$h .= '<span class="util-list-subject">'.encode($eSubscription['customer']->getName()).'</span>';
						$h .= '<div class="util-annotation">'.($eSubscription['product']->empty() ? $delivered : encode($eSubscription['product']['name']).', '.$delivered).'</div>';
					$h .= '</div>';
					$h .= '<div class="text-end" data-label="'.s("Livré").'">'.\util\TextUi::money($eSubscription['deliveredAmount']).'</div>';
					if($wallets) {
						$h .= '<div class="text-end" data-label="'.s("Cagnotte").'">'.($eSubscription['eCustomerWallet']->empty() ? '' : \util\TextUi::money($eSubscription['eCustomerWallet']['balance'])).'</div>';
						$h .= '<div data-label="'.s("Ce qui reste").'">'.self::getRemaining($eSubscription).'</div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Ce qui reste » d'une ligne : ce que la cagnotte n'a pas réglé des distributions déjà livrées, ou
	 * ce que l'adhérent doit encore au producteur hors de la cagnotte. Lu avec les cagnottes seulement :
	 * sans elles, la colonne n'est ni dans le tableau ni dans l'export.
	 */
	public static function getRemaining(Subscription $eSubscription): string {

		$parts = self::getRemainingParts($eSubscription);

		if($parts === []) {
			return '<span class="color-success">'.s("Soldé").'</span>';
		}

		return encode(implode(', ', $parts));

	}

	/**
	 * « Ce qui reste » sans balise, pour l'export du bilan (`CsvUi::getExportProducerBalance()`).
	 */
	public static function getRemainingText(Subscription $eSubscription): string {

		$parts = self::getRemainingParts($eSubscription);

		return ($parts === []) ? s("Soldé") : implode(', ', $parts);

	}

	/** Les morceaux de « Ce qui reste », sans échappement : `getRemaining()` échappe le tout, `getRemainingText()` sort du texte pour un fichier. */
	private static function getRemainingParts(Subscription $eSubscription): array {

		$parts = [];

		if($eSubscription['unpaid'] > 0.0) {
			$parts[] = s("Il manque {value} pour régler les distributions déjà livrées", \util\TextUi::money($eSubscription['unpaid']));
		}

		$owed = $eSubscription['owed'];

		if($owed === NULL) {
			return $parts;
		}

		$parts = array_merge($parts, self::getOwedParts($owed));

		if($owed['scheduled'] > 0.0) {
			$parts[] = p("{value} à régler sur {payments} échéance", "{value} à régler sur {payments} échéances", $owed['payments'], ['value' => \util\TextUi::money($owed['scheduled']), 'payments' => $owed['payments']]);
		}

		return $parts;

	}

	/**
	 * Ce qu'une souscription doit sur ses ventes, ses factures et ce qui reste à facturer (`owed`,
	 * `BalanceLib::fillOwedBySubscriptions()`), sans échappement comme `getRemainingParts()` : le bilan
	 * et le panneau qui refuse la fermeture de l'AMAP (`ProducerUi::getServing()`) échappent le tout.
	 *
	 * @return list<string>
	 */
	public static function getOwedParts(array $owed): array {

		$parts = [];

		if($owed['sale'] > 0.0) {
			$parts[] = p("{value} à régler sur {sales} vente livrée", "{value} à régler sur {sales} ventes livrées", $owed['sales'], ['value' => \util\TextUi::money($owed['sale']), 'sales' => $owed['sales']]);
		}

		if($owed['invoice'] > 0.0) {
			$parts[] = p("{value} à régler sur {invoices} facture", "{value} à régler sur {invoices} factures", $owed['invoices'], ['value' => \util\TextUi::money($owed['invoice']), 'invoices' => $owed['invoices']]);
		}

		if($owed['uninvoiced'] > 0.0) {
			$parts[] = s("{value} à facturer", \util\TextUi::money($owed['uninvoiced']));
		}

		return $parts;

	}

	protected function getProducerChanges(\Collection $cDistributionHolderPostponed, \Collection $cDistributionHolderWithdrawn): string {

		$sentences = [];

		foreach($cDistributionHolderPostponed as $eDistributionHolder) {

			$day = self::getDay($eDistributionHolder['distribution']['shopDate']['deliveryDate']);

			if($eDistributionHolder['postponedTo']->empty()) {
				$sentences[] = s("La livraison du {day} est reportée.", ['day' => $day]);
			} else {

				$values = ['day' => $day, 'to' => \util\DateUi::numeric($eDistributionHolder['postponedTo']['shopDate']['deliveryDate'], \util\DateUi::DATE)];

				$sentences[] = $eDistributionHolder['advanced']
					? s("La livraison du {day} est avancée au {to}.", $values)
					: s("La livraison du {day} est reportée au {to}.", $values);

			}

		}

		foreach($cDistributionHolderWithdrawn as $eDistributionHolder) {

			$day = self::getDay($eDistributionHolder['distribution']['shopDate']['deliveryDate']);

			// Sans `default` : une livraison reportée n'est pas une date perdue, elle se dit au-dessus.
			$sentences[] = match($eDistributionHolder['status']) {
				DistributionHolder::CANCELED => s("La livraison du {day} est annulée et déduite.", ['day' => $day]),
				DistributionHolder::ACTIVE => s("La distribution du {day} est annulée et déduite.", ['day' => $day])
			};

		}

		if($sentences === []) {
			return '';
		}

		return '<p class="util-annotation util-annotation-long">'.implode(' ', $sentences).'</p>';

	}

}
?>
