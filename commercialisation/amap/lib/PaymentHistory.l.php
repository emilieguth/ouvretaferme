<?php
namespace amap;

/**
 * L'historique des règlements d'un adhérent chez un producteur de son AMAP, ouvert par « Historique »
 * sur sa ligne de l'onglet Règlements du producteur et de la page Cagnottes du bureau
 * (`page/subscriptionPayment.p.php`) : ce qui reste à venir, puis ce qui lui a été demandé et ce qu'il
 * a réglé, le plus récent en tête.
 *
 * Le producteur y lit tout ce qui touche aux contrats du rattachement : les lignes de la cagnotte, les
 * distributions livrées et les factures émises avec ce qui les a réglées, les échéances arrivées et
 * celles qu'il a notées réglées. Le bureau n'y lit que la cagnotte : les débits qui règlent une
 * distribution du rattachement, et les crédits notés par un membre de l'AMAP. Un crédit noté par un
 * membre du bureau qui est aussi dans l'équipe du producteur y parait donc, même reçu à la boutique :
 * la ligne de cagnotte ne garde pas d'où vient le chèque, seulement qui l'a noté.
 */
class PaymentHistoryLib {

	/** Les sortes de lignes, que `PaymentHistoryUi` nomme. */
	public const WALLET = 'wallet';
	public const WALLET_UNPAID = 'wallet-unpaid';
	public const SALE = 'sale';
	public const SALE_PAID = 'sale-paid';
	public const INVOICE = 'invoice';
	public const INVOICE_PAID = 'invoice-paid';
	public const SCHEDULED = 'scheduled';
	public const SCHEDULED_PAID = 'scheduled-paid';

	/** Autant de lignes que la cagnotte en lit (`payment\WalletLib::getByCustomer()`). */
	private const LINES = 20;

	/**
	 * La fiche que l'historique décrit, bornée comme celle que « Créditer » vise
	 * (`WalletLib::getForCredit()`) : celle d'un adhérent qui a une souscription hors brouillon d'un
	 * contrat du rattachement, et au bureau une souscription réglée par la cagnotte. Vide pour toute
	 * autre fiche, celle d'un adhérent d'un autre producteur de la même AMAP comprise. La fiche porte
	 * ces souscriptions (`cSubscription`).
	 */
	public static function getCustomer(Producer $eProducer, ?int $customer, bool $forCollective): \selling\Customer {

		$eProducer->expects(['id']);

		if($customer === NULL) {
			return new \selling\Customer();
		}

		$cSubscription = Subscription::model()
			->select([
				'id', 'paymentMode', 'invoicing',
				'contract' => ['name', 'paymentMode', 'invoicing']
			])
			->whereContract('IN', new ContractModel()->select('id')->whereProducer($eProducer)->getSql())
			->whereCustomerProducer($customer)
			->whereStatus('!=', Subscription::DRAFT)
			->getCollection(NULL, NULL, 'id');

		if($forCollective) {
			$cSubscription = $cSubscription->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET);
		}

		if($cSubscription->empty()) {
			return new \selling\Customer();
		}

		// La fiche chez le producteur, lue sous l'AMAP ouverte une fois établi qu'une souscription du rattachement la porte
		$eCustomer = \selling\Customer::model()
			->select(['id', 'structure', 'name', 'walletLastCredit', 'walletLastDebit'])
			->whereId($customer)
			->get();

		$eCustomer['cSubscription'] = $cSubscription;

