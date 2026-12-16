<?php
namespace amap;

/**
 * La cagnotte de l'adhérent chez le producteur, vue de l'AMAP : ses tuiles sur la fiche d'une
 * souscription, son deck sur l'accueil de l'adhérent, les cagnottes d'un rattachement sur l'onglet
 * Règlements du producteur et la page Règlements du bureau, celles d'un adhérent sur sa fiche, et le
 * panneau « Créditer ». Ce qui s'y lit est préparé par `WalletLib`.
 */
class WalletUi {

	/**
	 * La recharge en ligne, qui ramène à l'écran d'où elle part. L'adresse du retour est absolue :
	 * Stripe y renvoie le navigateur après le paiement (`\stripe\LinkLib::create()`), et SumUp
	 * par son retour (`\sumup\LinkLib::getConfirmationUrl()`). Elle
	 * nomme la fiche rechargée en `wallet`, la recharge y ajoutant `refilled` sans valeur
	 * (`\payment\WalletUi::refill()`) : l'accueil qui montre plusieurs cagnottes ne dit le retour que
	 * sur celle-ci.
	 *
	 * `$site` est le site du retour : l'hôte qui sert l'écran (`\Lime::getHostUrl()`), où la session de
	 * l'adhérent est ouverte, ou www pour un e-mail, qui n'a pas d'hôte à lui.
	 */
	public static function urlRefill(\selling\Customer $eCustomer, string $redirect, string $site): string {
		return '/payment/wallet:refill?id='.$eCustomer['id'].'&redirect='.urlencode(self::getRefillRedirect($eCustomer, $redirect, $site));
	}

	/** L'adresse du retour d'une recharge, que `urlRefill()` et la carte de l'échéancier partagent. */
	public static function getRefillRedirect(\selling\Customer $eCustomer, string $redirect, string $site): string {
		return $site.\util\HttpUi::setArgument($redirect, 'wallet', $eCustomer['id']);
	}

	/**
	 * La carte de l'échéancier, qui recharge la cagnotte du montant de l'échéance
	 * (`WalletLib::getScheduleBySubscription()`) : elle poste directement à la recharge en ligne ce
	 * que son panneau posterait, le retour portant `refilled` comme le sien
	 * (`\payment\WalletUi::refill()`), et la recharge note l'échéance réglée
	 * (`SubscriptionPaymentLib::payByRefill()`).
	 */
	public static function getScheduleRefill(\selling\Customer $eCustomer, string $redirect, string $site): string {

		$eCustomer->expects(['id', 'refillAmount']);

		return '<a data-ajax="/payment/wallet:doRefill" post-id="'.$eCustomer['id'].'" post-amount="'.$eCustomer['refillAmount'].'" post-redirect="'.encode(\util\HttpUi::setArgument(self::getRefillRedirect($eCustomer, $redirect, $site), 'refilled')).'" class="btn btn-outline-primary" data-waiter="'.s("Chargement en cours...").'">'.\Asset::icon('credit-card').' '.s("Régler {value} par carte", \util\TextUi::money($eCustomer['refillAmount'], precision: 0)).'</a>';

	}

	/** « Créditer », le même geste pour le producteur et pour le bureau (`page/wallet.p.php`). */
	public static function urlCredit(Producer $eProducer, \selling\Customer $eCustomer): string {
		return '/amap/wallet:credit?id='.$eProducer['id'].'&customer='.$eCustomer['id'];
	}

	/** « Créditer des cagnottes », les chèques reçus le même jour pour plusieurs cagnottes du rattachement. */
	public static function urlCreditCollection(Producer $eProducer): string {
		return '/amap/wallet:creditCollection?id='.$eProducer['id'];
	}

	/**
	 * Les tuiles du solde, de ce qu'il règle d'avance et, sur une commande par date, de ce qui est
	 * commandé : le prix d'une distribution n'y est pas, l'en-tête de la fiche le dit déjà. Sans
	 * distribution à venir, seul le solde reste. Au retour d'une recharge dont le crédit est arrivé,
	 * les tuiles s'éclairent ; quand il n'est pas encore arrivé, une phrase le dit
	 * (`getRefillReturn()`), et rien ne s'éclaire. `$refillDue`, l'échéance arrivée qu'une recharge
	 * règle d'abord (`getRefillDue()`), se lit sous les tuiles avec ce qui manque (`getCoverage()`).
	 */
	public function getFigures(\selling\Customer $eCustomer, bool $orderByDate, bool $forMember, string $refillDue = ''): string {

		$figures = [
			\main\DesignUi::getFigure(\util\TextUi::money($eCustomer['balance']), $forMember ? s("dans ma cagnotte") : s("dans la cagnotte"))
		];

		if($eCustomer['upcomingAmount'] > 0.0) {

			$figures[] = \main\DesignUi::getFigure((string)$eCustomer['coveredCount'], p("distribution réglée d'avance", "distributions réglées d'avance", $eCustomer['coveredCount']));

			if($orderByDate) {
				$figures[] = \main\DesignUi::getFigure(\util\TextUi::money($eCustomer['upcomingAmount']), s("commandé à venir"));
			}

		}

		$sentences = self::getCoverage($eCustomer, $forMember, $refillDue);

		$h = self::getRefillReturn($eCustomer);

		$classes = [];

		if($eCustomer['refillCredited']) {
			$classes[] = 'util-flash';
		}

		// La ligne qui suit porte la marge du bloc quand elle existe.
		if($sentences === []) {
			$classes[] = 'mb-2';
		}

		$h .= \main\DesignUi::getFigures($figures, implode(' ', $classes));

		if($sentences !== []) {
			$h .= '<p class="color-muted">'.implode(' ', $sentences).'</p>';
		}

		return $h;

	}

