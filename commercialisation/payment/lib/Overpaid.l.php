<?php
namespace payment;

/**
 * Ce que la structure fait de ce qu'une vente ordinaire ou une facture a reçu au-delà du dû (`overpaidAllocation`) :
 * un pourboire gardé, un versement dans la cagnotte du client, une somme à rendre, ou l'écart de règlement automatique.
 * Le choix couvre le montant en trop du moment où il est fait (`overpaidAllocationAmount`) ; un trop-perçu plus grand
 * loge le reste en écart automatique.
 *
 * Le choix se fige dès qu'un règlement payé de la pièce est en comptabilité ou au cahier de caisse
 * (`isFrozen()`) : l'écriture passée reste ce qu'elle était, une correction se fait par une écriture nouvelle. Les
 * gestes de la structure qui le déferaient sont refusés ; un webhook, qui ne peut pas l'être, laisse le choix en
 * place et la fiche le dit défait (`isUndone()`).
 */
class OverpaidLib {

	/**
	 * La comptabilité a écrit le trop-perçu : la pièce elle-même est importée (engagement, ou vente importée en
	 * entier), ou un règlement payé a sa pièce comptable ou sa ligne au cahier de caisse. Lu en base et non sur la
	 * pièce : une ligne de vente qu'on modifie ne porte pas les règlements de sa vente.
	 *
	 * La réponse se garde sur l'élément, que la fiche interroge plusieurs fois (`acceptOverpaid()`, `isFrozen()`) ;
	 * une écriture relit la pièce sous verrou (`lock()`), qui rend un élément neuf et pose la question à nouveau.
	 */
	public static function hasPaymentAccounted(\selling\Sale|\selling\Invoice $e): bool {

		if($e->offsetExists('overpaidAccounted') === FALSE) {

			$e['overpaidAccounted'] = (
				$e->model()
					->whereId($e)
					->where('m1.accountingHash IS NOT NULL')
					->exists() or
				Payment::model()
					->whereSale($e, if: $e instanceof \selling\Sale)
					->whereInvoice($e, if: $e instanceof \selling\Invoice)
					->whereStatus(Payment::PAID)
					->where('(m1.accountingHash IS NOT NULL OR m1.cash IS NOT NULL)')
					->exists()
			);

		}

		return $e['overpaidAccounted'];

	}

	/**
	 * Ce que la fiche montre du trop-perçu : le bouton qui ouvre le choix, le choix fait avec son pourboire réparti
	 * entre les taux, et s'il est figé ou défait.
	 */
	public static function fill(\selling\Sale|\selling\Invoice $e): void {

		$e['overpaidAccept'] = ($e->canWrite() and $e->acceptOverpaid());
		$e['overpaidFrozen'] = self::isFrozen($e);
		$e['overpaidUndone'] = self::isUndone($e);
		$e['overpaidAccrual'] = ($e['overpaidUndone'] and self::isAccrual($e));
		$e['overpaidRefunded'] = self::getRefundedFromAllocation($e);
		$e['overpaidTipByVat'] = ($e['overpaidAllocation'] === \selling\Sale::TIP) ?
			self::getTipByVat($e, (float)$e['overpaidAllocationAmount']) :
			[];

	}