		return $eCustomer;

	}

	/**
	 * Ce que le panneau montre, lu pour la fiche que `getCustomer()` a rendue. Le rattachement porte ses
	 * cagnottes (`WalletLib::fillByProducer()`).
	 *
	 * - `ask`, ce qui est à demander, et `balance`, le solde de la cagnotte, `NULL` sans cagnotte du
	 *   rattachement : les chiffres de sa ligne du tableau (`SubscriptionPaymentLib::getCustomersByProducer()`),
	 *   pour que le panneau dise les mêmes ;
	 * - `upcoming`, le reste à venir par souscription (`SubscriptionPaymentLib::getUpcomingByCustomer()`),
	 *   de la cagnotte seule au bureau ;
	 * - `lines`, les vingt lignes les plus récentes, la plus récente en tête, chacune avec sa sorte
	 *   (`kind`), sa date (`date`, jour ou jour et heure) et son montant signé (`amount`), son solde
	 *   après elle (`balance`, sur une ligne de la cagnotte seulement), qui l'a notée (`eElementAuthor`, une
	 *   personne, le producteur au bureau, ou vide), les contrats qu'elle touche (`contracts`) et sa
	 *   pièce : `eWallet`, `eSale`, `eInvoice`, `ePayment` ou `eSubscriptionPayment` ;
	 * - `withBalance` et `withAuthor`, vrais quand une de ces lignes a un solde ou un auteur : sans
	 *   quoi la colonne n'a rien à dire.
	 *
	 * La cagnotte ne se lit que quand l'adhérent en a une sur le rattachement (`cCustomerWallet`) : un
	 * producteur qui ne règle aucun contrat par la cagnotte ne montre pas celle de sa boutique.
	 *
	 * @return array{ask: float, balance: ?float, upcoming: array, lines: array, withBalance: bool, withAuthor: bool}
	 */
	public static function getByCustomer(Producer $eProducer, \selling\Customer $eCustomer, bool $forCollective): array {

		$eProducer->expects(['id', 'amap', 'producer', 'cCustomerWallet']);
		$eCustomer->expects(['id', 'cSubscription']);

		// Les chiffres sont ceux de la ligne de l'onglet, que `getCustomersByProducer()` choisit par ses
		// règles, quand le panneau s'ouvre sur toute fiche du rattachement (`getCustomer()`) : sans ligne,
		// rien n'est à demander.
		$cCustomerRow = SubscriptionPaymentLib::getCustomersByProducer($eProducer, $forCollective);
		$eCustomerRow = $cCustomerRow->offsetExists($eCustomer['id']) ? $cCustomerRow[$eCustomer['id']] : new \selling\Customer();

		$upcoming = SubscriptionPaymentLib::getUpcomingByCustomer($eProducer, $eCustomer);

		if($forCollective) {
			$upcoming = array_filter($upcoming, fn(array $entry) => $entry['eSubscription']['dueMode'] === 'wallet');
		}

		// Les livraisons des souscriptions de l'adhérent, que le producteur lit seul : ses distributions, ses
		// factures, et les débits de facture de sa cagnotte.
		$cItem = $forCollective ? new \Collection() : SaleLib::getOwedBySubscriptions($eCustomer['cSubscription']);

		$lines = self::getWalletLines($eProducer, $eCustomer, $forCollective, $cItem);

		if($forCollective === FALSE) {
			$lines = array_merge(
				$lines,
				self::getPayerLines($eProducer, $eCustomer, $cItem),
				self::getWalletUnpaidLines($eProducer, $eCustomer),
				self::getScheduledLines($eProducer, $eCustomer, $eCustomerRow)
			);
		}

		// Un tri stable : deux lignes de la cagnotte notées dans la même seconde gardent l'ordre de leurs
		// identifiants (`payment\WalletLib::getByCustomer()`), qui est celui de leur écriture.
		usort($lines, fn(array $line1, array $line2) => $line2['at'] <=> $line1['at']);

		$lines = array_slice($lines, 0, self::LINES);

		return [
			'ask' => $eCustomerRow->empty() ? 0.0 : $eCustomerRow['ask'],
			'balance' => $eCustomerRow->empty() ? NULL : $eCustomerRow['balance'],
			'upcoming' => array_values($upcoming),
			'lines' => $lines,
			'withBalance' => array_any($lines, fn(array $line) => $line['balance'] !== NULL),
			'withAuthor' => array_any($lines, fn(array $line) => $line['eElementAuthor']->notEmpty())
		];

	}

	/**
	 * Les lignes de la cagnotte. Un débit de vente n'y reste que s'il règle une distribution du
	 * rattachement, un débit de facture que si la facture porte une de ses livraisons, et un solde
	 * initial nul, qui n'a rien réglé, n'y est pas.
	 *
	 * Au bureau, les crédits ne restent que notés par un membre de l'AMAP, et les débits de vente
	 * seuls avec eux : il ne lit ni les débits notés à la main ni les factures du producteur. Une ligne
	 * notée par l'équipe du producteur y prend le nom du producteur, et aucune ligne n'y porte son solde.
	 */
	private static function getWalletLines(Producer $eProducer, \selling\Customer $eCustomer, bool $forCollective, \Collection $cItem): array {

		if($eProducer['cCustomerWallet']->offsetExists($eCustomer['id']) === FALSE) {
			return [];
		}

		// Les lignes de la cagnotte, leurs règlements et leurs ventes, chez le producteur, lus sous l'AMAP ouverte
		$cWallet = \payment\WalletLib::getByCustomer($eCustomer);

		$sales = [];

		foreach($cWallet as $eWallet) {
			if($eWallet['source'] === \payment\Wallet::OUT_SALE) {
				$sales[] = $eWallet['sale']['id'];
			}
		}

		$contractsBySale = SaleLib::getContractNamesBySales($eProducer, $sales);
		$invoices = self::getInvoiceIds($cItem);
		$cUserMember = $forCollective ? \structure\MemberLib::getUsersByStructure($eProducer['amap']) : new \Collection();

		$lines = [];

		foreach($cWallet as $eWallet) {

			$isMember = $cUserMember->contains(fn(\user\User $eUser) => $eUser->is($eWallet['createdBy']));

			$kept = match($eWallet['source']) {
				\payment\Wallet::OUT_SALE => array_key_exists($eWallet['sale']['id'], $contractsBySale),
				\payment\Wallet::OUT_INVOICE => in_array($eWallet['invoice']['id'], $invoices, TRUE),
				\payment\Wallet::INITIAL => ($eWallet['amount'] !== 0.0 and ($forCollective === FALSE or $isMember)),
				\payment\Wallet::IN_PAYMENT, \payment\Wallet::IN_GIFT_VOUCHER, \payment\Wallet::IN_MANUAL, \payment\Wallet::IN_OVERPAID => ($forCollective === FALSE or $isMember),
				\payment\Wallet::OUT_MANUAL, \payment\Wallet::OUT_PAYMENT, \payment\Wallet::OUT_OVERPAID => ($forCollective === FALSE)
			};

			if($kept === FALSE) {
				continue;
			}

			if($forCollective and $isMember === FALSE and $eWallet['createdBy']->notEmpty()) {
				$eElementAuthor = $eProducer['producer'];
			} else {
				$eElementAuthor = $eWallet['createdBy'];
			}

			$lines[] = [
				'kind' => self::WALLET,
				'at' => $eWallet['createdAt'],
				// Un débit de distribution que personne n'a noté ne dit que son jour, comme une vente. Écrit par
				// la tâche qui livre les ventes (`SaleLib::deliverDue()`, toutes les heures), son heure est celle
				// d'un passage. Écrit par le règlement des ventes dues qui suit une recharge en ligne, son heure
				// est celle du paiement de l'adhérent, et elle se perd : le jour reste juste. Le tri lit `at`.
				'date' => ($eWallet['source'] === \payment\Wallet::OUT_SALE and $eWallet['createdBy']->empty()) ? substr($eWallet['createdAt'], 0, 10) : $eWallet['createdAt'],
				'amount' => $eWallet['amount'],
				// Au bureau, le solde de chaque ligne ferait lire par différence les lignes qu'il ne voit pas.
				'balance' => $forCollective ? NULL : $eWallet['balance'],
				'eElementAuthor' => $eElementAuthor,
				'contracts' => ($eWallet['source'] === \payment\Wallet::OUT_SALE) ? $contractsBySale[$eWallet['sale']['id']] : [],
				// Ce que le producteur écrit sur la ligne (banque, numéro de chèque) ne regarde que lui.
				'withDescription' => ($forCollective === FALSE),
				'eWallet' => $eWallet
			];

		}

		return $lines;

	}

	/**
	 * Les factures émises qui portent une de ces livraisons.
	 *
	 * @return int[]
	 */
	private static function getInvoiceIds(\Collection $cItem): array {

		$invoices = [];

		foreach($cItem as $eItem) {
			if($eItem['ePayer'] instanceof \selling\Invoice and $eItem['ePayer']->notEmpty()) {
				$invoices[] = $eItem['ePayer']['id'];
			}
		}

		return array_values(array_unique($invoices));

	}

	/**
	 * Les distributions livrées à régler à la distribution et les factures émises, chacune pour la part
	 * de ces livraisons des souscriptions de l'adhérent sur ce rattachement
	 * (`SaleLib::getOwedBySubscriptions()`), puis les règlements reçus sur elles. Une livraison sur
	 * facture qu'aucune facture émise ne porte n'a encore rien demandé : elle est à venir.
	 *
	 * Une pièce vaut le début de son jour, un règlement la fin du sien : il n'a qu'une date, et suit la
	 * pièce qu'il règle le même jour.
	 */
	private static function getPayerLines(Producer $eProducer, \selling\Customer $eCustomer, \Collection $cItem): array {

		$payers = [];

		foreach($cItem as $eItem) {

			$eElementPayer = $eItem['ePayer'];

			if($eElementPayer->empty()) {
				continue;
			}

			$key = $eElementPayer::class.'-'.$eElementPayer['id'];

			$payers[$key] ??= [
				'eElementPayer' => $eElementPayer,
				'date' => ($eElementPayer instanceof \selling\Sale) ? $eItem['deliveredAt'] : $eElementPayer['date'],
				'amount' => 0.0,
				'contracts' => [],
				'paid' => 0.0,
				'paidAmap' => 0.0
			];

			// À l'échelle des lignes, comme `SubscriptionPaymentLib::getOwedByItems()` : arrondie ligne à ligne,
			// la part de l'AMAP s'écarterait d'un centime du total de la pièce et se dirait à tort une part.
			$payers[$key]['amount'] = SubscriptionLib::getAmountSum($payers[$key]['amount'], $eItem['netPriceIncludingVat']);
			$payers[$key]['contracts'][] = $eCustomer['cSubscription'][$eItem['subscription']['id']]['contract']['name'];

		}

		$cSale = new \Collection();
		$cInvoice = new \Collection();
		$lines = [];

		foreach($payers as $key => ['eElementPayer' => $eElementPayer, 'date' => $date, 'amount' => $amount, 'contracts' => $contracts]) {

			$contracts = array_values(array_unique($contracts));
			$payers[$key]['contracts'] = $contracts;

			$isSale = ($eElementPayer instanceof \selling\Sale);

			// Une pièce peut porter d'autres lignes que celles de l'AMAP, une ligne que le producteur ajoute à
			// la vente de la distribution (`selling/item:doCreateCollection`) : la ligne de l'historique en
			// compte la part de l'AMAP, et nomme le total de la pièce. Le total est celui que la pièce demande
			// (`\payment\PaymentTransactionLib::getOwedByElement()`), qu'une vente porte dès qu'elle a un article,
			// et elle en a au moins un, la livraison qui l'a fait entrer ici.
			$total = $isSale ? $eElementPayer['priceIncludingVat'] : $eElementPayer['netPriceIncludingVat'];
			$payers[$key]['total'] = ($total !== 0.0 and round($total - $amount, 2) !== 0.0) ? $total : NULL;

			if($isSale) {
				$cSale[$eElementPayer['id']] = $eElementPayer;
			} else {
				$cInvoice[$eElementPayer['id']] = $eElementPayer;
			}

			$lines[] = [
				'kind' => $isSale ? self::SALE : self::INVOICE,
				'at' => $date.' 00:00:00',
				'date' => $date,
				'amount' => -round($amount, 2),
				'total' => $payers[$key]['total'],
				'balance' => NULL,
				'eElementAuthor' => new \user\User(),
				'contracts' => $contracts,
				$isSale ? 'eSale' : 'eInvoice' => $eElementPayer
			];

		}

		foreach(SaleLib::getPaymentsByPayers($eProducer['producer'], $cSale, $cInvoice) as $ePayment) {

			// Le règlement d'une facture d'une seule vente porte aussi la vente : la facture l'emporte.
			$isSale = ($ePayment['invoice']->empty() or $cInvoice->offsetExists($ePayment['invoice']['id']) === FALSE);
			$eElementPayer = $isSale ? $cSale[$ePayment['sale']['id']] : $cInvoice[$ePayment['invoice']['id']];
			$key = $eElementPayer::class.'-'.$eElementPayer['id'];

			// Le règlement d'une pièce qui porte d'autres lignes revient à l'AMAP au prorata de sa part,
			// comme ce qui reste dû d'une pièce réglée en partie (`SubscriptionPaymentLib::getOwedByItems()`).
			// Le prorata s'arrondit sur le cumul des règlements, dans leur ordre, et chacun prend la différence :
			// arrondis un à un, cinq règlements d'une pièce soldée rendraient un centime de plus que sa part.
			if($payers[$key]['total'] === NULL) {
				$amount = $ePayment['amountIncludingVat'];
			} else {
				$payers[$key]['paid'] = round($payers[$key]['paid'] + $ePayment['amountIncludingVat'], 2);
				$paidAmap = round($payers[$key]['paid'] * $payers[$key]['amount'] / $payers[$key]['total'], 2);
				$amount = round($paidAmap - $payers[$key]['paidAmap'], 2);
				$payers[$key]['paidAmap'] = $paidAmap;
			}

			$lines[] = [
				'kind' => $isSale ? self::SALE_PAID : self::INVOICE_PAID,
				'at' => $ePayment['paidAt'].' 23:59:59',
				'date' => $ePayment['paidAt'],
				'amount' => $amount,
				'total' => ($payers[$key]['total'] === NULL) ? NULL : $ePayment['amountIncludingVat'],
				'balance' => NULL,
				'eElementAuthor' => new \user\User(),
				'contracts' => $payers[$key]['contracts'],
				'ePayment' => $ePayment,
				$isSale ? 'eSale' : 'eInvoice' => $eElementPayer
			];

		}

		return $lines;

	}

	/**
	 * Les distributions livrées que la cagnotte n'a pas encore pu régler (`SaleLib::getWalletUnpaidByCustomer()`),
	 * celles du rattachement : elles ne sont pas encore une ligne de la cagnotte, et n'ont donc pas de solde.
	 * Une vente de l'échéancier seul n'y est pas : elle attend une échéance, pas la cagnotte libre, que
	 * cet historique raconte.
	 */
	private static function getWalletUnpaidLines(Producer $eProducer, \selling\Customer $eCustomer): array {

		if($eProducer['cCustomerWallet']->offsetExists($eCustomer['id']) === FALSE) {
			return [];
		}

		$cSale = SaleLib::getWalletUnpaidByCustomer($eCustomer);
		$contractsBySale = SaleLib::getContractNamesBySales($eProducer, $cSale->getIds());

		$lines = [];

		foreach($cSale as $eSale) {

			if(
				array_key_exists($eSale['id'], $contractsBySale) === FALSE or
				$eSale['walletPart'] === 0.0
			) {
				continue;
			}

			$lines[] = [
				'kind' => self::WALLET_UNPAID,
				'at' => $eSale['deliveredAt'].' 00:00:00',
				'date' => $eSale['deliveredAt'],
				'amount' => -$eSale['priceIncludingVat'],
				'balance' => NULL,
				'eElementAuthor' => new \user\User(),
				'contracts' => $contractsBySale[$eSale['id']],
				'eSale' => $eSale
			];

		}

		return $lines;

	}

	/**
	 * Sous l'échéancier, les échéances arrivées, réglées ou non, puis celles que le producteur a
	 * notées réglées, avec qui les a notées. Les échéances arrivées et non réglées sont celles de la ligne
	 * du tableau (`cSubscriptionPaymentDue`) ; une échéance réglée d'avance n'a encore rien demandé, seul
	 * son règlement parait.
	 */
	private static function getScheduledLines(Producer $eProducer, \selling\Customer $eCustomer, \selling\Customer $eCustomerRow): array {

		$today = \Clock::date();
		$lines = [];

		$cSubscriptionPaymentDue = $eCustomerRow->empty() ? new \Collection() : $eCustomerRow['cSubscriptionPaymentDue'];
		$cSubscriptionPaymentPaid = SubscriptionPaymentLib::getPaidByCustomer($eProducer, $eCustomer);

		foreach([$cSubscriptionPaymentDue, $cSubscriptionPaymentPaid->find(fn(SubscriptionPayment $e) => $e['dueAt'] <= $today)] as $cSubscriptionPayment) {

			foreach($cSubscriptionPayment as $eSubscriptionPayment) {

				$lines[] = [
					'kind' => self::SCHEDULED,
					'at' => $eSubscriptionPayment['dueAt'].' 00:00:00',
					'date' => $eSubscriptionPayment['dueAt'],
					'amount' => -$eSubscriptionPayment['amount'],
					'balance' => NULL,
					'eElementAuthor' => new \user\User(),
					'contracts' => [$eSubscriptionPayment['subscription']['contract']['name']],
					'eSubscriptionPayment' => $eSubscriptionPayment
				];

			}

		}

		foreach($cSubscriptionPaymentPaid as $eSubscriptionPayment) {

			$lines[] = [
				'kind' => self::SCHEDULED_PAID,
				'at' => $eSubscriptionPayment['paidAt'],
				'date' => $eSubscriptionPayment['paidAt'],
				'amount' => $eSubscriptionPayment['amount'],
				'balance' => NULL,
				'eElementAuthor' => $eSubscriptionPayment['paidBy'],
				'contracts' => [$eSubscriptionPayment['subscription']['contract']['name']],
				'eSubscriptionPayment' => $eSubscriptionPayment
			];

		}

		return $lines;

	}

}
?>
