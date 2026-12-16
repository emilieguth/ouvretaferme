<?php
namespace pass;

class PassUi {

	public function __construct() {

		\Asset::css('pass', 'pass.css');
		\Asset::js('pass', 'pass.js');

	}

	// La page de la carte, côté client, sous sa commande
	public static function urlCard(Pass $ePass): string {
		return \selling\OrderUi::url($ePass['sale']).'/carte';
	}

	public static function url(Pass $ePass): string {
		return '/abonnement/'.$ePass['id'];
	}

	public static function urlCreate(Offer $eOffer): string {
		return '/pass/pass:create?offer='.$eOffer['id'];
	}

	public static function urlRenew(Pass $ePass): string {
		return self::urlCreate($ePass['offer']).'&from='.$ePass['id'];
	}

	// « mardi 15 décembre », et « samedi 20 décembre 2025 » hors de l'année en cours
	public static function getDate(string $date): string {
		return \entry\DateComplementUi::getDate($date);
	}

	// L'année s'écrit dès que la date n'est pas dans l'année en cours : une livraison peut tomber dans l'année d'avant.
	// Le format seul, pour les dates sans nom de jour, comme `DateComplementUi::getDate()` le choisit.
	public static function getDateFormat(string $date): int {
		return (substr($date, 0, 4) === (string)\Clock::year()) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE;
	}

	// « Mar. 15 déc. », pour une tuile ou une colonne
	public static function getShortDate(string $date): string {
		return \util\DateUi::getDayNameShort((int)date('N', strtotime($date))).' '.\util\DateUi::dayMonthShort($date);
	}

	// La pastille de l'état d'un abonnement, sur sa fiche, sur la carte de l'espace client et sur la commande du client
	public static function getStatus(Pass $ePass): string {

		$color = match($ePass['status']) {
			Pass::ACTIVE => 'badge-success',
			Pass::CLOSED, Pass::CANCELED => 'badge-neutral',
		};

		return '<span class="badge '.$color.' badge-dot">'.self::p('status')->values[$ePass['status']].'</span>';

	}

	/**
	 * Sous l'état d'un abonnement, sur la commande de son client : résilié à une livraison à venir, il reste en cours
	 * jusqu'à elle (`PassLib::cancel()`), et le client lit quand il finit. Un carnet n'a pas de date : il dit ce qui
	 * reste à livrer. `$own` dit que c'est le client qui lit, et non un membre de la structure (`getCustomerPayments()`).
	 */
	public static function getCustomerCanceled(Pass $ePass, bool $own): string {

		$ePass->expects(['status', 'canceledAt', 'eDeliveryLast', 'cDeliveryPlanned']);

		if(
			$ePass['status'] !== Pass::ACTIVE or
			$ePass['canceledAt'] === NULL or
			$ePass['eDeliveryLast']->empty()
		) {
			return '';
		}

		$canceled = \util\DateUi::numeric(substr($ePass['canceledAt'], 0, 10), \util\DateUi::DATE);

		if($ePass['eDeliveryLast']['date'] === NULL) {
			$text = $own ?
				p("Résilié le {date}, il vous reste {value} livraison", "Résilié le {date}, il vous reste {value} livraisons", $ePass['cDeliveryPlanned']->count(), ['date' => $canceled]) :
				p("Résilié le {date}, il reste {value} livraison au client", "Résilié le {date}, il reste {value} livraisons au client", $ePass['cDeliveryPlanned']->count(), ['date' => $canceled]);
		} else {
			$text = s("Résilié le {date}, dernière livraison le {last}", ['date' => $canceled, 'last' => \util\DateUi::numeric($ePass['eDeliveryLast']['date'], \util\DateUi::DATE)]);
		}

		return '<div class="util-annotation">'.$text.'</div>';

	}

	// La rangée Abonnement de la page d'un avoir d'abonnement, chez la structure (`\selling\SaleUi::getPresentation()`)
	public static function getCreditNotePresentation(Pass $ePass): string {

		$h = '<dt>'.s("Abonnement").'</dt>';
		$h .= '<dd><a href="'.self::url($ePass).'">'.encode($ePass['offer']['name']).'</a></dd>';

		return $h;

	}

	// L'offre d'un abonnement sur la commande de son client, qui mène à la commande de sa souscription quand le client
	// l'ouvre (`\selling\Sale::acceptAccess()`), avec le rang de la livraison quand la commande en est une
	public static function getCustomerOfferLine(Pass $ePass, string $annotation = ''): string {

		$name = encode($ePass['offer']['name']);

		$h = '<dt>'.s("Abonnement").'</dt>';
		$h .= '<dd>';
			$h .= $ePass['sale']->acceptAccess() ? '<a href="'.\selling\OrderUi::url($ePass['sale']).'">'.$name.'</a>' : $name;
			if($annotation !== '') {
				$h .= '<div class="util-annotation">'.$annotation.'</div>';
			}
		$h .= '</dd>';

		return $h;

	}

	/**
	 * Le règlement que lit le client d'un abonnement en cours réglé par la cagnotte sur la commande de sa souscription
	 * (`PaymentLib::fillWalletCustomer()`) : ce que la cagnotte règle et où elle en est, en livraisons, puis les
	 * règlements déjà notés `$payment`. Le solde ne paraît que si la structure le montre à ses clients. `$own` dit que
	 * c'est le client qui lit, et non un membre de la structure (`getCustomerPayments()`).
	 */
	public static function getCustomerWallet(Pass $ePass, string $payment, bool $own): string {

		$h = '<dt>'.s("Mode de règlement").'</dt>';
		$h .= '<dd>';

			$h .= '<div>';
				if($ePass['walletShare'] === NULL) {
					$h .= $own ?
						s("Votre cagnotte règle chaque livraison faite.") :
						s("La cagnotte du client règle chaque livraison faite.");
				} else {
					$h .= $own ?
						s("Votre cagnotte règle chaque livraison faite, {value} par livraison.", \util\TextUi::money($ePass['walletShare'])) :
						s("La cagnotte du client règle chaque livraison faite, {value} par livraison.", \util\TextUi::money($ePass['walletShare']));
				}
			$h .= '</div>';

			$h .= '<div class="util-annotation">'.p("{value} livraison réglée sur {total}", "{value} livraisons réglées sur {total}", $ePass['walletDone'], ['total' => $ePass['total']]).'</div>';

			if($ePass['walletDue'] > 0) {
				$h .= self::getCustomerWalletDue($ePass, $own);
			}

			if($payment !== '') {
				$h .= '<div>'.$payment.'</div>';
			}

		$h .= '</dd>';

		if($ePass['walletBalance'] !== NULL) {
			$h .= '<dt>'.($own ? s("Solde de votre cagnotte") : s("Solde de la cagnotte du client")).'</dt>';
			$h .= '<dd>'.\util\TextUi::money($ePass['walletBalance']).'</dd>';
		}

		return $h;

	}

	/**
	 * Les livraisons faites que la cagnotte n'a pas réglées : ce qu'elles demandent, la raison quand le solde libre ne
	 * les couvre pas, et le geste. Un crédit de la cagnotte les règle sans autre geste (`PassLib::debitWallet()`) : le
	 * client la recharge par carte depuis son compte quand la structure l'a ouvert, sinon au retrait de son panier,
	 * comme le dit l'e-mail de cagnotte basse (`MailUi::getWalletLowMail()`). Un membre de la structure lit ce qui est
	 * dû, sans la recharge, qui est un geste du client.
	 */
	protected static function getCustomerWalletDue(Pass $ePass, bool $own): string {

		$left = \util\TextUi::money($ePass['walletLeft']);

		if($own === FALSE) {

			$text = $ePass['walletShort'] ?
				p("La cagnotte du client ne couvre pas {value} livraison faite. Le client doit encore {left}.", "La cagnotte du client ne couvre pas {value} livraisons faites. Le client doit encore {left}.", $ePass['walletDue'], ['left' => $left]) :
				p("{value} livraison faite attend son règlement. Le client doit encore {left}.", "{value} livraisons faites attendent leur règlement. Le client doit encore {left}.", $ePass['walletDue'], ['left' => $left]);

			$h = '<div class="mt-1"><b class="util-text-state util-deck-accent-warning">'.$text.'</b></div>';
			$h .= '<div class="util-annotation">'.s("La cagnotte du client règle ce reste dès que son solde le couvre.").'</div>';

			return $h;

		}

		if($ePass['walletShort']) {
			$text = p("Votre cagnotte ne couvre pas {value} livraison faite. Il vous reste {left} à régler.", "Votre cagnotte ne couvre pas {value} livraisons faites. Il vous reste {left} à régler.", $ePass['walletDue'], ['left' => $left]);
		} else {
			$text = p("{value} livraison faite attend son règlement. Il vous reste {left} à régler.", "{value} livraisons faites attendent leur règlement. Il vous reste {left} à régler.", $ePass['walletDue'], ['left' => $left]);
		}

		$h = '<div class="mt-1"><b class="util-text-state util-deck-accent-warning">'.$text.'</b></div>';

		if($ePass['walletRefill']) {

			// Le retour de la recharge est absolu, sur l'hôte qui sert la commande, où la session du client est ouverte
			$url = '/payment/wallet:refill?id='.$ePass['customer']['id'].'&redirect='.urlencode(\Lime::getHostUrl().\selling\OrderUi::url($ePass['sale']));

			$h .= '<div class="util-annotation">'.s("Votre cagnotte règle ce reste dès que son solde le couvre.").'</div>';
			$h .= '<a href="'.$url.'" class="btn btn-sm btn-primary mt-1">'.s("Recharger ma cagnotte").'</a>';

		} else {
			$h .= '<div class="util-annotation">'.s("Votre cagnotte règle ce reste dès que son solde le couvre. Vous pouvez la recharger au retrait de votre panier.").'</div>';
		}

		return $h;

	}

	/**
	 * Sur la commande d'une souscription, l'e-mail par lequel le client joint la structure, à l'adresse que la page a
	 * lue (`PassLib::fillContact()`). La structure seule résilie un abonnement ou décale une livraison, ce que l'écran
	 * dit tant que l'abonnement court sans résiliation. Un membre de la structure (`$own` faux) n'a pas à lui écrire.
	 */
	public function getCustomerContact(Pass $ePass, bool $own): string {

		if($own === FALSE) {
			return '';
		}

		$name = encode($ePass['structure']['name']);
		$url = 'mailto:'.encode($ePass['contactEmail']).'?subject='.encode(rawurlencode(s("Abonnement {value}", $ePass['offer']['name'])));

		$h = '<div class="util-block mb-2">';

			if(
				$ePass['status'] === Pass::ACTIVE and
				$ePass['canceledAt'] === NULL
			) {
				$h .= '<p>'.s("Pour résilier votre abonnement ou décaler une livraison, écrivez à {value}.", $name).'</p>';
			}

			$h .= '<a href="'.$url.'" class="btn btn-outline-primary">'.\Asset::icon('envelope').' '.s("Écrire à {value}", $name).'</a>';

		$h .= '</div>';

		return $h;

	}

	// Le badge d'un article de livraison, qui mène à la fiche de l'abonné comme celui d'un contrat d'AMAP (`ItemUi::getSubscription()`).
	public static function getItemBadge(Pass $ePass): string {
		return '<a href="'.self::url($ePass).'" class="btn btn-badge btn-sm badge badge-outline badge-info">'.encode($ePass['offer']['name']).'</a>';
	}

	public static function getSubscriptionBadge(Pass $ePass): string {
		return '<a href="'.self::url($ePass).'" class="btn btn-badge btn-sm badge badge-outline badge-info">'.s("Abonnement").'</a>';
	}

	public static function getRank(int $position): string {
		return ($position === 1) ? s("1re livraison") : s("{value}e livraison", $position);
	}

	public static function getPaymentRank(int $position): string {
		return ($position === 1) ? s("1re échéance") : s("{value}e échéance", $position);
	}