	/**
	 * Le solde d'une cagnotte que l'échéancier crédite, en libellé et valeur : ses échéances notées
	 * réglées l'alimentent et ses livraisons la débitent, et ce qui y reste n'est qu'un reste
	 * d'arrondi, qu'aucun geste n'attend (Q2 de la refonte, recette du 24/11). Il se lit
	 * donc comme les moyens acceptés (`SubscriptionUi::getPaymentMethods()`), même à zéro, et
	 * s'éclaire au retour d'une recharge créditée, comme les tuiles.
	 */
	public static function getBalanceTerm(\selling\Customer $eCustomer, bool $forMember): string {

		$eCustomer->expects(['balance', 'refillCredited']);

		$h = '<dt>'.($forMember ? s("Dans ma cagnotte") : s("Dans la cagnotte")).'</dt>';
		// L'éclair porte le montant seul : la colonne des valeurs prend toute la largeur de la liste
		$h .= '<dd>'.($eCustomer['refillCredited'] ? '<span class="util-flash">'.\util\TextUi::money($eCustomer['balance']).'</span>' : \util\TextUi::money($eCustomer['balance'])).'</dd>';

		return $h;

	}

	/** Le même solde seul sous l'échéancier, là où les moyens acceptés ne se lisent pas. */
	public static function getBalanceList(\selling\Customer $eCustomer, bool $forMember): string {
		return '<dl class="util-presentation util-presentation-1 util-presentation-max-content mb-2">'.self::getBalanceTerm($eCustomer, $forMember).'</dl>';
	}

	/**
	 * L'échéance arrivée qu'une recharge qui la couvre règle avant de créditer la cagnotte
	 * (`SubscriptionPaymentLib::payByRefill()`, qui ne note que ce que le crédit couvre), avec son
	 * montant et sa date, en une phrase que `getFigures()` place avant ce qui manque : rien quand
	 * aucune n'est arrivée.
	 */
	public static function getRefillDue(\selling\Customer $eCustomer): string {

		$eCustomer->expects(['eSubscriptionPaymentNext']);

		$eSubscriptionPayment = $eCustomer['eSubscriptionPaymentNext'];

		if($eSubscriptionPayment->empty()) {
			return '';
		}

		return s("Une recharge d'au moins {amount} règle d'abord l'échéance du {day}, sur votre contrat {contract}.", [
			'amount' => \util\TextUi::money($eSubscriptionPayment['amount']),
			'day' => self::getDay($eSubscriptionPayment['dueAt']),
			'contract' => encode($eSubscriptionPayment['subscription']['contract']['name'])
		]);

	}

	/**
	 * Ce que la carte de l'échéancier règle, pour le titulaire qui la voit, d'après le cas que
	 * `WalletLib::getScheduleBySubscription()` a posé. L'échéance d'un autre contrat de la fiche se
	 * nomme : la recharge règle d'abord la plus ancienne échéance arrivée, quel qu'en soit le contrat.
	 */
	public static function getScheduleRefillSentences(\selling\Customer $eCustomer, Subscription $eSubscription): array {

		$eCustomer->expects(['refill', 'refillCase', 'refillAmount', 'refillRest', 'refillUpcomingAt', 'eSubscriptionPaymentNext']);

		if($eCustomer['refill'] === FALSE or $eCustomer['refillCase'] === NULL) {
			return [];
		}

		if($eCustomer['refillCase'] === 'upcoming') {
			return [s("Vous pourrez régler par carte votre prochaine échéance à partir du {value}.", self::getDay($eCustomer['refillUpcomingAt']))];
		}

		$eSubscriptionPayment = $eCustomer['eSubscriptionPaymentNext'];
		$day = self::getDay($eSubscriptionPayment['dueAt']);

		$sentences = [];

		if($eSubscriptionPayment['subscription']->is($eSubscription) === FALSE) {
			$sentences[] = s("La carte règle d'abord l'échéance du {day} de votre contrat {contract}.", ['day' => $day, 'contract' => encode($eSubscriptionPayment['subscription']['contract']['name'])]);
		}

		$rest = \util\TextUi::money($eCustomer['refillRest']);
		$amount = \util\TextUi::money($eCustomer['refillAmount'], precision: 0);

		$sentences[] = match($eCustomer['refillCase']) {
			'exact' => s("La carte règle l'échéance du {value}.", $day),
			'rounded' => s("La carte règle l'échéance du {day}, arrondie à l'euro supérieur, et {rest} restent dans votre cagnotte.", ['day' => $day, 'rest' => $rest]),
			'minimum' => s("La recharge par carte est d'au moins {amount}. Elle règle l'échéance du {day}, et {rest} restent dans votre cagnotte.", ['amount' => $amount, 'day' => $day, 'rest' => $rest]),
			'fixed' => s("La recharge par carte est de {amount}. Elle règle l'échéance du {day}, et {rest} restent dans votre cagnotte.", ['amount' => $amount, 'day' => $day, 'rest' => $rest]),
			'refused' => s("La recharge par carte ne couvre pas l'échéance du {value}, que vous réglez auprès du producteur.", $day)
		};

		return $sentences;

	}