	/**
	 * Le remboursement qui défait un choix figé s'écrit à l'engagement sur le compte du client, ailleurs au prorata
	 * des ventes : la fiche dit l'écriture de l'exercice où il entre, celui du jour.
	 */
	private static function isAccrual(\selling\Sale|\selling\Invoice $e): bool {

		if(
			\structure\Structure::isConnected($e['structure']) === FALSE or
			\structure\Structure::getConnected()->hasAccounting() === FALSE
		) {
			return FALSE;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(\Clock::date(), new \Collection());

		return (
			$eFinancialYear->notEmpty() and
			$eFinancialYear->isAccounting() and
			$eFinancialYear->isAccrualEnabled()
		);

	}

	public static function isFrozen(\selling\Sale|\selling\Invoice $e): bool {

		$e->expects(['overpaidAllocation']);

		if($e['overpaidAllocation'] === NULL) {
			return FALSE;
		}

		return self::hasPaymentAccounted($e);

	}

	/**
	 * Ce que les règlements négatifs ont rendu au client d'une somme choisie « à rendre », borné au montant choisi.
	 * Ces règlements soldent la dette envers le client (419), ils ne retirent rien à la vente.
	 */
	public static function getRefunded(\selling\Sale|\selling\Invoice $e, ?\Collection $cPayment = NULL): float {

		$e->expects(['overpaidAllocation']);

		return ($e['overpaidAllocation'] === \selling\Sale::REFUND) ? self::getRefundedFromAllocation($e, $cPayment) : 0.0;

	}

	/**
	 * Ce qu'il reste à rendre au client d'une somme choisie « à rendre », 0 sur tout autre choix : le rapprochement d'un
	 * virement sortant crée le règlement négatif qui la rend, jamais au-delà, ce qu'il rendrait de plus revenant sur la
	 * vente elle-même (`getRefundedByPayment()`).
	 */
	public static function getRefundLeft(\selling\Sale|\selling\Invoice $e, ?\Collection $cPayment = NULL): float {

		$e->expects(['overpaidAllocation', 'overpaidAllocationAmount']);

		if($e['overpaidAllocation'] !== \selling\Sale::REFUND) {
			return 0.0;
		}

		return max(round((float)$e['overpaidAllocationAmount'] - self::getRefunded($e, $cPayment), 2), 0.0);

	}

	/**
	 * Ce que les règlements négatifs ont rendu de la somme choisie, borné au montant choisi : un pourboire, une somme
	 * versée en cagnotte ou « à rendre ». Ils ne retirent rien à la vente, et la comptabilité les écrit sur ce que le
	 * choix a crédité (le pourboire et sa TVA, le compte de la cagnotte, le 419).
	 */
	public static function getRefundedFromAllocation(\selling\Sale|\selling\Invoice $e, ?\Collection $cPayment = NULL): float {
		return round(array_sum(self::getRefundedByPayment($e, $cPayment)), 2);
	}

	/**
	 * La part du montant choisi que prend chaque règlement payé, dans l'ordre des règlements : celui qui porte le cumul
	 * au-delà du dû prend ce qui dépasse, jusqu'au montant choisi, le suivant ce qui en reste. Un règlement venu une fois
	 * le choix épuisé n'en prend rien, et son trop-perçu reste un écart. La même règle qu'à l'engagement
	 * (`preaccounting\FecLib::mergeAccrualOverpaidLines()`), pour que la banque et le cahier, qui écrivent un
	 * règlement à la fois, ne répartissent pas de nouveau le choix sur le trop-perçu du moment.
	 *
	 * @return array<int, float> la part par identifiant de règlement, pour les seuls règlements qui en ont une
	 */
	public static function getAllocatedByPayment(\selling\Sale|\selling\Invoice $e, \Collection $cPayment): array {

		$e->expects(['overpaidAllocation', 'overpaidAllocationAmount']);

		if(in_array($e['overpaidAllocation'], [\selling\Sale::TIP, \selling\Sale::REFUND, \selling\Sale::WALLET], TRUE) === FALSE) {
			return [];
		}

		if($e instanceof \selling\Sale) {
			$e->expects(['priceIncludingVat']);
			$due = round((float)$e['priceIncludingVat'], 2);
		} else {
			$e->expects(['netPriceIncludingVat']);
			$due = round((float)$e['netPriceIncludingVat'], 2);
		}

		$remaining = round((float)$e['overpaidAllocationAmount'], 2);
		$paid = 0.0;
		$allocated = [];

		foreach((clone $cPayment)->sort('id') as $ePayment) {

			if($ePayment['status'] !== Payment::PAID) {
				continue;
			}

			$before = $paid;
			$paid = round($paid + $ePayment['amountIncludingVat'], 2);

			$share = min(max(round($paid - max($before, $due), 2), 0.0), $remaining);

			if($share > 0.0) {
				$allocated[$ePayment['id']] = $share;
				$remaining = round($remaining - $share, 2);
			}

		}

		return $allocated;

	}

	/**
	 * La part de chaque règlement négatif payé qui rend la somme choisie, dans l'ordre des règlements : le premier
	 * prend jusqu'au montant choisi, le suivant ce qui en reste. Ce qu'un remboursement rend au-delà revient sur la
	 * vente elle-même.
	 *
	 * @return array<int, float> la part par identifiant de règlement, pour les seuls règlements qui en ont une
	 */
	public static function getRefundedByPayment(\selling\Sale|\selling\Invoice $e, ?\Collection $cPayment = NULL): array {

		$e->expects(['overpaidAllocation', 'overpaidAllocationAmount']);

		if(in_array($e['overpaidAllocation'], [\selling\Sale::TIP, \selling\Sale::REFUND, \selling\Sale::WALLET], TRUE) === FALSE) {
			return [];
		}

		$cPayment ??= $e['cPayment'];

		$remaining = round((float)$e['overpaidAllocationAmount'], 2);
		$refunded = [];

		// L'ordre des règlements décide lequel rend la somme choisie : il se fixe ici, quel que soit celui de l'appelant
		foreach((clone $cPayment)->sort('id') as $ePayment) {

			if(
				$remaining <= 0.0 or
				$ePayment['status'] !== Payment::PAID or
				$ePayment['amountIncludingVat'] >= 0.0
			) {
				continue;
			}

			$share = round(min(-$ePayment['amountIncludingVat'], $remaining), 2);

			$refunded[$ePayment['id']] = $share;
			$remaining = round($remaining - $share, 2);

		}

		return $refunded;

	}

	/**
	 * Le choix ne couvre plus ce qu'il couvrait : le trop-perçu du moment, avec ce qu'un choix « à rendre » a déjà
	 * rendu, est passé sous le montant choisi. Le seul prédicat du choix défait, que lisent `reset()` et la fiche.
	 */
	public static function isUndone(\selling\Sale|\selling\Invoice $e): bool {

		$e->expects(['overpaidAllocation', 'overpaidAllocationAmount', 'cPayment']);

		if(
			$e['overpaidAllocation'] === NULL or
			$e['overpaidAllocation'] === \selling\Sale::GAP
		) {
			return FALSE;
		}

		$covered = round(($e->getOverpaid() ?? 0.0) + self::getRefunded($e), 2);

		return ($covered < round((float)$e['overpaidAllocationAmount'], 2));

	}

	/**
	 * Les règlements que la pièce aurait après un remplacement gardent-ils le choix figé : le trop-perçu qu'ils
	 * laisseraient, avec ce qu'ils rendent d'une somme « à rendre », couvre encore le montant choisi. Lu sous le
	 * verrou de la pièce, dans la transaction du remplacement.
	 */
	public static function acceptPayments(\selling\Sale|\selling\Invoice $e, \Collection $cPaymentKept, \Collection $cPaymentPosted): bool {

		$eElementLocked = self::lock($e);

		if(self::isFrozen($eElementLocked) === FALSE) {
			return TRUE;
		}

		$cPaymentProjected = new \Collection()
			->mergeCollection($cPaymentKept)
			->mergeCollection($cPaymentPosted);

		$paid = 0.0;

		foreach($cPaymentProjected as $ePayment) {
			if($ePayment['status'] === Payment::PAID) {
				$paid += $ePayment['amountIncludingVat'];
			}
		}

		$due = ($eElementLocked instanceof \selling\Sale) ? $eElementLocked['priceIncludingVat'] : $eElementLocked['netPriceIncludingVat'];

		$covered = max(round($paid - $due, 2), 0.0) + self::getRefunded($eElementLocked, $cPaymentProjected);

		return (round($covered, 2) >= round((float)$eElementLocked['overpaidAllocationAmount'], 2));

	}

	/**
	 * Le compte où l'écart automatique écrirait `$overpaid` aujourd'hui, celui que l'import choisit
	 * (`\account\AccountLib::getGapAccountNumber()`, au crédit pour un trop-perçu). Ne se lit qu'avec la comptabilité
	 * (`acceptGap()`).
	 */
	public static function getGapAccountNumber(float $overpaid): string {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(\Clock::date(), new \Collection());

		return \account\AccountLib::getGapAccountNumber($overpaid, \journal\Operation::CREDIT, $eFinancialYear);

	}

	/** L'écart automatique ne se propose qu'à une structure qui tient sa comptabilité dans Ouvretaferme (`Structure::hasAccounting()`). */
	public static function acceptGap(\selling\Sale|\selling\Invoice $e): bool {

		$e->expects(['structure']);

		return $e['structure']->hasAccounting();

	}

	/**
	 * Le pourboire réparti entre les taux de la pièce au prorata de leurs montants hors taxes : le hors taxes `h`
	 * du pourboire vérifie somme(part HT du taux × h × (1 + taux)) = pourboire. Le dernier taux prend le reste, au
	 * centime. Aucun texte ne fixe cette répartition (avis de droit du 11/12/2026) ; c'est celle qui ventile déjà
	 * un règlement entre les taux, et l'écran la montre. Sans TVA, tout le pourboire est hors taxes.
	 *
	 * @return array<string, array{vatRate: float, amountIncludingVat: float, amountExcludingVat: float, vat: float}>
	 */
	public static function getTipByVat(\selling\Sale|\selling\Invoice $e, float $amount): array {

		$e->expects(['hasVat', 'taxes', 'vatByRate']);

		$amount = round($amount, 2);

		$excludingByRate = [];

		if($e['hasVat']) {

			foreach($e['vatByRate'] ?? [] as ['vatRate' => $vatRate, 'amount' => $rateAmount, 'vat' => $vat]) {

				$excludingVat = match($e['taxes']) {
					$e::EXCLUDING => $rateAmount,
					$e::INCLUDING => $rateAmount - $vat,
				};

				if(round($excludingVat, 2) !== 0.0) {
					$excludingByRate[(string)(float)$vatRate] = $excludingVat;
				}

			}

		}

		$total = array_sum($excludingByRate);

		if($excludingByRate === [] or round($total, 2) === 0.0) {
			return [
				'0' => ['vatRate' => 0.0, 'amountIncludingVat' => $amount, 'amountExcludingVat' => $amount, 'vat' => 0.0]
			];
		}

		ksort($excludingByRate);

		$excludingTip = $amount / array_sum(array_map(fn($rate, $excludingVat) => $excludingVat / $total * (1 + (float)$rate / 100), array_keys($excludingByRate), $excludingByRate));

		$tip = [];
		$calculated = 0.0;
		$rateLast = array_key_last($excludingByRate);

		foreach($excludingByRate as $rate => $excludingVat) {

			if($rate === $rateLast) {
				$includingVat = round($amount - $calculated, 2);
				$excluding = round($includingVat / (1 + (float)$rate / 100), 2);
			} else {
				$excluding = round($excludingTip * $excludingVat / $total, 2);
				$includingVat = round($excluding * (1 + (float)$rate / 100), 2);
				$calculated += $includingVat;
			}

			$tip[(string)$rate] = [
				'vatRate' => (float)$rate,
				'amountIncludingVat' => $includingVat,
				'amountExcludingVat' => $excluding,
				'vat' => round($includingVat - $excluding, 2),
			];

		}

		return $tip;

	}

	/**
	 * Le choix de la structure, sous le verrou de la pièce relue : un second envoi du même choix n'écrit rien, et
	 * un choix qui change reprend d'abord la cagnotte versée par le précédent. Le montant couvert est le trop-perçu
	 * du moment, jamais une valeur postée.
	 */
	public static function update(\selling\Sale|\selling\Invoice $e, string $allocation): void {

		$e->model()->beginTransaction();

			$eElementLocked = self::lock($e);

			if($eElementLocked->acceptOverpaid() === FALSE) {
				$e->model()->commit();
				$e::fail('overpaidAllocation.locked');
				return;
			}

			if($eElementLocked['overpaidAllocation'] === $allocation) {
				$e->model()->commit();
				return;
			}

			$amount = $eElementLocked->getOverpaid();

			// L'écart automatique s'écrit en comptabilité : sans elle dans Ouvretaferme, il ne s'écrirait nulle part
			if(
				$allocation === \selling\Sale::GAP and
				self::acceptGap($eElementLocked) === FALSE
			) {
				$e->model()->commit();
				$e::fail('overpaidAllocation.accounting');
				return;
			}

			if(
				$allocation === \selling\Sale::WALLET and
				($eElementLocked['customer']->empty() or WalletLib::isEnabledForUpdate($eElementLocked['customer']) === FALSE)
			) {
				$e->model()->commit();
				$e::fail('overpaidAllocation.wallet');
				return;
			}

			if($eElementLocked['overpaidAllocation'] === \selling\Sale::WALLET) {
				self::takeBackWallet($eElementLocked);
			}

			if($allocation === \selling\Sale::WALLET) {

				WalletLib::create(new Wallet([
					'source' => Wallet::IN_OVERPAID,
					'customer' => $eElementLocked['customer'],
					'structure' => $eElementLocked['structure'],
					'sale' => ($eElementLocked instanceof \selling\Sale) ? $eElementLocked : new \selling\Sale(),
					'invoice' => ($eElementLocked instanceof \selling\Invoice) ? $eElementLocked : new \selling\Invoice(),
					'amount' => $amount,
				]));

			}

			self::write($eElementLocked, $allocation, $amount);

		$e->model()->commit();

		$e['overpaidAllocation'] = $allocation;
		$e['overpaidAllocationAmount'] = $amount;

	}

	/**
	 * Le choix que les règlements ont défait (`isUndone()`), relu sous le verrou de la pièce. Avant la
	 * comptabilité, il s'efface et la cagnotte versée est reprise, même sous zéro. Figé, il reste avec ses
	 * écritures : seul un appelant qui ne peut pas refuser arrive là (webhook, cahier, TPE), et la fiche dit le
	 * choix défait. Une cagnotte figée rend tout de suite ce que les remboursements débitent de son compte
	 * (`synchronizeWalletRefunded()`).
	 */
	public static function reset(\selling\Sale|\selling\Invoice $e): void {

		$e->model()->beginTransaction();

			$eElementLocked = self::lock($e);

			// Un webhook rembourse sans pouvoir être refusé : la cagnotte rend ce que la comptabilité, figée, débite sur
			// son compte (`getRefundedFromAllocation()`), même sous zéro, et le choix reste
			if(
				$eElementLocked['overpaidAllocation'] === \selling\Sale::WALLET and
				self::isFrozen($eElementLocked)
			) {
				self::synchronizeWalletRefunded($eElementLocked);
				$e->model()->commit();
				return;
			}

			if(
				self::isUndone($eElementLocked) === FALSE or
				self::isFrozen($eElementLocked)
			) {
				$e->model()->commit();
				return;
			}

			if($eElementLocked['overpaidAllocation'] === \selling\Sale::WALLET) {
				self::takeBackWallet($eElementLocked);
			}

			self::write($eElementLocked, NULL, NULL);

		$e->model()->commit();

	}

	/**
	 * Une annulation qui défait le choix peut-elle reprendre la cagnotte versée : son solde, relu sous le verrou de
	 * la fiche du client, la couvre. Un choix figé reste à la pièce annulée, comme ses écritures, et ne refuse rien.
	 * Se lit dans la transaction de l'annulation, qui verrouille la pièce avant.
	 */
	public static function checkCancel(\selling\Sale|\selling\Invoice $e): bool {

		$eElementLocked = self::lock($e);

		if(
			$eElementLocked['overpaidAllocation'] !== \selling\Sale::WALLET or
			self::isFrozen($eElementLocked)
		) {
			return TRUE;
		}

		$eCustomer = \selling\Customer::model()
			->select('wallet')
			->whereId(self::getWalletCustomer($eElementLocked))
			->getForUpdate();

		if(round((float)$eCustomer['wallet'], 2) < self::getWalletGiven($eElementLocked)) {
			$e::fail('overpaidAllocation.cancelWallet');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Le choix qu'une annulation défait, sauf figé : la cagnotte versée se reprend, et l'annulation est refusée quand
	 * son solde ne la couvre plus (`checkCancel()`). Rend faux sans rien écrire quand elle l'est.
	 */
	public static function cancel(\selling\Sale|\selling\Invoice $e): bool {

		$e->model()->beginTransaction();

			if(self::checkCancel($e) === FALSE) {
				$e->model()->commit();
				return FALSE;
			}

			$eElementLocked = self::lock($e);

			if(
				$eElementLocked['overpaidAllocation'] === NULL or
				self::isFrozen($eElementLocked)
			) {
				$e->model()->commit();
				return TRUE;
			}

			if($eElementLocked['overpaidAllocation'] === \selling\Sale::WALLET) {
				self::takeBackWallet($eElementLocked);
			}

			self::write($eElementLocked, NULL, NULL);

		$e->model()->commit();

		return TRUE;

	}

	private static function lock(\selling\Sale|\selling\Invoice $e): \selling\Sale|\selling\Invoice {

		return $e->model()
			->select($e::getSelection())
			->whereId($e)
			->getForUpdate();

	}

	private static function write(\selling\Sale|\selling\Invoice $eElementLocked, ?string $allocation, ?float $amount): void {

		$eElementLocked['overpaidAllocation'] = $allocation;
		$eElementLocked['overpaidAllocationAmount'] = $amount;

		$properties = ['overpaidAllocation', 'overpaidAllocationAmount'];

		if($eElementLocked instanceof \selling\Sale) {
			\selling\SaleLib::update($eElementLocked, $properties);
		} else {
			\selling\InvoiceLib::update($eElementLocked, $properties);
		}

	}

	/** Le client dont la cagnotte a reçu le versement, celui de son mouvement : le client de la pièce ne change plus après lui. */
	private static function getWalletCustomer(\selling\Sale|\selling\Invoice $eElementLocked): \selling\Customer {

		$eWallet = Wallet::model()
			->select('customer')
			->whereStructure($eElementLocked['structure'])
			->whereSource(Wallet::IN_OVERPAID)
			->whereSale($eElementLocked, if: $eElementLocked instanceof \selling\Sale)
			->whereInvoice($eElementLocked, if: $eElementLocked instanceof \selling\Invoice)
			->sort(['id' => SORT_DESC])
			->get();

		return $eWallet->empty() ? $eElementLocked['customer'] : $eWallet['customer'];

	}

	/**
	 * Ce que la pièce a laissé dans la cagnotte du client, versements moins reprises, tels que la cagnotte les a
	 * écrits avec leur signe (`WalletLib::create()`).
	 */
	private static function getWalletGiven(\selling\Sale|\selling\Invoice $eElementLocked): float {

		return round((float)Wallet::model()
			->whereStructure($eElementLocked['structure'])
			->whereSource('IN', [Wallet::IN_OVERPAID, Wallet::OUT_OVERPAID])
			->whereSale($eElementLocked, if: $eElementLocked instanceof \selling\Sale)
			->whereInvoice($eElementLocked, if: $eElementLocked instanceof \selling\Invoice)
			->getValue(new \Sql('SUM(amount)', 'float')), 2);

	}

	/** La cagnotte rend ce que les remboursements de la pièce ont débité de son compte (`getRefundedFromAllocation()`). */
	private static function synchronizeWalletRefunded(\selling\Sale|\selling\Invoice $eElementLocked): void {

		$eElementLocked['cPayment'] = PaymentTransactionLib::getAll($eElementLocked);

		$delta = round(self::getWalletGiven($eElementLocked) - ((float)$eElementLocked['overpaidAllocationAmount'] - self::getRefundedFromAllocation($eElementLocked)), 2);

		if($delta !== 0.0) {
			self::writeWallet($eElementLocked, ($delta > 0.0) ? Wallet::OUT_OVERPAID : Wallet::IN_OVERPAID, abs($delta));
		}

	}

	/** Le choix s'efface : la cagnotte rend ce que la pièce y a laissé, remboursements déjà repris déduits. */
	private static function takeBackWallet(\selling\Sale|\selling\Invoice $eElementLocked): void {

		$given = self::getWalletGiven($eElementLocked);

		if($given > 0.0) {
			self::writeWallet($eElementLocked, Wallet::OUT_OVERPAID, $given);
		}

	}

	private static function writeWallet(\selling\Sale|\selling\Invoice $eElementLocked, string $source, float $amount): void {

		WalletLib::create(new Wallet([
			'source' => $source,
			'customer' => self::getWalletCustomer($eElementLocked),
			'structure' => $eElementLocked['structure'],
			'sale' => ($eElementLocked instanceof \selling\Sale) ? $eElementLocked : new \selling\Sale(),
			'invoice' => ($eElementLocked instanceof \selling\Invoice) ? $eElementLocked : new \selling\Invoice(),
			'amount' => $amount,
		]));

	}

}
?>