	/**
	 * « Ajouter un abonné » : le client, la première livraison, le prix et le règlement, facultatif. Le nombre de
	 * livraisons et le prix suivent la première livraison choisie (`PassCreate`, `pass.js`), d'après ce que la page a
	 * calculé pour chacune. Le renouvellement d'un abonnement (`$ePassFrom`) garde son client, et ne propose que les
	 * premières livraisons d'après la dernière du carnet en cours.
	 */
	public function create(Offer $eOffer, Pass $ePassFrom, array $starts, array $datesByStart, array $priceByStart, ?string $start, int $paymentsMax, \Collection $cPayment, \Collection $cMethod, \Collection $cCustomerGroup, float $walletShare): \Panel {

		$ePass = new Pass([
			'structure' => $eOffer['structure'],
			'offer' => $eOffer,
		]);

		$form = new \util\FormUi();

		$h = $form->openAjax('/pass/pass:doCreate', ['class' => 'pass-create']);

			$h .= $form->hidden('offer', $eOffer);

			if($ePassFrom->notEmpty()) {

				$h .= $form->hidden('from', $ePassFrom);
				$h .= $form->hidden('customer', $ePassFrom['customer']);
				$h .= $form->group(s("Client"), '<a href="'.\selling\CustomerUi::url($ePassFrom['customer']).'">'.encode($ePassFrom['customer']->getName()).'</a>');

			} else {

				$h .= $form->dynamicGroup($ePass, 'customer*');

				if($cCustomerGroup->notEmpty()) {
					$h .= self::getGroups($eOffer, $cCustomerGroup);
				}

			}

			$h .= $this->getCommonFields($form, $eOffer, $starts, $datesByStart, $priceByStart, $start, $paymentsMax, $cPayment, $cMethod, $walletShare, FALSE);

			$h .= $form->group(content: $form->submit($ePassFrom->notEmpty() ? s("Renouveler l'abonnement") : s("Ajouter l'abonné")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-create',
			title: $ePassFrom->notEmpty() ? s("Renouveler l'abonnement") : s("Ajouter un abonné"),
			subTitle: encode($eOffer['name']),
			body: $h
		);

	}

	protected static function getGroups(Offer $eOffer, \Collection $cCustomerGroup): string {

		$h = '<div class="text-end">';
			$h .= '<a data-dropdown="bottom-end" class="dropdown-toggle">'.s("Ajouter les clients d'un groupe").'</a>';
			$h .= '<div class="dropdown-list">';
				foreach($cCustomerGroup as $eCustomerGroup) {
					$h .= '<a href="/pass/pass:createCollection?offer='.$eOffer['id'].'&group='.$eCustomerGroup['id'].'" class="dropdown-item"><span class="badge" style="'.\util\ColorUi::getBadgeStyle($eCustomerGroup['color']).'">'.encode($eCustomerGroup['name']).'</span></a>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * « Ajouter des abonnés » : les clients d'un groupe, ceux déjà abonnés à l'offre écartés et annotés, puis les mêmes
	 * champs que pour un abonné.
	 */
	public function createCollection(Offer $eOffer, \Collection $cCustomer, \Collection $cCustomerSubscribed, array $starts, array $datesByStart, array $priceByStart, ?string $start, int $paymentsMax, \Collection $cPayment, \Collection $cMethod, float $walletShare): \Panel {

		$form = new \util\FormUi();

		$subscribed = $cCustomerSubscribed->getIds();

		$h = $form->openAjax('/pass/pass:doCreateCollection', ['class' => 'pass-create']);

			$h .= $form->hidden('offer', $eOffer);

			// Les clients du groupe, que l'on peut retirer ou compléter, sauf ceux déjà abonnés à l'offre
			$ePass = new Pass([
				'structure' => $eOffer['structure'],
				'cCustomer' => $cCustomer->find(fn(\selling\Customer $eCustomer) => in_array($eCustomer['id'], $subscribed, TRUE) === FALSE),
			]);

			$names = $cCustomer
				->find(fn(\selling\Customer $eCustomer) => in_array($eCustomer['id'], $subscribed, TRUE))
				->makeArray(fn(\selling\Customer $eCustomer) => encode($eCustomer->getName()));

			$h .= $form->dynamicGroup($ePass, 'customers', function(\PropertyDescriber $d) use($names) {
				if($names !== []) {
					$d->after = \util\FormUi::info(p("{names} est déjà abonné à cette offre.", "{names} sont déjà abonnés à cette offre.", count($names), ['names' => implode(', ', $names)]));
				}
			});

			$h .= $this->getCommonFields($form, $eOffer, $starts, $datesByStart, $priceByStart, $start, $paymentsMax, $cPayment, $cMethod, $walletShare, TRUE);

			$h .= $form->group(content: $form->submit(s("Ajouter les abonnés")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-create',
			title: s("Ajouter des abonnés"),
			subTitle: encode($eOffer['name']),
			body: $h
		);

	}

	// La rangée « Règlement » d'une offre réglée par la cagnotte, rendue de nouveau quand le prix ou la première livraison change
	public function getWalletGroup(\util\FormUi $form, float $walletShare): string {

		return $form->group(
			s("Règlement"),
			'<div class="form-info-ancestor"><b>'.OfferUi::p('paymentMode')->values[Offer::WALLET].'</b></div>'.
			'<div class="form-info">'.s("Chaque livraison faite débite {value} de sa cagnotte.", \util\TextUi::money($walletShare)).'</div>',
			['data-wrapper' => 'paymentMode']
		);

	}

	/**
	 * Les champs communs aux deux panneaux d'ajout. Sur une offre réglée par la cagnotte, ni échéance, ni mode, ni date
	 * de paiement : la rangée « Règlement » dit le mode et la part que chaque livraison faite débitera (`$walletShare`).
	 */
	protected function getCommonFields(\util\FormUi $form, Offer $eOffer, array $starts, array $datesByStart, array $priceByStart, ?string $start, int $paymentsMax, \Collection $cPayment, \Collection $cMethod, float $walletShare, bool $collection): string {

		$h = '';

		if($eOffer->isCount() === FALSE) {

			$values = [];
			$infos = '';

			foreach($starts as $date) {

				$values[$date] = mb_ucfirst(self::getDate($date));

				$dates = $datesByStart[$date];
				$infos .= '<span data-start="'.$date.'" data-price="'.$priceByStart[$date].'"'.($date === $start ? '' : ' class="hide"').'>'.p("{value} livraison, le {date}.", "{value} livraisons, la dernière le {date}.", count($dates), [
					'date' => self::getDate($dates[count($dates) - 1]),
				]).'</span>';

			}

			// Une seule date possible s'écrit comme le prix d'une offre à rythme, sans choix à faire
			$field = (count($starts) === 1) ?
				'<b>'.mb_ucfirst(self::getDate($start)).'</b>'.$form->hidden('startAt', $start) :
				$form->select('startAt', $values, $start, ['required' => TRUE]);

			$h .= $form->group(
				s("Première livraison"),
				$field.'<div class="form-info">'.$infos.'</div>',
				['data-wrapper' => 'startAt']
			);

		}

		if($eOffer->isList()) {

			$h .= $form->group(
				s("Prix"),
				$form->inputGroup($form->number('price', $priceByStart[$start] ?? $eOffer['price'], ['step' => 0.01, 'min' => 0.01]).$form->unit('€')),
				['data-wrapper' => 'price']
			);

		} else {

			$h .= $form->hidden('price', $eOffer['price']);
			$h .= $form->group(s("Prix"), '<b>'.\util\TextUi::money($eOffer['price']).'</b>', ['data-wrapper' => 'price']);

		}

		if($eOffer->isWallet()) {
			return $h.$this->getWalletGroup($form, $walletShare);
		}

		$h .= $this->getPaymentsGroup($form, $paymentsMax, $cPayment, $collection);

		$methods = [];

		foreach($cMethod as $eMethod) {
			$methods[$eMethod['id']] = $eMethod['name'];
		}

		if($collection) {
			$once = s("Facultatif. Les abonnements sont alors notés réglés et facturés.");
			$several = s("Facultatif. La 1<sup>re</sup> échéance de chaque abonnement est alors notée réglée et facturée.");
		} else {
			$once = s("Facultatif. L'abonnement est alors noté réglé et facturé.");
			$several = s("Facultatif. La 1<sup>re</sup> échéance est alors notée réglée et facturée.");
		}

		$h .= $form->group(
			s("Mode de règlement"),
			$form->select('method', $methods, NULL, ['placeholder' => '']).'<div class="form-info"><span class="pass-create-once">'.$once.'</span><span class="pass-create-several hide">'.$several.'</span></div>',
			['data-wrapper' => 'method']
		);

		$h .= '<div class="pass-create-paid hide">';
			$h .= $form->group(
				s("Date de paiement"),
				$form->date('paidAt', \Clock::date(), ['max' => \Clock::date()]),
				['data-wrapper' => 'paidAt']
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nombre d'échéances, et sous lui ce qu'elles seront, sur le modèle de « 6 livraisons, la dernière le … » de la
	 * première livraison : rendu de nouveau par le serveur quand la première livraison, le prix ou le nombre change.
	 * Sur l'ajout de plusieurs abonnés (`$collection`), il dit que les échéances valent pour chacun.
	 */
	public function getPaymentsGroup(\util\FormUi $form, int $paymentsMax, \Collection $cPayment, bool $collection): string {

		$payments = [];

		for($number = 1; $number <= max($paymentsMax, 1); $number++) {
			$payments[$number] = ($number === 1) ? s("En une fois") : s("En {value} fois", $number);
		}

		$info = '';

		if($cPayment->notEmpty()) {

			$dates = $cPayment->makeArray(fn(Payment $ePayment) => s("le {value}", self::getDate($ePayment['dueAt'])));
			$last = array_pop($dates);

			$amount = $cPayment->first()['amount'];
			$amountLast = $cPayment->last()['amount'];

			$values = ['number' => $cPayment->count(), 'amount' => \util\TextUi::money($amount), 'amountLast' => \util\TextUi::money($amountLast), 'dates' => implode(', ', $dates), 'last' => $last];

			if($collection) {
				$text = ($amount === $amountLast) ?
					s("Pour chaque abonnement, {number} échéances de {amount}, {dates} et {last}.", $values) :
					s("Pour chaque abonnement, {number} échéances de {amount}, la dernière de {amountLast}, {dates} et {last}.", $values);
			} else {
				$text = ($amount === $amountLast) ?
					s("{number} échéances de {amount}, {dates} et {last}.", $values) :
					s("{number} échéances de {amount}, la dernière de {amountLast}, {dates} et {last}.", $values);
			}

			$info = '<div class="form-info">'.$text.'</div>';

		}

		return $form->group(
			s("Règlement"),
			$form->select('payments', $payments, max($cPayment->count(), 1), ['required' => TRUE]).$info,
			['data-wrapper' => 'payments']
		);

	}

	// `$back`, l'écran d'où la fiche a été ouverte, la liste des abonnements sinon
	public static function getTitle(Pass $ePass, ?string $back = NULL): string {

		return \main\DesignUi::getPageHeader(
			encode($ePass['customer']->getName()),
			context: encode($ePass['offer']['name']),
			state: self::getState($ePass),
			back: $back ?? \structure\StructureUi::urlSellingPasses($ePass['structure'])
		);

	}

	protected static function getState(Pass $ePass): string {

		if($ePass['status'] === Pass::CANCELED) {
			return self::getStatus($ePass);
		}

		// Réglé par la cagnotte, l'abonnement est à jour tant que chaque livraison faite est débitée
		if($ePass['offer']->isWallet()) {
			return ($ePass['walletDue'] > 0.0) ?
				'<span class="badge badge-warning badge-dot">'.s("À régler").'</span>' :
				'<span class="badge badge-success badge-dot">'.s("À jour").'</span>';
		}

		// L'état que la fiche donne au règlement (`PaymentLib::fillSettled()`), et non celui de la vente
		if($ePass['settledStatus'] === \selling\Sale::OVERPAID) {
			return '<span class="badge badge-warning badge-dot">'.s("Trop-perçu").'</span>';
		}

		// Une finale que ses avoirs soldent n'est pas payée en entier : l'avoir en a déduit une part (`getRecordPayment()`)
		if($ePass['isSettled'] and $ePass['settledShown'] !== NULL) {
			return '<span class="badge badge-success badge-dot">'.s("Soldée").'</span>';
		}

		return $ePass['isSettled'] ?
			'<span class="badge badge-success badge-dot">'.s("Payée").'</span>' :
			'<span class="badge badge-warning badge-dot">'.s("À régler").'</span>';

	}

	/**
	 * La fiche d'un abonné, dans la forme de la page d'une facture (`\selling\InvoiceUi::view()`) : à gauche la fiche de
	 * la souscription, son montant, le décompte des livraisons à venir, son client, son contenu, son règlement et sa
	 * vente, puis ses échéances et ses livraisons, les faites repliées, et le calendrier d'une offre à dates ; à droite
	 * les gestes de l'abonnement. Sous 992 px, les deux colonnes se fondent en une seule, où les gestes suivent la fiche.
	 */
	public function getOne(Pass $ePass, \Collection $cPassProduct, \Collection $cDeliveryPlanned, array $calendar, bool $canWrite): string {

		// Chaque titre s'écarte du bloc qui le précède par mt-1 : sous 992 px, la colonne fondue ne sépare ses blocs que
		// de son écart, trop court avant un titre, et au-dessus la marge du bloc précédent recouvre la sienne.
		$content = \main\DesignUi::getRecord('<ul class="util-record-list">'.$this->getRecord($ePass, $cPassProduct, $cDeliveryPlanned->count(), $canWrite).'</ul>');

		if($ePass['cPayment']->notEmpty()) {
			$content .= '<div style="order: var(--util-layout-aside-rank-content)">';
				$content .= \main\DesignUi::getTitle('h3', s("Échéances"), class: 'mt-1');
				$content .= $this->getPayments($ePass, $canWrite);
			$content .= '</div>';
		}

		// Un carnet sans livraison faite ni annulée n'a rien à y lire : le nombre à livrer est dans « À venir »
		$deliveries = $this->getDeliveries($ePass, $calendar, $canWrite);

		if($deliveries !== '') {
			$content .= '<div style="order: var(--util-layout-aside-rank-next)">';
				$content .= \main\DesignUi::getTitle('h3', s("Livraisons"), class: 'mt-1');
				$content .= $deliveries;
			$content .= '</div>';
		}

		// Sans geste, la colonne reste sans aucun nœud et disparait (util-layout-aside-optional)
		return \main\DesignUi::getLayoutAside($content, $this->getActions($ePass, $cDeliveryPlanned, $canWrite), 'md', optional: TRUE);

	}

	/**
	 * Les livraisons d'un abonné (`PassLib::fillDeliveries()`), sur sa fiche et, avec `$customer`, sur sa commande côté
	 * client, où les rangs ne comptent pas les annulées. Le client y lit en plus le décompte de la carte de son espace
	 * (`SubscribeUi::getFigures()`), et n'y trouve ni geste, ni rappel de livraison en retard, ni lien vers un écran du
	 * producteur : une vente ou un avoir y ouvre sa commande, s'il la voit (`\selling\Sale::acceptAccess()`).
	 */
	public function getDeliveries(Pass $ePass, array $calendar, bool $canWrite, bool $customer = FALSE): string {

		$h = '';

		$figures = $customer ? SubscribeUi::getFigures($ePass) : [];

		if($figures !== []) {
			$h .= '<div class="util-deck-figures mb-1">'.implode('', $figures).'</div>';
		}

		if($ePass['offer']->isCount()) {
			$deliveries = $this->getCountDeliveries($ePass, $canWrite, $customer);
		} else {
			$deliveries = $this->getDatesDeliveries($ePass, $canWrite, $customer);
		}

		if($deliveries !== '') {
			$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.$deliveries.'</ul>');
		}

		if($calendar !== []) {
			$h .= '<div class="hide-xs-down mt-2">';
				$h .= self::getCalendarLegend($calendar);
				$h .= \main\DesignUi::getCalendarSheets($calendar, fn(int $day, ?string $state) => self::getCalendarDay($state, $customer), spaced: TRUE);
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * Les gestes de l'abonnement en disques légendés, comme ceux d'une facture (`\selling\InvoiceUi::getActions()`) : le
	 * carnet suivant, quand il ne reste que la dernière livraison (`Pass::acceptRenew()`), le décalage et l'annulation
	 * d'une livraison, puis la résiliation, en dernier comme l'annulation d'une facture. Les gestes d'une échéance ou
	 * d'une livraison restent dans leur rangée.
	 */
	protected function getActions(Pass $ePass, \Collection $cDeliveryPlanned, bool $canWrite): string {

		$actions = '';

		if($canWrite and $ePass->acceptRenew()) {
			$actions .= \main\DesignUi::getDiscLink(s("Renouveler l'abonnement"), 'arrow-repeat', ['href' => self::urlRenew($ePass)]);
		}

		if(
			$canWrite and
			$ePass['offer']->isCount() === FALSE and
			$cDeliveryPlanned->find(fn(Delivery $e) => $e->acceptMove())->notEmpty()
		) {
			$actions .= \main\DesignUi::getDiscLink(s("Décaler une livraison"), 'arrow-left-right', ['href' => '/pass/delivery:move?id='.$cDeliveryPlanned->first()['id']]);
		}

		$cDeliveryCancel = $cDeliveryPlanned->find(fn(Delivery $e) => $e->assertCancel());

		if($cDeliveryCancel->notEmpty()) {
			$actions .= \main\DesignUi::getDiscLink(s("Annuler une livraison"), 'calendar-x', ['href' => '/pass/delivery:cancel?id='.$cDeliveryCancel->last()['id']]);
		}

		// L'icône de « Créer un avoir » d'une facture : le geste crée l'avoir de la facture d'acompte
		if($ePass->assertCancelPayment()) {
			$actions .= \main\DesignUi::getDiscLink(s("Annuler un règlement"), 'file-earmark-minus', ['href' => '/pass/pass:cancelPayment?id='.$ePass['id']]);
		}

		if($ePass->assertCancel()) {
			$actions .= \main\DesignUi::getDiscLink(s("Résilier l'abonnement"), 'x-lg', ['href' => '/pass/pass:cancel?id='.$ePass['id']]);
		}

		if($actions === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$actions.'</div>';

	}

	protected function getRecord(Pass $ePass, \Collection $cPassProduct, int $planned, bool $canWrite): string {

		// Un seul produit dit sa quantité sous son nom, comme la maquette ; plusieurs la portent chacun
		if($cPassProduct->count() === 1) {

			$ePassProduct = $cPassProduct->first();
			$content = encode($ePassProduct['name']).'<div class="util-annotation">'.s("{value} par livraison", DeliveryUi::getQuantity($ePassProduct)).'</div>';

		} else {

			$content = DeliveryUi::getContent($cPassProduct).'<div class="util-annotation">'.s("par livraison").'</div>';

		}

		$eSale = $ePass['sale'];

		$ePass->expects(['deliveriesKept']);

		// Toutes ses livraisons annulées, l'abonnement n'a plus rien à venir. Réglé par la cagnotte, il n'a alors rien à dire
		// de son montant, sauf une part qu'elle a réglée et qui ne lui est pas revenue.
		// Hors cagnotte, la tête reste : elle dit ce que l'avoir ou la résiliation a rendu
		if($ePass['offer']->isWallet() === FALSE) {
			$h = $this->getRecordAmount($ePass);
		} else if($ePass['deliveriesKept'] > 0 or $ePass['paid'] > 0.0) {
			$h = $this->getRecordWalletAmount($ePass);
		} else {
			$h = '';
		}

		// Le nombre de livraisons se compte sans les annulées, comme sur la carte de l'espace du client
		if($ePass['deliveriesKept'] > 0) {
			$h .= \main\DesignUi::getRecordItem(s("À venir"), '<span class="util-record-lead">'.$planned.'</span><div class="util-annotation">'.s("sur {value}", $ePass['deliveriesKept']).'</div>');
		}

		$h .= $this->getRecordDue($ePass, $canWrite);

		// Un abonnement se souscrit en particulier : une fiche passée pro ensuite perd « Remettre à livrer » et « Renouveler »
		$customer = \selling\CustomerUi::link($ePass['customer']);

		if($ePass['customer']->isPro()) {
			$customer .= '<div class="util-annotation">'.\selling\CustomerUi::getCategory($ePass['customer']).'</div>';
		}

		$h .= \main\DesignUi::getRecordItem(s("Client"), $customer);
		$h .= \main\DesignUi::getRecordItem(s("Contenu"), $content);

		$h .= $ePass['offer']->isWallet() ? $this->getRecordWallet($ePass) : $this->getRecordPayment($ePass, $canWrite);
		$h .= $this->getRecordCard($ePass);

		if($ePass['canceledAt'] !== NULL) {

			$canceled = s("Le {value}", \util\DateUi::numeric(substr($ePass['canceledAt'], 0, 10)));

			// Résilié à une livraison à venir, l'abonnement court jusqu'à elle (`PassLib::cancel()`)
			if($ePass['status'] === Pass::ACTIVE) {
				$canceled .= '<div class="util-annotation">'.p("La livraison prise reste à faire.", "Les {value} livraisons prises restent à faire.", $planned).'</div>';
			}

			if($ePass['canceledReason'] !== NULL) {
				$canceled .= '<div class="util-annotation">'.encode($ePass['canceledReason']).'</div>';
			}

			if($ePass['creditNoteCanceled']->notEmpty()) {
				$canceled .= self::getCreditNote($ePass['creditNoteCanceled']);
			}

			$h .= \main\DesignUi::getRecordItem(s("Résiliation"), $canceled);

		}

		$h .= \main\DesignUi::getRecordItem(
			s("Vente de l'abonnement"),
			s("Vente n°{value}", $eSale['document']).'<div class="util-annotation">'.s("du {value}", \util\DateUi::textual($eSale['deliveredAt'], self::getDateFormat($eSale['deliveredAt']))).'</div>',
			'<a href="'.\selling\SaleUi::url($eSale).'">'.\Asset::icon('chevron-right').'</a>',
			'util-record-item-open'
		);

		if($ePass['ePassPrevious']->notEmpty()) {
			$h .= self::getNeighbor(s("Abonnement précédent"), $ePass['ePassPrevious']);
		}

		if($ePass['ePassNext']->notEmpty()) {
			$h .= self::getNeighbor(s("Abonnement suivant"), $ePass['ePassNext']);
		}

		return $h;

	}

	// La rangée « Règlement » d'un abonnement réglé à la souscription
	protected function getRecordPayment(Pass $ePass, bool $canWrite): string {

		$eSale = $ePass['sale'];
		$eInvoice = $eSale['invoice'];

		// La zone de règlement de la fiche d'une facture, tirée comme dans la liste des ventes de la pièce qui porte les
		// règlements : la vente tant qu'elle n'est pas facturée, puis sa facture ou sa facture électronique. Le numéro de
		// facture n'est donné qu'à sa génération, qui suit le règlement.
		// Résilié, la tête de la fiche dit ce qui reste dû : « Non payé » ne vaut plus pour une vente annulée. Le trop-perçu
		// n'est dit qu'une fois : par la tête quand elle le lit après l'avoir (`getRecordCreditedAmount()`), et la pièce n'en
		// porte alors pas la marque, par la pièce sinon. Une finale que les avoirs couvrent ne se dit pas « Non payé » : il
		// n'y a rien à régler (`PaymentLib::fillSettled()`)
		// Celle que ses avoirs soldent (`PaymentLib::getFinalSettled()`, `settledShown`) se dit Soldée, comme sur sa
		// facture, avec ce qui est réglé et ce que les avoirs déduisent : l'avoir rectifie son prix, il ne la paie pas
		// (CGI, art. 289, I, 5). Sa zone n'ouvre plus le panneau de règlement, où rien ne reste à noter
		$settledShown = $ePass['settledShown'];
		$paymentStatus = ($settledShown !== NULL) ? \selling\Sale::SETTLED : $ePass['settledStatus'];

		if($eInvoice->empty()) {
			$payment = \payment\PaymentTransactionUi::getPaymentBox($eSale, optimize: TRUE, afterStatus: \payment\OnlineRefundUi::getBadge($eSale), withNotPaid: ($ePass['status'] !== Pass::CANCELED), paymentStatus: $ePass['settledStatus'], withOverpaid: ($ePass['credited'] === FALSE));
		} else if($eInvoice['invoicing']->notEmpty()) {
			$payment = \payment\PaymentTransactionUi::getPaymentBox($eInvoice['invoicing'], optimize: TRUE, withNotPaid: ($ePass['finalCovered'] === FALSE), paymentStatus: $paymentStatus, withOverpaid: ($ePass['credited'] === FALSE));
		} else {
			$payment = \payment\PaymentTransactionUi::getPaymentBox($eInvoice, optimize: TRUE, afterStatus: \payment\OnlineRefundUi::getBadge($eInvoice), withNotPaid: ($ePass['finalCovered'] === FALSE), paymentStatus: $paymentStatus, withOverpaid: ($ePass['credited'] === FALSE));
		}

		if($settledShown !== NULL) {

			// Un règlement resté sur la vente, celui d'un acompte, laisse vide la zone de la finale, qui dit alors son état seul
			if($payment === '') {
				$payment = \payment\PaymentTransactionUi::getPaymentStatusBadge($eInvoice, paymentStatus: \selling\Sale::SETTLED);
			}

			$payment .= '<div class="util-annotation">'.\payment\PaymentTransactionUi::getSettledDetail($settledShown).'</div>';

		}

		if($payment === '') {
			$payment = '<span class="util-empty">'.s("Aucun").'</span>';
		}

		// En plusieurs fois, la rangée dit d'abord le nombre d'échéances choisi à la souscription, que la résiliation ne
		// réduit pas, et ce qui en est réglé : le reçu sur le total des échéances, les mêmes montants que l'échéancier, qui
		// garde entières les échéances réglées. Ce que les avoirs ont rendu au client suit, la tête disant ce qui reste
		// réglé après eux. Réglé au-delà des échéances, la rangée ne dit que le reçu : le trop-perçu est chiffré une fois,
		// par la tête ou par la pièce (plus haut)
		if($ePass['cPayment']->notEmpty()) {
			$settled = ($ePass['paymentPaid'] > $ePass['paymentTotal']) ?
				s("{value} réglés", \util\TextUi::money($ePass['paymentPaid'])) :
				s("{paid} réglés sur {price}", ['paid' => \util\TextUi::money($ePass['paymentPaid']), 'price' => \util\TextUi::money($ePass['paymentTotal'])]);
			$payment = s("En {value} fois", $ePass['payments']).
				'<div class="util-annotation">'.$settled.'</div>'.
				($ePass['creditNotesRefunded'] > 0.0 ? '<div class="util-annotation">'.s("{value} remboursés au client", \util\TextUi::money($ePass['creditNotesRefunded'])).'</div>' : '').
				'<div class="mt-1">'.$payment.'</div>';
		}

		if($eInvoice->notEmpty()) {
			$invoice = ($eInvoice['number'] === NULL) ? s("Facture") : s("Facture {value}", encode($eInvoice['number']));
			$payment .= '<div class="util-annotation"><a href="'.\selling\InvoiceUi::url($eInvoice).'">'.$invoice.'</a></div>';
		}

		// La facture que la tâche horaire n'a pas pu émettre (`PassLib::invoiceMissing()`), et la cause de son dernier refus
		if($ePass['invoiceMissing']) {
			// La cause, de longueur libre, passe sous « Facture non émise » au lieu de s'aligner à sa droite
			$refusal = ($ePass['invoiceRefusal'] === NULL) ? '' : '<div class="util-annotation">'.encode($ePass['invoiceRefusal']).'</div>';
			$payment .= '<div class="mt-1"><div>'.s("Facture non émise").'</div>'.$refusal.'</div>';
		}

		// Le trop-perçu (`PaymentLib::getOverpaid()`), chiffré par la tête de la fiche lue après l'avoir
		// (`getRecordCreditedAmount()`), par la pièce sinon
		if($ePass->assertRefund()) {

			$payment .= '<div class="mt-1"><a href="/pass/pass:refund?id='.$ePass['id'].'" class="btn btn-sm btn-outline-primary">'.s("Noter le remboursement").'</a></div>';

		}

		if($ePass['invoiceMissing']) {
			return \main\DesignUi::getRecordItem(
				s("Règlement"),
				$payment,
				$canWrite ? '<a data-ajax="/pass/pass:doInvoice" post-id="'.$ePass['id'].'" class="btn btn-sm btn-outline-primary">'.s("Émettre la facture").'</a>' : '',
				'util-record-item-todo util-record-item-action-below'
			);
		} else {
			return \main\DesignUi::getRecordItem(s("Règlement"), $payment);
		}

	}

	/**
	 * La carte du client qui débite les échéances (`PassLib::fillCard()`) : enregistrée et son retrait, retirée, ou à
	 * demander au client par un e-mail du produit (`PassLib::requestCard()`), la page de la carte étant sous sa
	 * commande. La demande se montre à qui peut l'envoyer (`Pass::canWrite()`), et une fois envoyée dans la journée, la
	 * rangée le dit à sa place. Une structure dont la connexion ne débite pas une carte enregistrée lit ce qui la relie
	 * (`PassCardUi::getUnlinked()`).
	 */
	protected function getRecordCard(Pass $ePass): string {

		if(
			$ePass['offer']->isWallet() or
			$ePass['cPayment']->empty()
		) {
			return '';
		}

		$action = '';

		if($ePass->hasCard()) {

			$value = s("Enregistrée le {value}", \util\DateUi::numeric(substr($ePass['cardConsentAt'], 0, 10)));

			if($ePass['cardProcessing']) {
				$value .= '<div class="util-annotation">'.s("Débit en cours").'</div>';
			}

			if($ePass->assertStopCard()) {
				$action = '<a data-ajax="/pass/pass:doStopCard" post-id="'.$ePass['id'].'" class="btn btn-sm btn-outline-primary" data-confirm="'.s("Retirer la carte du client ? Elle ne débitera plus les échéances de cet abonnement.").'">'.s("Retirer").'</a>';
			}

		} else if($ePass['cardStoppedFailed']) {
			$value = s("Retirée après deux refus");
		} else if($ePass->hasCardStopping()) {
			$value = s("Retirée");
		} else if(
			$ePass->canWrite() and
			$ePass['cardUnlinked'] and
			$ePass['status'] === Pass::ACTIVE and
			$ePass['cPaymentCard']->notEmpty()
		) {
			$value = PassCardUi::getUnlinked($ePass['structure']);
		} else if($ePass->acceptCard()) {

			$value = '<span class="util-empty">'.s("Aucune").'</span>';

			if($ePass->canWrite()) {

				// Le client enregistre sa carte depuis son compte, que sa fiche l'invite à ouvrir
				if($ePass['cardRequested']) {
					$value .= '<div class="util-annotation">'.s("Demandée le {value}", \util\DateUi::numeric(\Clock::date(), \util\DateUi::DAY_MONTH)).'</div>';
				} else if($ePass['customer']['user']->empty()) {
					$value .= '<div class="util-annotation">'.s("Le client n'a pas de compte").'</div>';
					$action = '<a href="'.\selling\CustomerUi::url($ePass['customer']).'" class="btn btn-sm btn-outline-primary">'.s("Voir le client").'</a>';
				} else if($ePass['customer']->getDocumentEmails(\selling\Pdf::INVOICE) === []) {
					$value .= '<div class="util-annotation">'.s("Le client n'a pas d'adresse e-mail").'</div>';
					$action = '<a href="/selling/customer:update?id='.$ePass['customer']['id'].'" class="btn btn-sm btn-outline-primary">'.s("Ajouter son adresse").'</a>';
				} else {
					$action = '<a data-ajax="/pass/pass:doRequestCard" post-id="'.$ePass['id'].'" class="btn btn-sm btn-outline-primary" '.attr('data-confirm', s("Envoyer à {value} un e-mail qui lui demande d'enregistrer sa carte ?", $ePass['customer']->getName())).'>'.s("Demander la carte").'</a>';
				}

			}

		} else {
			return '';
		}

		return \main\DesignUi::getRecordItem(s("Carte"), $value, $action);

	}

	// L'abonnement d'avant ou d'après du même client sur l'offre (`PassLib::fillRenew()`), dans la forme de la rangée « Vente »
	protected static function getNeighbor(string $label, Pass $ePass): string {

		$date = substr($ePass['createdAt'], 0, 10);

		return \main\DesignUi::getRecordItem(
			$label,
			s("Souscrit le {value}", \util\DateUi::textual($date, self::getDateFormat($date))),
			'<a href="'.self::url($ePass).'">'.\Asset::icon('chevron-right').'</a>',
			'util-record-item-open'
		);

	}

	/**
	 * L'échéancier, dans la forme de celui d'un contrat d'AMAP : chaque échéance réglée le dit, avec la date du règlement
	 * qui l'a couverte. La première échéance non réglée, en retard ou à venir, porte au bout de son rang « Noter le
	 * règlement », qui ouvre le panneau de règlement de la souscription sur une ligne neuve à Payé, au montant de cette
	 * échéance (`new`, `\pass\PaymentLib::getNext()`) : un règlement remis d'avance se note comme un règlement en
	 * retard, et la fiche d'un abonnement n'a pas d'onglet de règlements. Chaque échéance en retard porte ensuite la
	 * relance qu'elle attend (`Payment::getPendingReminder()`), comme une facture de la liste des factures
	 * (`\selling\InvoiceUi::getReminder()`).
	 *
	 * Facturée, la souscription se règle sur sa facture finale (`\selling\Sale::acceptUpdatePayment()`) : celle qu'une
	 * résiliation émet laisse dû ce que l'avoir n'a pas déduit, et le panneau de la facture, au montant de l'échéance,
	 * porte le règlement sur la vente comme celui de la vente (`\payment\PaymentTransactionLib`). La finale qui attend sa
	 * génération n'en reçoit pas encore : l'échéance reste sans geste.
	 */
	protected function getPayments(Pass $ePass, bool $canWrite): string {

		$eSale = $ePass['sale'];
		$eInvoice = $eSale['invoice'];

		if($eInvoice->empty()) {
			$noteUrl = ($eSale->canUpdatePayment() and $eSale->acceptUpdatePayment()) ? '/selling/sale:updatePayment?id='.$eSale['id'] : NULL;
		} else {
			$noteUrl = ($eInvoice->canUpdatePayment() and $eInvoice->acceptUpdatePayment()) ? '/selling/invoice:updatePayment?id='.$eInvoice['id'] : NULL;
		}

		$note = ($noteUrl !== NULL) ? '<a href="'.$noteUrl.'&new=1&origin=pass" class="btn btn-sm btn-outline-primary">'.s("Noter le règlement").'</a>' : '';

		return $this->getPaymentsTable($ePass, $note, $canWrite);

	}

	/**
	 * L'échéancier que lit le client sur la commande de sa souscription : celui de la fiche, sans les gestes ni les
	 * relances de la structure, puis ce qui lui reste à régler. Un membre de la structure ouvre aussi cette commande
	 * (`\selling\Sale::canAccess()`) : `$own` dit que c'est le client qui lit, et la carte est alors la sienne.
	 */
	public function getCustomerPayments(Pass $ePass, bool $own): string {

		$h = $this->getPaymentsTable($ePass, customer: TRUE, own: $own);

		if($ePass['paymentLeft'] > 0.0) {
			$h .= '<p>'.($own ?
				s("Il vous reste {value} à régler.", \util\TextUi::money($ePass['paymentLeft'])) :
				s("Le client doit encore {value}.", \util\TextUi::money($ePass['paymentLeft']))
			).'</p>';
		}

		return $h;

	}

	/**
	 * Les rangs de l'échéancier, sur la fiche ou sur la commande du client. Le client vient lire ce qu'il doit : la
	 * colonne dit l'état de chaque échéance, et le montant de la première non réglée ressort quand elle est à venir.
	 * En retard, c'est son état qui ressort. Une échéance que sa carte débitera le dit à la place de « À régler », sans
	 * la date du débit, qui est celle de l'échéance sauf pour une carte enregistrée après le débit du matin.
	 */
	protected function getPaymentsTable(Pass $ePass, string $note = '', bool $canWrite = FALSE, bool $customer = FALSE, bool $own = FALSE): string {

		$cPaymentDue = $ePass['cPayment']->find(fn(Payment $ePayment) => $ePayment['paid'] === FALSE);
		$ePaymentNext = ($customer and $cPaymentDue->notEmpty()) ? $cPaymentDue->first() : new Payment();

		$h = '<div class="util-table util-table-middle pass-payments">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Date").'</div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
				if($customer) {
					$h .= '<div>'.s("État").'</div>';
				} else {
					$h .= '<div>'.s("Réglée").'</div>';
					$h .= '<div></div>';
				}
			$h .= '</div>';

			foreach($ePass['cPayment'] as $ePayment) {

				$amount = \util\TextUi::money($ePayment['amount']);

				$h .= '<div class="util-table-row'.($ePayment['paid'] ? ' util-table-row-state util-deck-accent-success' : '').'">';
					$h .= '<div>'.\util\DateUi::numeric($ePayment['dueAt'], \util\DateUi::DATE).'</div>';
					$h .= '<div class="text-end">'.(($ePayment->is($ePaymentNext) and $ePayment['late'] === FALSE) ? '<b>'.$amount.'</b>' : $amount).'</div>';
					$h .= '<div>';
						if($ePayment['paid']) {
							$h .= \Asset::icon('check-lg').' '.s("Réglée le {value}", '<span class="pass-payment-on">'.\util\DateUi::numeric($ePayment['paidAt'], \util\DateUi::DATE).'</span>');
						} else if($ePayment['late']) {
							$h .= '<b class="util-text-state util-deck-accent-warning">'.s("En retard").'</b>';
							if($customer === FALSE) {
								if($ePayment['secondRemindedAt'] !== NULL) {
									$h .= s(", 2e relance envoyée le {value}", \util\DateUi::numeric($ePayment['secondRemindedAt']));
								} else if($ePayment['remindedAt'] !== NULL) {
									$h .= s(", relance envoyée le {value}", \util\DateUi::numeric($ePayment['remindedAt']));
								}
							}
						} else if($customer and $ePayment->isCardDebitPlanned()) {
							$h .= $own ? s("Débitée sur votre carte") : s("Débitée sur la carte du client");
						} else {
							$h .= s("À régler");
						}
						$h .= $this->getPaymentCard($ePass, $ePayment, $customer);
					$h .= '</div>';
					if($customer === FALSE) {
						$h .= '<div class="pass-payments-actions">'.($ePayment['paid'] ? '' : $note).(($ePayment['late'] and $canWrite) ? $this->getReminder($ePass, $ePayment) : '').'</div>';
					}

					// Un seul règlement à noter, celui de la première échéance non réglée
					if($ePayment['paid'] === FALSE) {
						$note = '';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le débit de l'échéance sur la carte du client, s'il n'a pas abouti ou n'est pas tranché. Sur la commande du client
	 * (`$customer`), le refus que le bandeau de la carte dit déjà avec son repli (`SubscribeUi::getCardRefused()`) ne se
	 * répète pas sous son échéance, et un débit sans réponse attend sa confirmation : le vérifier chez le prestataire
	 * est le geste de la structure.
	 */
	protected function getPaymentCard(Pass $ePass, Payment $ePayment, bool $customer): string {

		if($ePayment['paid']) {
			return '';
		}

		if(
			$customer and
			$ePayment['card'] === Payment::FAILED and
			$ePayment->is($ePass['cardRefused'])
		) {
			return '';
		}

		return match($ePayment['card']) {
			Payment::PROCESSING => '<div class="util-annotation">'.s("Débit en cours sur la carte").'</div>',
			Payment::FAILED => '<div class="util-annotation">'.match($ePayment['cardFailure']) {
				Payment::UNREACHABLE => $this->getPaymentUnreachable($ePass, $customer),
				Payment::DECLINED, Payment::EXPIRED, Payment::INSUFFICIENT, Payment::AUTHENTICATION, Payment::OTHER => s("Débit refusé, {value}", mb_strtolower(PaymentUi::p('cardFailure')->values[$ePayment['cardFailure']]))
			}.'</div>',
			Payment::UNKNOWN => '<div class="util-annotation">'.($customer ? s("Ce débit attend encore sa confirmation.") : s("Débit à vérifier chez le prestataire")).'</div>',
			Payment::PAID, NULL => ''
		};

	}

	/**
	 * Un débit qui n'a pas joint le prestataire. Quand le prestataire n'autorise pas la structure à encaisser, c'est son
	 * dossier qui bloque le débit, et seule la structure peut le finir : le client n'en lit rien.
	 */
	protected function getPaymentUnreachable(Pass $ePass, bool $customer): string {

		if($ePass['cardChargesPending'] === NULL) {
			return s("Débit non abouti, prestataire de paiement injoignable");
		}

		return $customer ?
			s("Débit non abouti") :
			s("Débit non abouti, {provider} n'autorise pas votre compte à encaisser. Finissez votre dossier chez {provider}.", ['provider' => encode($ePass['cardChargesPending'])]);

	}

	// La relance qu'attend l'échéance, ou, quand la carte enregistrée va la débiter (`Payment::acceptRemind()`), le jour du débit
	protected function getReminder(Pass $ePass, Payment $ePayment): string {

		if($ePayment->isCardDebitPlanned()) {
			return '<span class="util-annotation">'.s("Débit sur la carte le {value}", \util\DateUi::numeric($ePayment['cardDebitAt'], \util\DateUi::DATE)).'</span>';
		}

		$reminder = $ePayment->getPendingReminder();

		if($reminder === NULL) {
			return '';
		}

		$values = [
			'customer' => $ePass['customer']->getName(),
			'rank' => self::getPaymentRank($ePayment['position']),
			'amount' => \util\TextUi::money($ePayment['amount']),
		];

		[$label, $confirm] = match($reminder) {
			\selling\Invoice::REMINDER_FIRST => [
				s("1<sup>re</sup> relance"),
				s("Envoyer à {customer} une première relance par e-mail pour la {rank} de {amount} ?", $values)
			],
			\selling\Invoice::REMINDER_SECOND => [
				s("2<sup>e</sup> relance"),
				s("Envoyer à {customer} une deuxième relance par e-mail pour la {rank} de {amount} ?", $values)
			],
		};

		return '<a data-ajax="/pass/payment:doRemind" post-id="'.$ePayment['id'].'" class="btn btn-sm btn-outline-primary" '.attr('data-confirm', $confirm).'>'.\Asset::icon('bell').' <span>'.$label.'</span></a>';

	}

	/**
	 * La première rangée, celle de la fiche d'une facture (`\selling\InvoiceUi::getRecordAmount()`) : l'état du
	 * règlement en libellé, le montant en grand, le HT et la TVA en précision, et la teinte des rangées à faire tant que
	 * la souscription attend son règlement.
	 */
	protected function getRecordAmount(Pass $ePass): string {

		$eSale = $ePass['sale'];

		if($ePass['credited']) {
			return $this->getRecordCreditedAmount($ePass);
		}

		// En plusieurs fois, ce qui reste à régler dès un premier règlement, le prix en précision : avant, le reste vaut le prix
		if(
			$ePass['cPayment']->notEmpty() and
			$ePass->isPaid() === FALSE and
			$ePass['paymentPaid'] > 0.0
		) {

			$value = '<span class="util-record-lead">'.\util\TextUi::money($ePass['paymentRemaining']).'</span>';
			$value .= '<div class="util-annotation">'.s("sur {value}", \util\TextUi::money($eSale['priceIncludingVat'])).'</div>';

			return \main\DesignUi::getRecordItem(s("À régler"), $value, class: 'util-record-item-todo');

		}

		$value = '<span class="util-record-lead">'.\util\TextUi::money($eSale['priceIncludingVat']).'</span>';

		$value .= '<div class="util-annotation">';
			$value .= $eSale['hasVat'] ?
				s("{amount} HT, TVA {vat}", ['amount' => \util\TextUi::money($eSale['priceExcludingVat']), 'vat' => \util\TextUi::money($eSale['vat'])]) :
				s("TVA non applicable");
		$value .= '</div>';

		return $ePass->isPaid() ?
			\main\DesignUi::getRecordItem(s("Payée"), $value) :
			\main\DesignUi::getRecordItem(s("À régler"), $value, class: 'util-record-item-todo');

	}

	/**
	 * La tête d'un abonnement réglé par la cagnotte, sans facture ni acompte : ce qui reste dû par les livraisons faites
	 * que la cagnotte n'a pas pu débiter, ou ce qu'elle a réglé sur ce qu'elle débitera, les livraisons annulées exclues.
	 */
	protected function getRecordWalletAmount(Pass $ePass): string {

		$ePass->expects(['paid', 'walletDue', 'walletTotal']);

		$price = \util\TextUi::money($ePass['walletTotal']);

		if($ePass['walletDue'] > 0.0) {
			return \main\DesignUi::getRecordItem(
				s("À régler"),
				'<span class="util-record-lead">'.\util\TextUi::money($ePass['walletDue']).'</span><div class="util-annotation">'.s("{paid} réglés sur {price}", ['paid' => \util\TextUi::money($ePass['paid']), 'price' => $price]).'</div>',
				class: 'util-record-item-todo'
			);
		}

		return \main\DesignUi::getRecordItem(
			s("Réglé"),
			'<span class="util-record-lead">'.\util\TextUi::money($ePass['paid']).'</span><div class="util-annotation">'.s("sur {value}", $price).'</div>'
		);

	}

	/**
	 * La rangée « Règlement » d'un abonnement réglé par la cagnotte : le mode, puis le solde de la cagnotte, qui mène à
	 * elle. Une part due la teinte, et « Créditer » ouvre le crédit de la cagnotte, qui la règle
	 * (`PaymentObserverLib::walletCreated()`). Une cagnotte désactivée n'a pas de solde et ne se crédite pas
	 * (`\selling\Customer::acceptWallet()`) : elle se réactive, comme depuis la fiche du client.
	 */
	protected function getRecordWallet(Pass $ePass): string {

		$ePass->expects(['walletDue']);

		$eCustomer = $ePass['customer'];
		$enabled = $eCustomer->acceptWallet();

		$value = '<div>'.OfferUi::p('paymentMode')->values[Offer::WALLET].'</div>';
		$value .= '<div class="util-annotation"><a href="'.\selling\CustomerUi::url($eCustomer).'?tab=wallet">'.($enabled ? s("Cagnotte {value}", \util\TextUi::money($eCustomer['wallet'])) : s("Cagnotte désactivée")).'</a></div>';

		// Désactivée, la cagnotte ne règle plus les livraisons à venir : à réactiver tant qu'il en reste
		if(
			$ePass['walletDue'] > 0.0 or
			($enabled === FALSE and $ePass['status'] === Pass::ACTIVE)
		) {

			// Le client est celui de la structure de l'abonnement, que la fiche porte entière : la garde d'« Activer la
			// cagnotte » est celle de la fiche du client (`\selling\CustomerUi`), qui lit `isLegal`
			$eCustomer['structure'] = $ePass['structure'];

			if($eCustomer->canWrite() === FALSE) {
				$action = '';
			} else if($enabled) {
				$action = '<a href="/payment/wallet:create?customer='.$eCustomer['id'].'&source='.\payment\Wallet::IN_PAYMENT.'" class="btn btn-sm btn-outline-primary">'.s("Créditer").'</a>';
			} else if($eCustomer->canManage() and $eCustomer->acceptEnableWallet()) {
				$action = '<a href="/payment/wallet:enable?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id'].'" class="btn btn-sm btn-outline-primary">'.s("Activer la cagnotte").'</a>';
			} else {
				$action = '';
			}

			return \main\DesignUi::getRecordItem(
				s("Règlement"),
				$value,
				$action,
				'util-record-item-todo util-record-item-action-below'
			);

		}

		return \main\DesignUi::getRecordItem(s("Règlement"), $value);

	}

	/**
	 * Avec des livraisons annulées, l'abonnement doit son prix moins leur avoir, ou rien quand la résiliation a rendu
	 * ses acomptes (`PaymentLib::getDue()`) : la tête dit le trop-perçu, le reste ou ce qui est payé, le prix en
	 * précision.
	 */
	protected function getRecordCreditedAmount(Pass $ePass): string {

		$price = \util\TextUi::money($ePass['sale']['priceIncludingVat']);
		$before = '<div class="util-annotation">'.(($ePass['canceledAt'] !== NULL) ? s("{value} avant la résiliation", $price) : p("{value} avant l'avoir", "{value} avant les avoirs", $ePass['creditNotes'], ['value' => $price])).'</div>';

		if($ePass['overpaid'] > 0.0) {
			return \main\DesignUi::getRecordItem(s("Trop-perçu"), '<span class="util-record-lead">'.\util\TextUi::money($ePass['overpaid']).'</span>'.$before, class: 'util-record-item-todo');
		}

		$remaining = round($ePass['due'] - $ePass['paid'], 2);

		if($remaining > 0.0) {
			return \main\DesignUi::getRecordItem(s("À régler"), '<span class="util-record-lead">'.\util\TextUi::money($remaining).'</span>'.$before, class: 'util-record-item-todo');
		}

		return \main\DesignUi::getRecordItem(($ePass['due'] > 0.0) ? s("Payée") : s("Soldée"), '<span class="util-record-lead">'.\util\TextUi::money($ePass['due']).'</span>'.$before);

	}

	protected static function getSaleLink(Delivery $eDelivery, bool $customer = FALSE): string {

		if($eDelivery['sale']->empty()) {
			return '';
		}

		return $customer ? self::getCustomerLink($eDelivery['sale']) : \selling\SaleUi::link($eDelivery['sale']);

	}

	// Le numéro d'une vente ou d'un avoir côté client, dans la pastille de `\selling\SaleUi::link()`, qui ouvre sa commande
	// quand le client la voit, et seulement là
	protected static function getCustomerLink(\selling\Sale $eSale): string {

		if($eSale->acceptAccess() === FALSE) {
			return encode($eSale['document']);
		}

		return '<a href="'.\selling\OrderUi::url($eSale).'" class="btn btn-sm btn-outline-number">'.encode($eSale['document']).'</a>';

	}

	protected static function getPrecision(array $parts): string {

		$parts = array_filter($parts, fn(string $part) => $part !== '');

		return ($parts === []) ? '' : '<div class="util-annotation">'.implode(', ', $parts).'</div>';

	}

	// Au stand, le geste se fait au doigt : un bouton de taille normale
	protected static function getDoneButton(Delivery $eDelivery): string {
		return '<a data-ajax="/pass/delivery:doDone" post-id="'.$eDelivery['id'].'" class="btn btn-outline-primary">'.s("Marquer livrée").'</a>';
	}

	/**
	 * La livraison à marquer (`PassLib::fillDeliveries()`) en tête de fiche, sous « À venir » : au stand, le producteur
	 * ouvre la fiche pour ce geste, qui ne doit pas attendre les échéances. Sa rangée dans « Livraisons » garde sa date
	 * et son retard, sans le bouton (`getDatesDeliveries()`).
	 */
	protected function getRecordDue(Pass $ePass, bool $canWrite): string {

		$eDelivery = $ePass['eDeliveryDue'];

		if($eDelivery->empty()) {
			return '';
		}

		$late = $eDelivery->isLate() ? '<b class="util-text-state util-deck-accent-warning">'.s("en retard").'</b>' : '';
		// Une livraison remise à livrer garde sa vente, revenue à Confirmé, jusqu'à la prochaine « Marquer livrée »
		$waiting = $eDelivery['sale']->notEmpty() ? s("{value} à livrer", self::getSaleLink($eDelivery)) : '';

		if($eDelivery['date'] === NULL) {
			$value = mb_ucfirst(self::getRank($eDelivery['rank'])).self::getPrecision([$waiting]);
		} else {
			$value = mb_ucfirst(self::getDate($eDelivery['date'])).self::getPrecision([self::getRank($eDelivery['rank']), $late, $waiting]);
		}

		return \main\DesignUi::getRecordItem(
			s("À livrer"),
			$value,
			($canWrite and $eDelivery->acceptDone()) ? self::getDoneButton($eDelivery) : '',
			'util-record-item-todo util-record-item-action-below'
		);

	}

	/**
	 * Une livraison annulée reste à son rang, marquée, avec l'avoir qui ne porte qu'elle, celui d'« Annuler une
	 * livraison ». L'avoir d'une résiliation, qui porte toutes les livraisons annulées, est dit à la résiliation
	 * (`PaymentLib::fillCreditNotes()`).
	 */
	protected static function getCanceledDelivery(Delivery $eDelivery, bool $customer = FALSE): string {

		$badge = '<span class="badge badge-neutral badge-dot">'.s("Annulée").'</span>';
		$creditNote = (
			$eDelivery['creditNote']->notEmpty() and
			$eDelivery['creditNote']['shared'] === FALSE
		) ? self::getCreditNote($eDelivery['creditNote'], $customer) : '';

		// L'annulée n'a pas de rang, les autres se comptant sans elle (`DeliveryLib::getByPass()`) : son badge en tient la
		// place. Le client lit sa date en retrait, le producteur comme celle des autres livraisons
		$date = ($eDelivery['date'] === NULL) ? '' : mb_ucfirst(self::getDate($eDelivery['date']));
		$value = ($customer and $date !== '') ? '<span class="color-muted">'.$date.'</span>' : $date;

		return \main\DesignUi::getRecordItem($badge, $value.$creditNote);

	}

	/**
	 * Côté client, les livraisons qu'une résiliation annule ensemble, en une rangée sur le modèle de « Faites »
	 * (`getDoneDeliveries()`), qui porte l'avoir de la résiliation quand elle en a un (`PassLib::getCanceledWithPass()`).
	 */
	protected static function getCanceledDeliveries(\Collection $cDeliveryShared): string {

		$first = $cDeliveryShared->first()['date'];
		$last = $cDeliveryShared->last()['date'];

		$value = '<span class="color-muted">'.p("{value} livraison", "{value} livraisons", $cDeliveryShared->count()).'</span>';

		if($first !== NULL and $last !== NULL) {
			$dates = ($first === $last) ?
				s("le {value}", self::getDate($first)) :
				s("du {from} au {to}", ['from' => \util\DateUi::textual($first, self::getDateFormat($first)), 'to' => \util\DateUi::textual($last, self::getDateFormat($last))]);
			$value .= '<div class="util-annotation">'.$dates.'</div>';
		}

		$eSaleCreditNote = $cDeliveryShared->first()['creditNote'];

		if($eSaleCreditNote->notEmpty()) {
			$value .= self::getCreditNote($eSaleCreditNote, TRUE);
		}

		return \main\DesignUi::getRecordItem('<span class="badge badge-neutral badge-dot">'.s("Annulée").'</span>', $value);

	}

	// Une annulée à son rang, ou, côté client, la rangée qui réunit celles d'une résiliation à la place de la première
	protected static function getCanceledRow(Delivery $eDelivery, \Collection $cDeliveryShared, bool $customer): string {

		if($cDeliveryShared->offsetExists($eDelivery['id'])) {
			return $cDeliveryShared->first()->is($eDelivery) ? self::getCanceledDeliveries($cDeliveryShared) : '';
		}

		return self::getCanceledDelivery($eDelivery, $customer);

	}

	// L'avoir, son montant, et ce qui en est remboursé au client
	protected static function getCreditNote(\selling\Sale $eSaleCreditNote, bool $customer = FALSE): string {

		$amount = abs($eSaleCreditNote['priceIncludingVat']);
		$number = $customer ? self::getCustomerLink($eSaleCreditNote) : \selling\SaleUi::link($eSaleCreditNote);

		$h = '<div class="util-annotation">';
			$h .= s("Avoir {number} de {amount}", ['number' => $number, 'amount' => \util\TextUi::money($amount)]);
		$h .= '</div>';

		if($eSaleCreditNote['refunded'] >= $amount) {
			$h .= '<div class="util-annotation">'.($customer ? s("Remboursé") : s("Remboursé au client")).'</div>';
		} else if($eSaleCreditNote['refunded'] > 0.0) {
			$refunded = \util\TextUi::money($eSaleCreditNote['refunded']);
			$h .= '<div class="util-annotation">'.($customer ? s("{value} remboursés", $refunded) : s("{value} remboursés au client", $refunded)).'</div>';
		}

		return $h;

	}

	/**
	 * Une livraison faite, sa date et ses précisions, puis ses deux gestes, chacun à son nom : « Corriger la date », qui
	 * ouvre sur la ligne le champ de sa date (`delivery:doUpdateDate`), et « Remettre à livrer ». « Marquer livrée » pose
	 * le jour du clic ou la date prévue, qui n'est pas toujours celle de la remise ; le champ tient entre la souscription
	 * et aujourd'hui (`DeliveryLib::isDeliveredDate()`).
	 */
	protected static function getDoneDelivery(Delivery $eDelivery, string $value, array $parts, bool $canWrite): string {

		$correct = ($canWrite and $eDelivery->acceptUpdateDate());

		$parts[] = $correct ? \main\QuickInlineUi::action(s("Corriger la date")) : '';
		$parts[] = ($canWrite and $eDelivery->acceptUndo()) ? '<a href="/pass/delivery:undo?id='.$eDelivery['id'].'">'.s("Remettre à livrer").'</a>' : '';

		$view = $value.self::getPrecision($parts);

		if($correct === FALSE) {
			return $view;
		}

		$eSale = $eDelivery['pass']['sale'];
		$min = ($eSale->notEmpty() and $eSale['deliveredAt'] !== NULL) ? $eSale['deliveredAt'] : NULL;

		$form = new \util\FormUi();

		return \main\QuickInlineUi::get(
			'pass-delivery-date-'.$eDelivery['id'],
			$view,
			'/pass/delivery:doUpdateDate',
			['id' => $eDelivery],
			'<div data-wrapper="date">'.$form->date('date', $eDelivery['date'], ['max' => \Clock::date()] + ($min === NULL ? [] : ['min' => $min])).'</div>',
			submitOnBlur: TRUE
		);

	}

	// Les livraisons à faire et les annulées dans l'ordre des dates, puis les faites repliées
	protected function getDatesDeliveries(Pass $ePass, bool $canWrite, bool $customer): string {

		$cDelivery = $ePass['cDelivery'];
		$cDeliveryDone = $ePass['cDeliveryDone'];
		// Côté client, les livraisons de la résiliation tiennent en une rangée (`PassLib::getCanceledWithPass()`)
		$cDeliveryShared = $customer ? $ePass['cDeliveryCanceledWithPass'] : new \Collection();

		$h = '';

		foreach($cDelivery as $eDelivery) {

			if($eDelivery['status'] === Delivery::DONE) {
				continue;
			}

			if($eDelivery['status'] === Delivery::CANCELED) {
				$h .= self::getCanceledRow($eDelivery, $cDeliveryShared, $customer);
				continue;
			}

			$replaced = ($eDelivery['dateInitial'] !== NULL and $eDelivery['dateInitial'] !== $eDelivery['date']) ? s("à la place du {value}", self::getDate($eDelivery['dateInitial'])) : '';
			$value = mb_ucfirst(self::getDate($eDelivery['date']));

			// Une livraison en retard est un rappel pour le producteur : le client lit sa date, sans teinte. Celle que la tête
			// de la fiche donne à marquer (`getRecordDue()`) garde ici sa date et son retard, sans un second bouton
			if($eDelivery->isDue() and $customer === FALSE) {

				$when = $eDelivery->isLate() ? '<b class="util-text-state util-deck-accent-warning">'.s("En retard").'</b>' : s("Aujourd'hui");
				$head = $eDelivery->is($ePass['eDeliveryDue']);

				$h .= \main\DesignUi::getRecordItem(
					self::getRank($eDelivery['rank']),
					$value.self::getPrecision([$when, $replaced, self::getSaleLink($eDelivery)]),
					($head === FALSE and $canWrite and $eDelivery->acceptDone()) ? self::getDoneButton($eDelivery) : '',
					$head ? '' : 'util-record-item-todo util-record-item-action-below'
				);

			} else {

				$h .= \main\DesignUi::getRecordItem(
					self::getRank($eDelivery['rank']),
					$value.self::getPrecision([$replaced, self::getSaleLink($eDelivery, $customer)])
				);

			}

		}

		if($cDeliveryDone->notEmpty()) {
			$h .= $this->getDoneDeliveries($cDeliveryDone, $canWrite, $customer);
		}

		return $h;

	}

	/**
	 * La rangée « Faites », repliée sur le nombre de livraisons faites et leurs dates, qui déplie chacune avec sa vente
	 * et ses gestes (`getDoneDelivery()`), dans le pli d'une rangée de fiche (`util-record-item-fold`).
	 */
	protected function getDoneDeliveries(\Collection $cDeliveryDone, bool $canWrite, bool $customer): string {

		$first = $cDeliveryDone->first()['date'];
		$last = $cDeliveryDone->last()['date'];

		$dates = ($cDeliveryDone->count() === 1) ?
			s("le {value}", self::getDate($first)) :
			s("du {from} au {to}", ['from' => \util\DateUi::textual($first, self::getDateFormat($first)), 'to' => \util\DateUi::textual($last, self::getDateFormat($last))]);

		$value = p("{value} livraison", "{value} livraisons", $cDeliveryDone->count());
		$value .= '<div class="util-annotation">'.$dates.'</div>';

		$value .= '<div class="util-fold-content">';

			foreach($cDeliveryDone as $eDelivery) {

				$replaced = ($eDelivery['dateInitial'] !== NULL and $eDelivery['dateInitial'] !== $eDelivery['date']) ? s("à la place du {value}", self::getDate($eDelivery['dateInitial'])) : '';

				$value .= '<div class="mt-1">';
					$value .= self::getDoneDelivery($eDelivery, self::getRank($eDelivery['rank']).', '.self::getDate($eDelivery['date']), [$replaced, self::getSaleLink($eDelivery, $customer)], $canWrite);
				$value .= '</div>';

			}

		$value .= '</div>';

		return \main\DesignUi::getRecordItem(s("Faites"), $value, fold: TRUE);

	}

	protected function getCountDeliveries(Pass $ePass, bool $canWrite, bool $customer): string {

		$cDeliveryPlanned = $ePass['cDeliveryPlanned'];
		$cDeliveryDone = $ePass['cDeliveryDone'];
		$cDeliveryCanceled = $ePass['cDelivery']->find(fn(Delivery $e) => $e['status'] === Delivery::CANCELED);
		$cDeliveryShared = $customer ? $ePass['cDeliveryCanceledWithPass'] : new \Collection();
		$eDeliveryNext = $ePass['eDeliveryNext'];

		$delivered = '<span class="badge badge-success badge-dot">'.s("Livrée").'</span>';

		$h = '';

		$rank = 0;

		foreach($cDeliveryDone as $eDelivery) {

			$h .= \main\DesignUi::getRecordItem(
				self::getRank(++$rank),
				self::getDoneDelivery($eDelivery, mb_ucfirst(self::getDate($eDelivery['date'])), [$delivered.' '.self::getSaleLink($eDelivery, $customer)], $canWrite)
			);

		}

		// Le producteur lit le nombre à livrer dans « À venir » et marque la prochaine en tête de fiche (`getRecordDue()`) ;
		// le client n'a que cette rangée, sans geste
		if($customer and $cDeliveryPlanned->notEmpty()) {

			// Une livraison remise à livrer garde sa vente, revenue à Confirmé, jusqu'à la prochaine « Marquer livrée ».
			$waiting = ($eDeliveryNext->notEmpty() and $eDeliveryNext['sale']->notEmpty()) ? s("{value} à livrer", self::getSaleLink($eDeliveryNext, $customer)) : '';

			$h .= \main\DesignUi::getRecordItem(
				s("À livrer"),
				p("{value} livraison", "{value} livraisons", $cDeliveryPlanned->count()).self::getPrecision([$waiting])
			);

		}

		foreach($cDeliveryCanceled as $eDelivery) {
			$h .= self::getCanceledRow($eDelivery, $cDeliveryShared, $customer);
		}

		return $h;

	}

	protected static function getCalendarLegend(array $calendar): string {

		$moved = FALSE;

		foreach($calendar as $sheet) {
			if(in_array('moved', $sheet['days'], TRUE)) {
				$moved = TRUE;
			}
		}

		if($moved === FALSE) {
			return '';
		}

		$h = \main\DesignUi::getLegend([
			\main\DesignUi::getLegendItem(s("Livraison décalée"), \main\DesignUi::getCalendarSheetMark('out')),
			\main\DesignUi::getLegendItem(s("Nouvelle date"), \main\DesignUi::getCalendarSheetMark('postponed')),
		], class: 'mb-1');

		return $h;

	}

	/**
	 * Livrée au neutre comme une date passée, la prochaine pleine, une livraison en retard pleine à la teinte d'alerte,
	 * les autres à venir en chiffre seul, une date quittée en contour comme une absence, la date qui la remplace hachurée.
	 */
	protected static function getCalendarDay(?string $state, bool $customer): ?array {

		// Une livraison en retard est un rappel pour le producteur : le client la lit comme une livraison prévue
		if($customer and $state === 'late') {
			$state = 'planned';
		}

		return match($state) {
			NULL => NULL,
			'done' => ['state' => 'muted'],
			'late' => ['state' => 'held', 'warning' => TRUE],
			'next' => ['state' => 'held'],
			'planned' => ['state' => 'plain'],
			'moved' => ['state' => 'out'],
			'replacement' => ['state' => 'postponed'],
		};

	}

	/**
	 * « Résilier l'abonnement » : la « Dernière livraison prise » d'abord, comme « Dernière distribution prise » d'une
	 * souscription d'AMAP, puis ce que la résiliation ferait après elle, un bloc par livraison proposée dont pass.js
	 * montre celui de la livraison choisie (`PassLib::fillCancel()`), le motif et le bouton.
	 */
	public function cancel(Pass $ePass, \Collection $cMethod, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$values = [];

		foreach($ePass['cCancelEnd'] as $id => $eDelivery) {
			$values[$id] = ($id === 0) ? s("Aucune livraison") : self::getDeliveryLabel($eDelivery);
		}

		$h = $form->openAjax('/pass/pass:doCancel', ['class' => 'pass-cancel']);

			$h .= $form->hidden('id', $ePass);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->group(s("Dernière livraison prise"), $form->select('end', $values, $ePass['cancelEnd'], ['required' => TRUE]), ['data-wrapper' => 'end']);

			foreach($ePass['cCancelEnd'] as $id => $eDelivery) {

				$selected = ($id === $ePass['cancelEnd']);

				$h .= '<div data-end="'.$id.'"'.($selected ? '' : ' class="hide"').'>';
					$h .= $this->getCancelWeigh($ePass, $eDelivery['effects']);
					if(
						$eDelivery['effects']['taken'] === FALSE and
						$ePass['refunded'] > 0.0
					) {
						$h .= $this->getRefundFields($form, $cMethod, dated: FALSE, disabled: $selected === FALSE);
					}
				$h .= '</div>';

			}

			$h .= $form->group(s("Motif"), $form->text('canceledReason', NULL, ['placeholder' => s("Facultatif")]), ['data-wrapper' => 'canceledReason']);

			$h .= $form->group(content: $form->submit(s("Résilier"), ['class' => 'btn btn-danger']));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-cancel',
			title: s("Résilier l'abonnement"),
			subTitle: encode($ePass['customer']->getName()),
			body: $h
		);

	}

	// « 3e livraison, jeudi 26 novembre », ou le rang seul d'une livraison sans date d'un nombre de livraisons
	public static function getDeliveryLabel(Delivery $eDelivery): string {

		return ($eDelivery['date'] === NULL) ?
			self::getRank($eDelivery['rank']) :
			self::getRank($eDelivery['rank']).', '.self::getDate($eDelivery['date']);

	}

	protected function getCancelWeigh(Pass $ePass, array $effects): string {

		$consequences = [];

		$cDeliveryCanceled = $effects['cDeliveryCanceled'];

		$numbers = array_values($cDeliveryCanceled->getColumn('rank'));
		$ranks = array_map(fn(int $rank) => ($rank === 1) ? s("1re") : s("{value}e", $rank), $numbers);
		$following = ($numbers === range($numbers[0], $numbers[0] + count($numbers) - 1));

		if($cDeliveryCanceled->count() === $ePass['planned'] + $ePass['done']) {
			$canceled = p("<b>La livraison</b> ne sera pas faite.", "<b>Les {value} livraisons</b> ne seront pas faites.", count($ranks));
		} else if(count($ranks) === 1) {
			$canceled = s("<b>La {value} livraison</b> ne sera pas faite.", $ranks[0]);
		} else if($following and count($ranks) > 3) {
			$canceled = s("<b>Les {first} à {last} livraisons</b> ne seront pas faites.", ['first' => $ranks[0], 'last' => $ranks[count($ranks) - 1]]);
		} else {
			$last = array_pop($ranks);
			$canceled = s("<b>Les {list} et {last} livraisons</b> ne seront pas faites.", ['list' => implode(', ', $ranks), 'last' => $last]);
		}

		$consequences[] = ['icon' => 'calendar-x', 'text' => $canceled];

		if($effects['credit'] > 0.0) {
			$consequences[] = ['icon' => 'dash-circle', 'text' => p(
				"<b>Un avoir de {amount}</b>, son prix, est créé sur la vente de l'abonnement.",
				"<b>Un avoir de {amount}</b>, leur prix, est créé sur la vente de l'abonnement.",
				$cDeliveryCanceled->count(),
				['amount' => \util\TextUi::money($effects['credit'])]
			)];
		}

		if(
			$effects['taken'] and
			$ePass['offer']->isWallet() === FALSE and
			$ePass['sale']['invoice']->empty()
		) {
			$consequences[] = ['icon' => 'receipt', 'text' => s("La facture de l'abonnement est émise aujourd'hui, pour les livraisons prises.")];
		}

		if($ePass['offer']->isWallet()) {

			if($effects['walletRefunded'] > 0.0) {
				$consequences[] = ['icon' => 'piggy-bank', 'text' => s("La cagnotte du client récupère <b>{value}</b>, déjà réglés avant la remise à livrer.", \util\TextUi::money($effects['walletRefunded']))];
			}

			if($effects['walletDue'] > 0.0) {
				$consequences[] = ['icon' => 'wallet', 'text' => s("À son prochain crédit, la cagnotte du client réglera encore {amount} pour les livraisons déjà faites, puis plus rien.", ['amount' => '<b>'.\util\TextUi::money($effects['walletDue']).'</b>'])];
			} else if($ePass['done'] > 0) {
				$consequences[] = ['icon' => 'wallet', 'text' => s("La cagnotte du client a déjà réglé les livraisons faites. Le client ne paie plus rien ensuite.")];
			}

		}

		foreach($cDeliveryCanceled as $eDelivery) {
			if($eDelivery['sale']->notEmpty()) {
				$prepared = ($eDelivery['date'] === NULL) ?
					s("La vente {sale}, déjà préparée pour la {rank}, est annulée.", ['sale' => \selling\SaleUi::link($eDelivery['sale']), 'rank' => self::getRank($eDelivery['rank'])]) :
					s("La vente {sale}, déjà préparée pour la livraison du {date}, est annulée.", ['sale' => \selling\SaleUi::link($eDelivery['sale']), 'date' => self::getDate($eDelivery['date'])]);
				$consequences[] = ['icon' => 'x-circle', 'text' => $prepared];
			}
		}

		$cPaymentRemoved = $effects['cPaymentRemoved'];

		if($effects['paymentsReduced']) {
			$consequences[] = ['icon' => 'bell-slash', 'text' => s("Les échéances pas encore payées sont ramenées à ce qui reste dû, <b>{value} de moins</b>.", \util\TextUi::money($effects['paymentsRemoved']))];
		} else if($cPaymentRemoved->notEmpty()) {
			$consequences[] = ['icon' => 'bell-slash', 'text' => p(
				"<b>{value} échéance</b> pas encore payée, {amount}, n'est plus demandée.",
				"<b>Les {value} échéances</b> pas encore payées, {amount}, ne sont plus demandées.",
				$cPaymentRemoved->count(),
				['amount' => \util\TextUi::money($effects['paymentsRemoved'])]
			)];
		}

		if($effects['overpaid'] > 0.0) {
			$consequences[] = ['icon' => 'cash-coin', 'text' => s("<b>{value} réglés en trop</b> sont à rembourser au client.", \util\TextUi::money($effects['overpaid']))];
		}

		if(
			$effects['taken'] === FALSE and
			$ePass['refunded'] > 0.0
		) {
			$consequences[] = ['icon' => 'dash-circle', 'text' => p(
				"<b>L'acompte réglé, {amount}</b>, est rendu au client, et son remboursement est noté aujourd'hui.",
				"<b>Les {value} acomptes réglés, {amount}</b>, sont rendus au client, et leur remboursement est noté aujourd'hui.",
				$ePass['refundedDeposits'],
				['amount' => \util\TextUi::money($ePass['refunded'])]
			)];
		} else if($effects['taken'] === FALSE) {
			$consequences[] = ['icon' => 'x-circle', 'text' => s("La vente de l'abonnement est annulée.")];
		}

		$rest = [];

		if($ePass['done'] > 0) {
			$rest[] = p("La livraison faite et sa vente ne changent pas.", "Les {value} livraisons faites et leurs ventes ne changent pas.", $ePass['done']);
		}

		if($effects['kept'] > 0) {
			$rest[] = p("La livraison prise d'ici là reste à faire.", "Les {value} livraisons prises d'ici là restent à faire.", $effects['kept']);
		}

		$title = ($effects['kept'] > 0) ?
			p("L'abonnement prendra fin après la livraison prise", "L'abonnement prendra fin après les livraisons prises", $effects['kept']) :
			s("L'abonnement prendra fin aujourd'hui");

		return \main\DesignUi::getWeigh('info', 'slash-circle', $title, NULL, $consequences, $rest, NULL);

	}

	/**
	 * « Annuler un règlement » d'acompte déjà noté, chèque revenu impayé ou saisie fausse (`PassLib::cancelPayment()`) :
	 * le règlement, choisi dans une liste quand l'abonnement en a plusieurs à annuler, puis ce que le geste ferait, un
	 * bloc par règlement dont pass.js montre celui du règlement choisi, le motif et le bouton.
	 */
	public function cancelPayment(Pass $ePass, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$cInvoice = $ePass['cInvoiceDepositCancel'];
		$selected = $cInvoice->first()['depositPayment']['id'];

		$h = $form->openAjax('/pass/pass:doCancelPayment', ['class' => 'pass-cancel-payment']);

			$h .= $form->hidden('id', $ePass);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			if($cInvoice->count() === 1) {
				$h .= $form->hidden('payment', $selected);
			} else {

				$values = [];

				foreach($cInvoice as $id => $eInvoice) {
					$values[$id] = $this->getCancelPaymentLabel($eInvoice);
				}

				$h .= $form->group(s("Règlement"), $form->select('payment', $values, $selected, ['required' => TRUE]), ['data-wrapper' => 'payment']);

			}

			foreach($cInvoice as $id => $eInvoice) {
				$h .= '<div data-payment="'.$id.'"'.(($id === $selected) ? '' : ' class="hide"').'>';
					$h .= $this->getCancelPaymentWeigh($eInvoice);
				$h .= '</div>';
			}

			$h .= $form->group(s("Motif"), $form->text('comment', NULL, ['placeholder' => s("Facultatif")]), ['data-wrapper' => 'comment']);

			$h .= $form->group(content: $form->submit(s("Annuler le règlement")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-cancel-payment',
			title: s("Annuler un règlement"),
			subTitle: encode($ePass['customer']->getName()),
			body: $h
		);

	}

	// « Chèque de 20,00 € du 02/12/2026, acompte FA-2026-485 », ou « Règlement de … » pour un autre mode
	protected function getCancelPaymentLabel(\selling\Invoice $eInvoice): string {

		$ePayment = $eInvoice['depositPayment'];

		$values = [
			'amount' => \util\TextUi::money($ePayment['amountIncludingVat']),
			'date' => \util\DateUi::numeric($ePayment['paidAt']),
			'number' => $eInvoice['number'],
		];

		return ($ePayment['method']['fqn'] === \payment\MethodLib::CHECK) ?
			s("Chèque de {amount} du {date}, acompte {number}", $values) :
			s("Règlement de {amount} du {date}, acompte {number}", $values);

	}

	protected function getCancelPaymentWeigh(\selling\Invoice $eInvoice): string {

		$ePayment = $eInvoice['depositPayment'];

		$values = [
			'amount' => \util\TextUi::money($ePayment['amountIncludingVat']),
			'date' => \util\DateUi::numeric($ePayment['paidAt']),
		];

		$title = ($ePayment['method']['fqn'] === \payment\MethodLib::CHECK) ?
			s("Le chèque de {amount} du {date} ne compte plus comme reçu", $values) :
			s("Le règlement de {amount} du {date} ne compte plus comme reçu", $values);

		$consequences = [];

		$consequences[] = ['icon' => 'dash-circle', 'text' => s("<b>Un avoir de {amount}</b> corrige la facture d'acompte {number}.", [
			'amount' => \util\TextUi::money($eInvoice['priceIncludingVat']),
			'number' => encode($eInvoice['number']),
		])];

		$cPaymentDue = $eInvoice['cPaymentDue'];

		if($cPaymentDue->notEmpty()) {

			$amount = \util\TextUi::money($cPaymentDue->sum('amount'));

			if($cPaymentDue->count() === 1) {
				$due = s("<b>La {rank}, {amount},</b> est de nouveau à régler.", ['rank' => self::getPaymentRank($cPaymentDue->first()['position']), 'amount' => $amount]);
			} else {
				$ranks = array_map(fn(int $position) => ($position === 1) ? s("1re") : s("{value}e", $position), array_values($cPaymentDue->getColumn('position')));
				$last = array_pop($ranks);
				$due = s("<b>Les {list} et {last} échéances, {amount},</b> sont de nouveau à régler.", ['list' => implode(', ', $ranks), 'last' => $last, 'amount' => $amount]);
			}

			$consequences[] = ['icon' => 'bell', 'text' => $due];

		}

		$rest = [
			s("Aucun argent n'est rendu au client."),
			s("Les livraisons ne changent pas."),
		];

		return \main\DesignUi::getWeigh('info', 'file-earmark-minus', $title, NULL, $consequences, $rest, NULL);

	}

	// « Noter le remboursement » du trop-perçu, abonnement résilié ou en cours, d'un montant relu par le serveur
	// (`PassLib::refundOverpaid()`)
	public function refund(Pass $ePass, \Collection $cMethod, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/pass/pass:doRefund');

			$h .= $form->hidden('id', $ePass);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->group(s("Montant"), \util\TextUi::money($ePass['overpaid']));

			$h .= $this->getRefundFields($form, $cMethod, dated: TRUE);

			$h .= $form->group(content: $form->submit(s("Noter le remboursement")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-pass-refund',
			title: s("Noter le remboursement"),
			subTitle: encode($ePass['customer']->getName()),
			body: $h
		);

	}

	/**
	 * Le mode du remboursement, et sa date quand elle se choisit : celui des acomptes d'une résiliation est noté le
	 * jour de leurs avoirs. `$disabled` pour le bloc d'une livraison qui n'est pas choisie, que pass.js rouvre.
	 */
	protected function getRefundFields(\util\FormUi $form, \Collection $cMethod, bool $dated, bool $disabled = FALSE): string {

		$methods = [];

		foreach($cMethod as $eMethod) {
			$methods[$eMethod['id']] = $eMethod['name'];
		}

		// `disabled` se pose ou s'omet : rendu à FALSE, l'attribut resterait vide et désactiverait la liste
		$h = $form->group(
			s("Remboursé par"),
			$form->select('method', $methods, NULL, ['placeholder' => ''] + ($disabled ? ['disabled' => TRUE] : [])),
			['data-wrapper' => 'method']
		);

		if($dated) {
			$h .= $form->group(
				s("Date du remboursement"),
				$form->date('paidAt', \Clock::date(), ['max' => \Clock::date()]),
				['data-wrapper' => 'paidAt']
			);
		}

		return $h;

	}

	/**
	 * La recherche des clients d'un panneau d'ajout : les particuliers, et parmi eux, sur une offre réglée par la
	 * cagnotte, ceux qui peuvent en avoir une (`\selling\Customer::acceptHasWallet()`). L'étape `wallet` de la
	 * souscription refuse encore un point de vente saisi par un autre chemin.
	 */
	public static function getCustomerQuery(Pass $e): array {

		$e->expects(['structure', 'offer' => ['paymentMode']]);

		return [
			'structure' => $e['structure']['id'],
			'type' => \selling\Customer::PRIVATE,
			'new' => TRUE,
			'origin' => 'field'
		] + ($e['offer']->isWallet() ? ['destination' => \selling\Customer::INDIVIDUAL] : []);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Pass::model()->describer($property, [
			'customer' => s("Client"),
			'customers' => s("Clients"),
			'startAt' => s("Première livraison"),
			'price' => s("Prix"),
			'canceledReason' => s("Motif"),
		]);

		switch($property) {

			case 'status' :
				$d->values = [
					Pass::ACTIVE => s("En cours"),
					Pass::CLOSED => s("Terminé"),
					Pass::CANCELED => s("Résilié"),
				];
				break;

			case 'customer' :
				$d->placeholder = s("Tapez le nom d'un client particulier");
				new \selling\CustomerUi()->query($d);
				// Le rang « Ajouter un nouveau client » ouvre le panneau du client, qui crée un particulier et le pose dans ce champ
				$d->autocompleteBody = fn(\util\FormUi $form, Pass $e) => PassUi::getCustomerQuery($e);
				break;

			case 'customers' :
				$d->placeholder = s("Tapez le nom d'un client particulier");
				new \selling\CustomerUi()->query($d, multiple: TRUE);
				$d->autocompleteDefault = fn(Pass $e) => $e['cCustomer'];
				// Le même rang, qui ajoute le client créé à la liste
				$d->autocompleteBody = fn(\util\FormUi $form, Pass $e) => PassUi::getCustomerQuery($e);
				break;

		}

		return $d;

	}

}
?>