	/** Le retour d'une recharge dont le crédit n'est pas encore arrivé (`WalletLib::fillRefill()`). */
	public static function getRefillReturn(\selling\Customer $eCustomer): string {

		if($eCustomer['refillPending'] === FALSE) {
			return '';
		}

		return '<p class="mb-2">'.\Asset::icon('hourglass-split').' '.s("Votre paiement est accepté, et arrive sur votre cagnotte dans quelques instants.").'</p>';

	}

	/**
	 * Ce que les tuiles ne disent pas : jusqu'où le solde règle, ce qui manque et pour quelle date,
	 * ce qui restera à la fin des contrats, et les autres contrats que la même cagnotte règle, sans quoi le
	 * compte des distributions réglées d'avance paraîtrait faux à qui ne lit que celui-ci.
	 * L'échéance qu'une recharge règle d'abord passe juste avant ce qui manque, dans l'ordre où la
	 * recharge les règle (recette du 24/11).
	 */
	protected static function getCoverage(\selling\Customer $eCustomer, bool $forMember, string $refillDue): array {

		$sentences = [];

		if($eCustomer['upcomingAmount'] > 0.0 and $eCustomer['coversSeason']) {

			$sentences[] = s("Toutes les distributions à venir sont réglées.");

			if($eCustomer['beyondSeason'] > 0.0) {
				$contracts = self::countContractsUpcoming($eCustomer);
				$beyond = ['amount' => \util\TextUi::money($eCustomer['beyondSeason'])];

				$sentences[] = $forMember
					? p("{amount} resteront dans votre cagnotte à la fin du contrat.", "{amount} resteront dans votre cagnotte à la fin des contrats.", $contracts, $beyond)
					: p("{amount} resteront dans la cagnotte à la fin du contrat.", "{amount} resteront dans la cagnotte à la fin des contrats.", $contracts, $beyond);
			}

		} else if($eCustomer['coveredUntil'] !== NULL) {
			$sentences[] = s("Jusqu'au {value} compris.", self::getDay($eCustomer['coveredUntil']));
		}

		if($refillDue !== '') {
			$sentences[] = $refillDue;
		}

		if($eCustomer['missing'] > 0.0) {

			$sentences[] = ($eCustomer['uncoveredAt'] !== NULL)
				? s("Il manque {amount} pour la distribution du {day}.", ['amount' => \util\TextUi::money($eCustomer['missing']), 'day' => self::getDay($eCustomer['uncoveredAt'])])
				: s("Il manque {value} pour régler les distributions déjà livrées.", \util\TextUi::money($eCustomer['missing']));

		}

		if($eCustomer['contractsOther'] !== []) {

			$contracts = implode(', ', array_map(fn(string $name) => encode($name), $eCustomer['contractsOther']));

			$sentences[] = $forMember
				? s("Votre cagnotte règle aussi {value}.", $contracts)
				: s("La cagnotte règle aussi {value}.", $contracts);

		}

		return $sentences;

	}

