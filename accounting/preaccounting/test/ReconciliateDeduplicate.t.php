<?php
namespace preaccounting;

/**
 * L'écran de rapprochement ne propose un document, comme une opération bancaire, qu'une seule fois.
 *
 * Une facture répond souvent à plusieurs mouvements bancaires, et plusieurs factures à un même
 * mouvement : les proposer toutes met devant des lignes qui s'excluent, et un « tout cocher » y
 * devient indéchiffrable. Cas remonté le 20/09/2026 sur une structure, où la même
 * facture d'achat SGT26056040005111 s'affichait sous les indices 3 et 2. Mesuré le même jour en base
 * de dev : 1 020 suggestions en attente sur une structure pour 629 mouvements et 226 documents.
 *
 * Ce qui est écarté n'est pas perdu : la suggestion suivante remonte dès que celle qui la masquait
 * est rapprochée ou ignorée, ce que le dernier cas éprouve.
 *
 * La structure de référence ne porte aucune suggestion en attente (mesuré le 01/10/2026 sur F1), ce qui
 * autorise les assertions à lire la liste entière plutôt qu'à y chercher leurs propres lignes.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateDeduplicate
 */
class ReconciliateDeduplicateTest extends \bank\BankFixtureTest {

	const AMOUNT = 317.29;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/** Une facture électronique reçue, dont la structure est l'acheteur, ou émise, quand elle vend (`OUT`). */
	private function createInvoicing(string $direction = \invoicing\Invoicing::IN): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => $direction,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'DEDUP-'.$partnerId,
			'type' => 380,
			'date' => date('Y-m-d'),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/**
	 * Une suggestion posée telle quelle : le calcul qui la produirait d'ordinaire pèse des libellés
	 * et des dates, et ne permettrait pas de choisir l'indice de confiance que chaque cas demande.
	 */
	private function createSuggestion(\bank\Cashflow $eCashflow, \invoicing\Invoicing $eInvoicing, int $confidence, int $weight): Suggestion {

		return $this->insertSuggestion([
			'cashflow' => $eCashflow,
			'payment' => new \payment\Payment(),
			'invoice' => new \selling\Invoice(),
			'invoicing' => $eInvoicing,
			'source' => Suggestion::INVOICING,
		], $confidence, $weight);

	}

	/** La suggestion de l'autre forme : un règlement de facture, que l'écran met sous sa facture. */
	private function createSuggestionForPayment(\bank\Cashflow $eCashflow, \payment\Payment $ePayment, int $confidence, int $weight): Suggestion {

		return $this->insertSuggestion([
			'cashflow' => $eCashflow,
			'payment' => $ePayment,
			'invoice' => new \selling\Invoice(),
			'invoicing' => new \invoicing\Invoicing(),
			'source' => Suggestion::INVOICE,
		], $confidence, $weight);

	}

	private function insertSuggestion(array $values, int $confidence, int $weight): Suggestion {

		$eSuggestion = new Suggestion($values + [
			'paymentMethod' => $this->getMethod(),
			'status' => Suggestion::WAITING,
			'reason' => new \Set([Suggestion::AMOUNT => TRUE]),
			'confidence' => $confidence,
			'weight' => $weight,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		Suggestion::model()->insert($eSuggestion);

		return $eSuggestion;

	}

	private function createDebit(): \bank\Cashflow {
		return $this->createCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'DEDUP '.uniqid());
	}

	private function createCredit(): \bank\Cashflow {
		return $this->createCashflow(\bank\Cashflow::CREDIT, self::AMOUNT, 'DEDUP '.uniqid());
	}

	private function getDisplayedIds(): array {
		return SuggestionLib::getWaitingToDisplay($this->eStructure)->getIds();
	}

	public function testTheReferenceStructureStartsWithoutAnySuggestion(): void {

		$this->assertEquals([], $this->getDisplayedIds(), 'décor : la structure de référence ne porte aucune suggestion en attente');

	}

	/** Deux mouvements pour une même facture : seul celui du meilleur indice est proposé. */
	public function testOneDocumentIsProposedOnce(): void {

		$eInvoicing = $this->createInvoicing();

		$eSuggestionLow = $this->createSuggestion($this->createDebit(), $eInvoicing, confidence: 2, weight: 200);
		$eSuggestionHigh = $this->createSuggestion($this->createDebit(), $eInvoicing, confidence: 3, weight: 100);

		$this->assertEquals([$eSuggestionHigh['id']], $this->getDisplayedIds(), 'un seul document proposé, celui de l\'indice 3 et non celui du poids le plus lourd');

	}

	/** Deux factures pour un même mouvement : le mouvement n'est proposé qu'une fois. */
	public function testOneCashflowIsProposedOnce(): void {

		$eCashflow = $this->createDebit();

		$this->createSuggestion($eCashflow, $this->createInvoicing(), confidence: 1, weight: 900);
		$eSuggestionHigh = $this->createSuggestion($eCashflow, $this->createInvoicing(), confidence: 4, weight: 100);

		$this->assertEquals([$eSuggestionHigh['id']], $this->getDisplayedIds(), 'un seul mouvement proposé, celui de l\'indice 4');

	}

	/** À indice égal, le poids départage. */
	public function testWeightBreaksTheTie(): void {

		$eInvoicing = $this->createInvoicing();

		$this->createSuggestion($this->createDebit(), $eInvoicing, confidence: 3, weight: 100);
		$eSuggestionHeavy = $this->createSuggestion($this->createDebit(), $eInvoicing, confidence: 3, weight: 500);

		$this->assertEquals([$eSuggestionHeavy['id']], $this->getDisplayedIds(), 'à indice égal, le poids le plus lourd survit');

	}

	/** Deux documents et deux mouvements sans recouvrement : les deux lignes restent. */
	public function testIndependentSuggestionsBothRemain(): void {

		$eSuggestionFirst = $this->createSuggestion($this->createDebit(), $this->createInvoicing(), confidence: 3, weight: 300);
		$eSuggestionSecond = $this->createSuggestion($this->createDebit(), $this->createInvoicing(), confidence: 2, weight: 200);

		$this->assertEquals([$eSuggestionFirst['id'], $eSuggestionSecond['id']], $this->getDisplayedIds(), 'rien de commun entre elles : les deux sont proposées, par indice décroissant');

	}

	/**
	 * L'autre forme de suggestion, et le cas qui prouve que sa clé va bien chercher la facture du
	 * règlement : deux règlements de deux factures différentes restent deux lignes. Si la clé se
	 * repliait sur le règlement mal chargé, les deux se confondraient et une seule survivrait — le
	 * dédoublonnage aurait l'air de marcher en écartant une ligne légitime.
	 *
	 * Aucune structure du parc de dev ne porte cette forme en attente le 20/09/2026 (les 66
	 * suggestions sans facture directe sont toutes des factures électroniques), donc seul un décor
	 * peut l'éprouver.
	 */
	public function testTwoPaymentsOfTwoInvoicesBothRemain(): void {

		$eReconciliationFirst = $this->createInvoiceReconciled(120.00, 120.00, 120.00);
		$eReconciliationSecond = $this->createInvoiceReconciled(130.00, 130.00, 130.00);

		$eSuggestionFirst = $this->createSuggestionForPayment($this->createDebit(), $eReconciliationFirst['payment'], confidence: 3, weight: 300);
		$eSuggestionSecond = $this->createSuggestionForPayment($this->createDebit(), $eReconciliationSecond['payment'], confidence: 2, weight: 200);

		$this->assertEquals([$eSuggestionFirst['id'], $eSuggestionSecond['id']], $this->getDisplayedIds(), 'deux règlements de deux factures : deux lignes, la clé ayant bien lu la facture de chacun');

	}

	/**
	 * Le compteur du titre annonce la liste, et non ce qui attend en base : il comptait les mouvements
	 * distincts, ce qui a cessé de vouloir dire « lignes proposées » le jour où un mouvement a pu être
	 * écarté par un document déjà retenu. Deux mouvements pour une facture et un compteur à 2 pour une
	 * seule ligne : c'est exactement ce qui se lit comme un travail escamoté.
	 */
	public function testTheCounterAnnouncesWhatTheScreenShows(): void {

		// Une facture émise et deux encaissements : le compteur est celui des ventes, où une facture d'achat n'entre pas
		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT);

		$this->createSuggestion($this->createCredit(), $eInvoicing, confidence: 2, weight: 200);
		$this->createSuggestion($this->createCredit(), $eInvoicing, confidence: 3, weight: 100);

		$this->assertEquals(1, SuggestionLib::countWaiting($this->eStructure), 'deux mouvements pour une facture : le compteur annonce la seule ligne proposée');
		$this->assertEquals(SuggestionLib::countWaiting($this->eStructure), count($this->getDisplayedIds()), 'le compteur et la liste disent le même nombre');

	}

	/**
	 * Ce qui rend l'écart acceptable : la suggestion masquée revient dès que celle qui la masquait
	 * n'attend plus. Sans ce retour, ignorer la première ferait disparaître un rapprochement
	 * possible sans que rien ne le dise.
	 */
	public function testTheHiddenSuggestionComesBackOnceTheOtherIsIgnored(): void {

		$eInvoicing = $this->createInvoicing();

		$eSuggestionLow = $this->createSuggestion($this->createDebit(), $eInvoicing, confidence: 2, weight: 200);
		$eSuggestionHigh = $this->createSuggestion($this->createDebit(), $eInvoicing, confidence: 3, weight: 100);

		$this->assertEquals([$eSuggestionHigh['id']], $this->getDisplayedIds(), 'au départ, seule celle de l\'indice 3 est proposée');

		SuggestionLib::ignore($eSuggestionHigh);

		$this->assertEquals([$eSuggestionLow['id']], $this->getDisplayedIds(), 'ignorée, elle laisse remonter celle qu\'elle masquait');

	}

}
?>