	/**
	 * Le deck d'une cagnotte sur l'accueil. Celle qui ne règle pas la prochaine distribution réclame
	 * un geste : elle prend l'accent des choses à faire et dit ce qui manque, avant quand. Une
	 * cagnotte qui règle d'avance dit jusqu'où.
	 *
	 * « Recharger » est une porte et non le bloc entier : son verbe dit un geste que rien d'autre sur
	 * le deck ne dit, et sans recharge en ligne le deck ne mène nulle part.
	 */
	public function getHome(\selling\Customer $eCustomer, string $redirect): string {

		$accent = $eCustomer['due'] ? ' util-deck-accent-todo' : '';
		$flash = $eCustomer['refillCredited'] ? ' util-flash' : '';

		$h = '<div class="util-deck'.$accent.$flash.' mb-2">';

			$h .= \main\DesignUi::getDeckHead('wallet2', 'commercialisation', s("Ma cagnotte chez {value}", encode($eCustomer['structure']['name'])), self::getHomeSummary($eCustomer));

			if($eCustomer['refillPending']) {
				$h .= '<div class="util-deck-band util-deck-band-state">'.s("Votre paiement est accepté, et arrive sur votre cagnotte dans quelques instants.").'</div>';
			} else if($eCustomer['due']) {
				$h .= '<div class="util-deck-band util-deck-band-state">'.self::getHomeDue($eCustomer).'</div>';
			}

			if($eCustomer['refill']) {
				$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-1">';
					$h .= '<a href="'.self::urlRefill($eCustomer, $redirect, \Lime::getHostUrl()).'" class="btn btn-sm btn-commercialisation-light">'.\Asset::icon('credit-card').' '.s("Recharger").'</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	protected static function getHomeSummary(\selling\Customer $eCustomer): string {

		$balance = '<b>'.\util\TextUi::money($eCustomer['balance']).'</b>';

		if($eCustomer['upcomingAmount'] > 0.0 and $eCustomer['coversSeason']) {
			return p("{balance} · réglé jusqu'à la fin du contrat", "{balance} · réglé jusqu'à la fin des contrats", self::countContractsUpcoming($eCustomer), ['balance' => $balance]);
		}

		if($eCustomer['coveredUntil'] !== NULL) {
			return s("{balance} · réglé jusqu'au {day}", ['balance' => $balance, 'day' => self::getDay($eCustomer['coveredUntil'])]);
		}

		return $balance;

	}

	protected static function getHomeDue(\selling\Customer $eCustomer): string {

		$missing = \util\TextUi::money($eCustomer['missing']);

		return ($eCustomer['uncoveredAt'] !== NULL)
			? s("{amount} à recharger avant la distribution du {day}", ['amount' => $missing, 'day' => self::getDay($eCustomer['uncoveredAt'])])
			: s("{value} à recharger pour les distributions déjà livrées", $missing);

	}

	/**
	 * Le tableau Cagnotte de l'onglet Règlements, le même au bureau (`$forCollective`) : un groupe par
	 * ce que la cagnotte demande (`SubscriptionPaymentLib::getModesByProducer()`), et sur chaque rang
	 * l'adhérent, la cagnotte (`getGauge()`), ce qui lui manque ou ce qui reste à rendre, et les gestes.
	 * Les contrats ont leur colonne quand les rangs d'un groupe n'ont pas tous les mêmes, et la tête du
	 * groupe les dit sinon, comme dans les autres modes. « Créditer » s'offre à chaque cagnotte,
	 * « Rendre » au solde d'un ancien adhérent, chez le producteur seulement, qui seul tient la caisse
	 * de la cagnotte.
	 */
	public function getModeTable(Producer $eProducer, array $groups, bool $forCollective): string {

		\Asset::css('amap', 'subscription.css');

		$withContract = array_any($groups, fn(array $group) => $group['withContract']);

		$h = '<div class="util-table util-table-even amap-payment-remise amap-payment-wallet'.($withContract ? ' amap-payment-wallet-contracts' : '').' util-table-stack util-table-stack-compact util-list-cards">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				if($withContract) {
					$h .= '<div>'.s("Contrats").'</div>';
				}
				$h .= '<div>'.s("Cagnotte").'</div>';
				$h .= '<div></div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($groups as $group) {

				$title = match($group['type']) {
					'late' => s("En retard"),
					'toCredit' => s("À créditer"),
					'toReturn' => s("À rendre"),
					'nothing' => s("Rien à régler")
				};

				$h .= SubscriptionPaymentUi::getGroupTitle($group, $title);

				foreach($group['rows'] as ['eCustomer' => $eCustomer, 'amount' => $amount, 'gauge' => $gauge]) {

					$h .= '<div class="util-table-row">';
						$h .= $this->getMember($eProducer, $eCustomer, $forCollective);
						if($withContract) {
							$h .= '<div>'.($group['withContract'] ? implode(', ', array_unique($eCustomer['cSubscription']->makeArray(fn(Subscription $eSubscription) => encode($eSubscription['contract']['name'])))) : '').'</div>';
						}
						$h .= '<div class="util-table-stack-block" data-jauge>'.self::getGauge($eCustomer, $group['type'], $gauge).'</div>';
						$h .= '<div class="text-end util-table-stack-action">';
							if($amount !== NULL) {
								$h .= '<b>'.\util\TextUi::money($amount).'</b>';
								if(in_array($group['type'], ['late', 'toCredit'], TRUE)) {
									$h .= '<div class="util-annotation amap-payment-wallet-due">'.self::getDueState($eCustomer).'</div>';
								}
							}
						$h .= '</div>';
						$h .= '<div class="text-end util-table-stack-action">';

							if($group['type'] === 'toReturn') {
								if($forCollective === FALSE and $eCustomer->canWrite()) {
									$h .= '<a href="/payment/wallet:create?customer='.$eCustomer['id'].'&source='.\payment\Wallet::OUT_MANUAL.'" class="btn btn-sm btn-outline-primary">'.\main\DesignUi::getGestureLabel('dash-circle-fill', s("Rendre")).'</a> ';
								}
							} else if($eProducer->assertCredit()) {
								$h .= '<a href="'.self::urlCredit($eProducer, $eCustomer).'" class="btn btn-sm btn-outline-primary">'.\main\DesignUi::getGestureLabel('plus-circle', s("Créditer")).'</a> ';
							}

							// La roue n'a pas de titre : le nom de l'adhérent, en tête du rang, le donne déjà.
							$h .= \main\DesignUi::getGear(SubscriptionPaymentUi::getHistoryItem($eProducer, $eCustomer, $forCollective), class: 'btn-sm');

						$h .= '</div>';
					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La cellule Cagnotte d'un rang. Une cagnotte à qui il manque de quoi régler a sa jauge (`$gauge`), le
	 * solde en part pleine et ce qui manque en part hachurée, et son solde dessous ; l'échéance du manque se
	 * lit sous le montant (`getDueState()`). Une cagnotte sans rien à régler dit jusqu'où elle règle, et son
	 * solde dessous. Le solde à rendre se dit seul.
	 */
	protected static function getGauge(\selling\Customer $eCustomer, string $type, ?array $gauge): string {

		$balance = '<div class="util-annotation amap-payment-wallet-balance" data-solde>'.s("Solde {value}", \util\TextUi::money($eCustomer['balance'])).'</div>';

		if($type === 'nothing') {

			$covered = ($eCustomer['upcomingAmount'] === 0.0)
				? s("Aucune distribution à venir")
				: self::getCoveredSentence($eCustomer);

			return '<div>'.$covered.'</div>'.$balance;

		}

		$h = '';

		if($gauge !== NULL) {
			$h .= \main\DesignUi::getProgress([[$gauge['done'], 'done'], [$gauge['missing'], 'missing']]);
		}

		return $h.$balance;

	}

	/** Pour quand il manque de quoi régler : la date de la distribution, ou « déjà livré » pour des paniers livrés. */
	protected static function getDueState(\selling\Customer $eCustomer): string {

		return ($eCustomer['uncoveredAt'] === NULL)
			? s("déjà livré")
			: s("pour le {value}", self::getDay($eCustomer['uncoveredAt']));

	}

	/**
	 * Les cagnottes d'un adhérent sur sa fiche, une par producteur : ce que chacune couvre
	 * ou ce qui lui manque, et son solde.
	 */
	public function getByMember(\Collection $cCustomer): string {

		if($cCustomer->empty()) {
			return '';
		}

		\Asset::css('amap', 'subscription.css');

		$h = \main\DesignUi::getTitle('h2', s("Cagnottes"));

		$h .= '<div class="util-table util-table-even amap-payment-remise util-table-stack util-list-cards mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Producteur").'</div>';
				$h .= '<div class="amap-payment-remise-contract">'.s("Couvre").'</div>';
				$h .= '<div class="text-end">'.s("Solde").'</div>';
			$h .= '</div>';

			foreach($cCustomer as $eCustomer) {

				$eProducer = $eCustomer['eProducer'];

				$h .= '<div class="util-table-row">';
					$h .= '<div>';
						$h .= encode($eProducer['producer']['name']);
						$h .= '<div class="util-annotation">'.implode(', ', $eCustomer['cSubscription']->makeArray(fn(Subscription $eSubscription) => encode($eSubscription['contract']['name']))).'</div>';
					$h .= '</div>';
					$h .= '<div class="amap-payment-remise-contract">';
						if($eCustomer['due']) {
							$h .= self::getMissing($eCustomer);
						} else {
							$h .= self::getCovered($eCustomer);
						}
						$h .= $this->getCredit($eProducer, $eCustomer, TRUE);
					$h .= '</div>';
					$h .= '<div class="text-end util-table-stack-action" data-label="'.s("Solde").'">'.\util\TextUi::money($eCustomer['balance']).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Jusqu'où la cagnotte règle. Au bureau, la tête « Couvre » nomme la valeur ; dans la pile du
	 * téléphone, qui la retire, la valeur se dit en phrase, que le CSS ne sait pas écrire à partir
	 * d'elle (« Réglé jusqu'à la fin des contrats » pour « jusqu'à la fin des contrats »).
	 */
	protected static function getCovered(\selling\Customer $eCustomer): string {

		if($eCustomer['upcomingAmount'] === 0.0) {
			return '<span class="color-muted">'.s("aucune distribution à venir").'</span>';
		}

		if($eCustomer['coversSeason']) {
			// La phrase du téléphone, que le CSS ne sait pas écrire à partir de la valeur.
			return '<span class="hide-sm-down">'.p("jusqu'à la fin du contrat", "jusqu'à la fin des contrats", self::countContractsUpcoming($eCustomer)).'</span><span class="hide-md-up">'.self::getCoveredSentence($eCustomer).'</span>';
		}

		// La phrase du téléphone, que le CSS ne sait pas écrire à partir de la valeur.
		return '<span class="hide-sm-down">'.s("jusqu'au {value}", self::getDay($eCustomer['coveredUntil'])).'</span><span class="hide-md-up">'.self::getCoveredSentence($eCustomer).'</span>';

	}

	/** Jusqu'où règle une cagnotte qui a des distributions à venir, en tête de phrase. */
	protected static function getCoveredSentence(\selling\Customer $eCustomer): string {

		return $eCustomer['coversSeason']
			? p("Réglé jusqu'à la fin du contrat", "Réglé jusqu'à la fin des contrats", self::countContractsUpcoming($eCustomer))
			: s("Réglé jusqu'au {value}", self::getDay($eCustomer['coveredUntil']));

	}

	/** Ce qui manque à une cagnotte qui ne règle pas sa prochaine distribution, et pour quand. */
	protected static function getMissing(\selling\Customer $eCustomer): string {

		$missing = \util\TextUi::money($eCustomer['missing']);

		return ($eCustomer['uncoveredAt'] !== NULL)
			? s("Il manque {amount} pour le {day}", ['amount' => $missing, 'day' => self::getDay($eCustomer['uncoveredAt'])])
			: s("Il manque {value} pour les distributions déjà livrées", $missing);

	}

	/**
	 * L'adhérent, son nom menant à sa fiche. Le producteur ouvre la souscription du premier contrat que
	 * sa cagnotte règle, le bureau la fiche de l'adhérent, qui les montre toutes.
	 */
	protected function getMember(Producer $eProducer, \selling\Customer $eCustomer, bool $forCollective): string {

		$eSubscription = $eCustomer['cSubscription']->first();

		$url = $forCollective
			? CustomerUi::url($eSubscription['customer'])
			: SubscriptionUi::url($eProducer['producer'], $eSubscription);

		return '<div><a href="'.$url.'" class="util-list-subject">'.encode($eCustomer->getName()).'</a></div>';

	}

	/**
	 * « Créditer » une cagnotte, pour qui en a le droit, à la teinte de l'écran qui le porte : celle du
	 * collectif chez le bureau, celle du commerce chez le producteur.
	 */
	protected function getCredit(Producer $eProducer, \selling\Customer $eCustomer, bool $forCollective): string {

		if($eProducer->assertCredit() === FALSE) {
			return '';
		}

		$class = $forCollective ? 'btn-amap-light' : 'btn-commercialisation-light';

		return '<div class="amap-payment-remise-credit-action"><a href="'.self::urlCredit($eProducer, $eCustomer).'" class="btn btn-sm '.$class.'">'.\Asset::icon('plus-circle').' '.s("Créditer").'</a></div>';

	}

	/**
	 * « Créditer des cagnottes », pour qui en a le droit, à droite du titre du tableau des cagnottes, au
	 * producteur comme au bureau.
	 */
	public function getCreditCollection(Producer $eProducer): string {

		if($eProducer->assertCredit() === FALSE) {
			return '';
		}

		return '<a href="'.self::urlCreditCollection($eProducer).'" class="btn btn-outline-primary">'.s("Créditer des cagnottes").'</a>';

	}

	/**
	 * « Créditer » une cagnotte d'un chèque reçu : son solde et ce qu'il couvre, puis le montant, le
	 * jour où le chèque a été reçu et la banque et les numéros du chèque. Le moyen ne se choisit pas,
	 * c'est un chèque (`WalletLib::credit()`).
	 *
	 * Ouvert depuis la feuille de distribution, le panneau lui poste le rang qu'il redessine
	 * (`$sheet`, `SheetUi::getRowInput()`).
	 */
	public function credit(Producer $eProducer, \selling\Customer $eCustomer, \payment\Wallet $eWallet, array $sheet = []): \Panel {

		$form = new \util\FormUi();

		if($sheet === []) {

			$h = $form->openAjax('/amap/wallet:doCredit');

				$h .= $form->hidden('id', $eProducer);
				$h .= $form->hidden('customer', $eCustomer);

		} else {

			$h = $form->openAjax('/amap/sheet:doCredit');

				foreach($sheet as $name => $value) {
					$h .= $form->hidden($name, $value);
				}

		}

			$balance = '<b>'.\util\TextUi::money($eCustomer['balance']).'</b>';

			if($eCustomer['due']) {
				$balance .= '<div class="color-muted">'.self::getMissing($eCustomer).'</div>';
			} else if($eCustomer['upcomingAmount'] > 0.0) {
				$balance .= '<div class="color-muted">'.self::getCoveredSentence($eCustomer).'</div>';
			}

			$h .= $form->group(s("Solde actuel"), $balance);

			// Le schéma de la ligne admet plus que ce que le solde peut contenir (`Wallet::amount.bounds`).
			$h .= $form->dynamicGroup($eWallet, 'amount', function(\PropertyDescriber $d) {
				$d->attributes = ['max' => \selling\Customer::model()->getPropertyRange('wallet')[1]];
			});

			$h .= $form->dynamicGroup($eWallet['payment'], 'paidAt', function(\PropertyDescriber $d) {
				$d->label = s("Date de réception");
			});

			// L'aide de `payment` parle du client et de son compte client, que l'adhérent d'une AMAP n'a pas.
			$h .= $form->dynamicGroup($eWallet, 'description', function(\PropertyDescriber $d) {
				$d->label = s("Banque et numéros");
				$d->placeholder = s("La Banque Postale, chèque 1201");
				$d->labelAfter = NULL;
			});

			$h .= $form->group(
				content: $form->submit(s("Créditer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-wallet-credit',
			title: self::getCreditTitle($eCustomer),
			subTitle: encode($eProducer['producer']['name']),
			body: $h
		);

	}

	/**
	 * « Créditer des cagnottes » : les chèques reçus le même jour, une ligne par cagnotte du
	 * rattachement (`WalletLib::getForCreditCollection()`). La date de réception est dite une fois, puis
	 * chaque rang porte le solde et ce qui reste à régler, le montant et la banque et les numéros du
	 * chèque, et le solde après crédit. Le moyen ne se choisit pas, c'est un chèque
	 * (`WalletLib::creditCollection()`).
	 *
	 * Le rang poste sa fiche à son index (`customer[0]`, `amount[0]`) : les refus de `buildIndex()` se
	 * posent sur le rang qu'ils visent. Le pied, collé au bas du panneau, compte les cagnottes et le
	 * total, et `AmapWallet.refreshCreditCollection()` (`static/js/wallet.js`) le tient à jour à chaque
	 * saisie, comme le solde après crédit. Le serveur refait tout : le script ne décide de rien.
	 */
	public function creditCollection(Producer $eProducer, \Collection $cCustomer, \payment\Wallet $eWallet): \Panel {

		\Asset::css('amap', 'wallet.css');
		\Asset::js('amap', 'wallet.js');

		$form = new \util\FormUi();

		if($cCustomer->empty()) {

			return new \Panel(
				id: 'panel-amap-wallet-credit-collection',
				title: s("Créditer des cagnottes"),
				subTitle: encode($eProducer['producer']['name']),
				body: '<div class="util-empty">'.s("Aucun adhérent ne règle ce producteur par la cagnotte.").'</div>'
			);

		}

		$h = $form->hidden('id', $eProducer);

		$h .= $form->dynamicGroup($eWallet['payment'], 'paidAt', function(\PropertyDescriber $d) {
			$d->label = s("Date de réception");
			$d->after = \util\FormUi::info(s("Banque et numéros, par exemple « La Banque Postale, chèque 1201 »."));
		});

		$h .= '<div class="util-table util-table-even util-table-stack util-list-cards amap-wallet-credit-collection">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div class="text-end">'.s("Cagnotte (€)").'</div>';
				$h .= '<div>'.s("À créditer").'</div>';
				$h .= '<div>'.s("Banque et numéros").'</div>';
				$h .= '<div class="text-end">'.s("Après crédit (€)").'</div>';
			$h .= '</div>';

			foreach($cCustomer->getIds() as $index => $customer) {
				$h .= self::getCreditCollectionRow($form, $eWallet, $cCustomer[$customer], $index);
			}

		$h .= '</div>';

		$footer = '<div class="flex-align-center flex-justify-space-between">';
			$footer .= '<div id="amap-wallet-credit-collection-count" '.attrs([
				'data-label-none' => s("Aucune cagnotte à créditer"),
				'data-label-singular' => s("{count} cagnotte à créditer, {amount}", ['count' => '{count}', 'amount' => '{amount}']),
				'data-label-plural' => s("{count} cagnottes à créditer, {amount}", ['count' => '{count}', 'amount' => '{amount}']),
				'data-error-singular' => s("{count} ligne à corriger avant de créditer", ['count' => '{count}']),
				'data-error-plural' => s("{count} lignes à corriger avant de créditer", ['count' => '{count}'])
			]).'>'.s("Aucune cagnotte à créditer").'</div>';
			$footer .= $form->submit(s("Créditer"), ['disabled' => TRUE]);
		$footer .= '</div>';

		return new \Panel(
			id: 'panel-amap-wallet-credit-collection',
			title: s("Créditer des cagnottes"),
			subTitle: encode($eProducer['producer']['name']),
			dialogOpen: $form->openAjax('/amap/wallet:doCreditCollection', ['id' => 'amap-wallet-credit-collection', 'class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer
		);

	}

	/**
	 * Un rang de « Créditer des cagnottes ».
	 */
	protected static function getCreditCollectionRow(\util\FormUi $form, \payment\Wallet $eWallet, \selling\Customer $eCustomer, int $index): string {

		$h = '<div class="util-table-row" data-balance="'.$eCustomer['balance'].'">';

			$h .= '<div>';
				$h .= $form->hidden('customer['.$index.']', $eCustomer);
				$h .= '<span class="util-list-subject">'.encode($eCustomer->getName()).'</span>';
				$h .= '<div class="util-annotation">'.implode(', ', array_unique($eCustomer['cSubscription']->makeArray(fn(Subscription $eSubscription) => encode($eSubscription['contract']['name'])))).'</div>';
			$h .= '</div>';

			$h .= '<div class="text-end util-table-stack-action" data-label="'.s("Cagnotte (€)").'">';
				$h .= \util\TextUi::number($eCustomer['balance'], 2);
				$h .= self::getCreditCollectionState($eCustomer);
			$h .= '</div>';

			// Le schéma de la ligne admet plus que ce que le solde peut contenir (`Wallet::amount.bounds`) :
			// chaque rang est borné à ce qui reste sous le plafond de sa cagnotte, que le pied lit.
			$h .= '<div data-wrapper="amount['.$index.']" data-label="'.s("À créditer").'">';
				$h .= $form->dynamicField($eWallet, 'amount', function(\PropertyDescriber $d) use($index, $eCustomer) {
					$d->name = 'amount['.$index.']';
					$d->attributes = [
						'max' => self::getCreditCollectionMax($eCustomer)
					];
				});
			$h .= '</div>';

			$h .= '<div data-wrapper="description['.$index.']" data-label="'.s("Banque et numéros").'">';
				$h .= $form->dynamicField($eWallet, 'description', function(\PropertyDescriber $d) use($index) {
					$d->name = 'description['.$index.']';
					$d->placeholder = NULL;
				});
			$h .= '</div>';

			$h .= '<div class="text-end" data-label="'.s("Après crédit (€)").'" data-after></div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qu'un rang peut créditer : ce qui reste sous le plafond de la cagnotte. Le plafond d'un crédit
	 * (`Wallet::amount`) est cent fois plus haut, aucun solde ne l'atteint.
	 */
	public static function getCreditCollectionMax(\selling\Customer $eCustomer): float {
		return round(\selling\Customer::model()->getPropertyRange('wallet')[1] - $eCustomer['balance'], 2);
	}

	/**
	 * Sous le solde d'un rang, ce qui reste à régler : le retard, comme l'onglet Règlements le dit, ce
	 * qui manque pour la première distribution que le solde ne couvre pas, ou jusqu'où il couvre.
	 */
	protected static function getCreditCollectionState(\selling\Customer $eCustomer): string {

		if($eCustomer['owed'] > 0.0) {
			return '<div class="util-text-state util-deck-accent-warning">'.s("{value} en retard", \util\TextUi::money($eCustomer['owed'])).'</div>';
		}

		if($eCustomer['missing'] > 0.0 and $eCustomer['uncoveredAt'] !== NULL) {
			return '<div class="util-annotation">'.s("{amount} le {day}", ['amount' => \util\TextUi::money($eCustomer['missing']), 'day' => \util\DateUi::numeric($eCustomer['uncoveredAt'], \util\DateUi::DAY_MONTH)]).'</div>';
		}

		if($eCustomer['upcomingAmount'] > 0.0) {
			return '<div class="util-annotation">'.self::getCoveredSentence($eCustomer).'</div>';
		}

		return '';

	}

	/**
	 * « Créditer la cagnotte de Anatole », « Créditer la cagnotte d'Olivier » : l'élision de
	 * `\entry\IntentionUi::of()`, que le titre de l'historique des règlements reprend aussi
	 * (`PaymentHistoryUi::getPanel()`).
	 */
	protected static function getCreditTitle(\selling\Customer $eCustomer): string {
		return s("Créditer la cagnotte {value}", \entry\IntentionUi::of(encode($eCustomer->getName()), lower: FALSE));
	}

	/**
	 * Le nombre de contrats dont la cagnotte règle encore des distributions, chacun compté une fois,
	 * comme `SubscriptionLib::countContractsRunning()` : les textes d'une cagnotte qui règle tout
	 * disent la fin « du contrat » ou « des contrats » selon lui.
	 */
	protected static function countContractsUpcoming(\selling\Customer $eCustomer): int {
		return count(array_unique(array_merge(...array_values($eCustomer['upcomingContracts']))));
	}

	/** Le jour comme l'écran des distributions l'écrit (`DistributionUi::getDayTitle()`), en milieu de phrase. */
	protected static function getDay(string $date): string {
		return lcfirst(DistributionUi::getDayTitle($date));
	}

}
?>
