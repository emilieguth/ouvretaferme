<?php
namespace preaccounting;

/**
 * La reprise de l'historique des factures de vente : les lignes qu'un rapprochement ou un passage en
 * comptabilité fait avant que le geste les écrive lui-même (`selling\HistoryLib::createByPayments()`).
 *
 * Elle part de l'état présent, jamais du passé : un geste défait depuis n'a plus rien qui le dise, et sa ligne ne
 * se reprend pas. Chaque ligne porte la date du geste d'origine, lue dans la donnée qu'il a laissée :
 * - le rapprochement bancaire, sa date de création, et son auteur dans le journal des actions comptables quand
 *   l'opération, le montant et le numéro de la facture y désignent un seul rapprochement fait à ce moment ;
 * - la ligne de cahier de caisse, sa date de création, qui est celle du rattachement (`cash\SuggestionLib::importCreate()`
 *   crée la ligne et y rattache le règlement), sans auteur, qu'elle ne garde pas ;
 * - le jeu d'écritures, la date et l'auteur de sa première écriture.
 *
 * Un geste fait avant la création de la facture l'a été sur la vente qu'elle a reprise : il n'appartient pas à
 * l'historique de la facture (décidé le 2026-11-28), qui ne reçoit pas sa ligne, et `getAnterior()` retire celles
 * qu'il y a laissées. La facture prend les règlements de sa vente au moment où elle est créée
 * (`selling\InvoiceLib::createFinal()`, `createDeposit()`), et `selling\InvoiceLib::create()` écrit ensuite sa ligne
 * `invoice-created` : sa date est celle du passage. `createdAt` ne la remplace pas, chaque génération le réécrit
 * (`selling\InvoiceLib::generate()`), et sert seulement à une facture sans cette ligne (`getCreations()`).
 *
 * Une ligne n'est écrite que si la facture n'en porte aucune du même événement pour l'un des mêmes règlements,
 * quelle que soit sa date : un geste fait depuis le déploiement a déjà écrit la sienne, datée du geste, et la
 * reprise rejouée n'ajoute rien.
 */
class InvoiceHistoryLib {

	public const BANK = 'invoice-bank-reconciled';
	public const CASH = 'invoice-cash-reconciled';
	public const INVOICE = 'invoice-accounted';
	public const PAYMENT = 'invoice-payment-accounted';

	/** Les gestes qu'une vente peut porter avant sa facture, que la facture reprend avec ses règlements. */
	private const DONE = [self::BANK, self::CASH, self::PAYMENT];

	/**
	 * L'écart entre la création d'une facture et les lignes que la création écrivait jusqu'au 2026-11-28 pour les
	 * gestes de sa vente, dans la même requête.
	 */
	private const INVOICING_DELAY = 60;

	/**
	 * L'écart entre la création d'un rapprochement et sa ligne au journal des actions comptables, écrite dans
	 * la même requête après lui (`bank/reconciliation`, `preaccounting\SuggestionLib`).
	 */
	private const LOG_DELAY = 60;

	/**
	 * Les lignes qui manquent à l'historique des factures de `$eStructure`, dont la base doit être ouverte : une
	 * par geste, `['invoice' => id, 'payments' => ids, 'fqn' => …, 'date' => …, 'user' => id ou NULL]`.
	 * `payments` est vide pour la pièce d'une facture, ou pour un rapprochement dont le règlement a disparu.
	 *
	 * @return array<array{invoice: int, payments: int[], fqn: string, date: string, user: ?int}>
	 */
	public static function getMissing(\structure\Structure $eStructure): array {

		[, $posterior] = self::getGestures($eStructure);

		if($posterior === []) {
			return [];
		}

		$existing = self::getExisting($eStructure, array_values(array_unique(array_column($posterior, 'invoice'))));

		return array_values(array_filter($posterior, fn(array $line) => array_intersect(self::getKeys($line), $existing) === []));

	}

	/**
	 * Les lignes de l'historique des factures de `$eStructure`, dont la base doit être ouverte, qu'un geste fait sur
	 * la vente avant sa facture y a laissées, `id de la ligne => raison` :
	 * - `before`, une ligne datée d'avant la création de la facture, écrite par la reprise sous la date du geste ;
	 * - `origin`, une ligne écrite à la création de la facture pour un geste toujours en place, fait avant elle ;
	 * - `invoicing`, une ligne écrite à la création de la facture, dans la minute, pour un règlement né avant elle
	 *   (celui de la vente), dont le geste a été défait depuis ;
	 * - `undo`, le retrait d'un tel geste, sur un règlement né avant la facture, quand la facture ne garde
	 *   aucune ligne de ce geste, datée avant lui. Le retrait d'un règlement supprimé depuis ne se
	 *   date pas et reste.
	 * Une ligne qu'un geste encore en place et fait après la création de la facture justifie n'est jamais retenue.
	 *
	 * @return array<int, string>
	 */
	public static function getAnterior(\structure\Structure $eStructure): array {

		$cEvent = \selling\Event::model()
			->select(['id', 'fqn'])
			->whereFqn('IN', array_merge(self::DONE, array_keys(\selling\HistoryLib::UNDOING)))
			->getCollection(index: 'id');

		// Bornée par les factures de la structure, la lecture suit l'index de `invoice` au lieu de parcourir l'historique
		// de tout le parc, et le contrôle de la réparation la refait pour chaque structure comptable. Elle ne perd rien :
		// une ligne sans facture de la structure n'est pas lue plus bas (`$creations`)
		$cHistory = \selling\History::model()
			->select(['id', 'invoice', 'payment', 'event', 'date'])
			->whereStructure($eStructure)
			->whereSource(\selling\History::INVOICE)
			->whereInvoice('IN', \selling\Invoice::model()->select('id')->whereStructure($eStructure)->getSql())
			->whereEvent('IN', $cEvent)
			->sort(['id' => SORT_ASC])
			->getCollection();

		if($cHistory->empty()) {
			return [];
		}

		$creations = self::getCreations($eStructure, array_values(array_unique($cHistory->getColumnCollection('invoice')->getIds())));

		$paymentIds = $cHistory
			->find(fn(\selling\History $eHistory) => $eHistory['payment']->notEmpty())
			->getColumnCollection('payment')
			->getIds();

		// Un règlement né avant la facture était celui de sa vente ; un règlement supprimé depuis ne l'est plus pour personne
		$paymentCreations = [];

		foreach(array_chunk(array_values(array_unique($paymentIds)), 1000) as $paymentIdsChunk) {

			$cPayment = \payment\Payment::model()
				->select(['id', 'createdAt'])
				->whereStructure($eStructure)
				->whereId('IN', $paymentIdsChunk)
				->getCollection();

			foreach($cPayment as $ePayment) {
				$paymentCreations[$ePayment['id']] = $ePayment['createdAt'];
			}

		}

		[$anterior, $posterior] = self::getGestures($eStructure);

		$keysAnterior = self::getAllKeys($anterior);
		$keysPosterior = self::getAllKeys($posterior);

		$retained = [];
		$kept = [];
		$undos = [];

		foreach($cHistory as $eHistory) {

			$invoiceId = $eHistory['invoice']['id'];

			// Une ligne dont la facture n'est pas de la structure n'est pas lue : elle n'a rien à faire ici
			if(array_key_exists($invoiceId, $creations) === FALSE) {
				continue;
			}

			$fqn = $cEvent[$eHistory['event']['id']]['fqn'];
			$paymentId = $eHistory['payment']->empty() ? NULL : $eHistory['payment']['id'];
			$isSalePayment = ($paymentId !== NULL and array_key_exists($paymentId, $paymentCreations) and $paymentCreations[$paymentId] < $creations[$invoiceId]);

			if(array_key_exists($fqn, \selling\HistoryLib::UNDOING)) {
				$undos[] = [$eHistory, $fqn, $isSalePayment];
				continue;
			}

			$key = $invoiceId.'-'.$fqn.'-'.($paymentId ?? '');
			$isJustified = array_key_exists($key, $keysPosterior);

			if($eHistory['date'] < $creations[$invoiceId]) {
				$retained[$eHistory['id']] = 'before';
			} else if($isJustified === FALSE and array_key_exists($key, $keysAnterior)) {
				$retained[$eHistory['id']] = 'origin';
			} else if(
				$isJustified === FALSE and
				$isSalePayment and
				strtotime($eHistory['date']) - strtotime($creations[$invoiceId]) <= self::INVOICING_DELAY
			) {
				$retained[$eHistory['id']] = 'invoicing';
			} else {
				$kept[$invoiceId.'-'.$fqn][] = $eHistory['date'];
			}

		}

		foreach($undos as [$eHistory, $fqn, $isSalePayment]) {

			if($isSalePayment === FALSE) {
				continue;
			}

			$fqnDone = \selling\HistoryLib::UNDOING[$fqn];
			// Comparé à toute pose de la facture, et non à celle du seul règlement : le lot du 2026-11-28 signait le
			// retrait du plus petit règlement de la facture, qui n'était pas toujours celui de la pose
			$doneBefore = array_filter($kept[$eHistory['invoice']['id'].'-'.$fqnDone] ?? [], fn(string $date) => $date <= $eHistory['date']);

			if($doneBefore === []) {
				$retained[$eHistory['id']] = 'undo';
			}

		}

		ksort($retained);

		return $retained;

	}

	/**
	 * Retire ces lignes de l'historique des factures de `$eStructure`.
	 *
	 * @param int[] $historyIds
	 */
	public static function delete(\structure\Structure $eStructure, array $historyIds): void {

		foreach(array_chunk($historyIds, 1000) as $historyIdsChunk) {

			$cHistory = \selling\History::model()
				->select(['id'])
				->whereStructure($eStructure)
				->whereSource(\selling\History::INVOICE)
				->whereId('IN', $historyIdsChunk)
				->getCollection();

			foreach($cHistory as $eHistory) {
				\selling\HistoryLib::delete($eHistory);
			}

		}

	}

	/**
	 * Les gestes que l'état présent de `$eStructure` désigne, sur ses seules factures, en deux listes : ceux faits
	 * avant la création de la facture, sur sa vente, et les autres. La pièce d'une facture n'est jamais
	 * antérieure à elle.
	 *
	 * @return array{0: array, 1: array}
	 */
	private static function getGestures(\structure\Structure $eStructure): array {

		$lines = array_merge(
			self::getBank($eStructure),
			self::getCash($eStructure),
			self::getPayment($eStructure),
			self::getInvoice($eStructure),
		);

		if($lines === []) {
			return [[], []];
		}

		$creations = self::getCreations($eStructure, array_values(array_unique(array_column($lines, 'invoice'))));

		$anterior = [];
		$posterior = [];

		foreach($lines as $line) {

			if(array_key_exists($line['invoice'], $creations) === FALSE) {
				continue;
			}

			if($line['fqn'] !== self::INVOICE and $line['date'] < $creations[$line['invoice']]) {
				$anterior[] = $line;
			} else {
				$posterior[] = $line;
			}

		}

		return [$anterior, $posterior];

	}

	/**
	 * La date de création de ces factures de `$eStructure`, par id : une facture d'une autre structure n'en a pas.
	 * C'est la plus ancienne de sa ligne `invoice-created` et de `createdAt`, que chaque génération avance.
	 *
	 * @return array<int, string>
	 */
	private static function getCreations(\structure\Structure $eStructure, array $invoiceIds): array {

		$creations = [];

		foreach(array_chunk($invoiceIds, 1000) as $invoiceIdsChunk) {

			$cInvoice = \selling\Invoice::model()
				->select(['id', 'createdAt'])
				->whereStructure($eStructure)
				->whereId('IN', $invoiceIdsChunk)
				->getCollection();

			foreach($cInvoice as $eInvoice) {
				$creations[$eInvoice['id']] = $eInvoice['createdAt'];
			}

			$cHistory = \selling\History::model()
				->select([
					'invoice',
					'created' => new \Sql('MIN(m1.date)')
				])
				->join(\selling\Event::model(), 'm1.event = m2.id')
				->where('m1.structure', $eStructure)
				->where('m1.invoice', 'IN', $invoiceIdsChunk)
				->where('m2.fqn', 'invoice-created')
				->group(new \Sql('m1.invoice'))
				->getCollection();

			foreach($cHistory as $eHistory) {

				$invoiceId = $eHistory['invoice']['id'];

				if(array_key_exists($invoiceId, $creations) and $eHistory['created'] < $creations[$invoiceId]) {
					$creations[$invoiceId] = $eHistory['created'];
				}

			}

		}

		return $creations;

	}

	/** Les clés de ces gestes, en clés du tableau rendu. */
	private static function getAllKeys(array $lines): array {

		$keys = [];

		foreach($lines as $line) {
			foreach(self::getKeys($line) as $key) {
				$keys[$key] = TRUE;
			}
		}

		return $keys;

	}

	/** Les clés `facture-événement-règlement` d'un geste, une par règlement, une seule sans règlement. */
	private static function getKeys(array $line): array {

		if($line['payments'] === []) {
			return [$line['invoice'].'-'.$line['fqn'].'-'];
		}

		return array_map(fn(int $paymentId) => $line['invoice'].'-'.$line['fqn'].'-'.$paymentId, $line['payments']);

	}

	/**
	 * Écrit ces lignes, sous la date de leur geste et sans auteur quand il n'est pas retrouvé.
	 */
	public static function write(\structure\Structure $eStructure, array $lines): void {

		foreach($lines as $line) {

			\selling\HistoryLib::createByElement(
				new \selling\Invoice(['id' => $line['invoice'], 'structure' => $eStructure]),
				$line['fqn'],
				ePayment: ($line['payments'] === []) ? new \payment\Payment() : new \payment\Payment(['id' => min($line['payments'])]),
				eUser: ($line['user'] === NULL) ? new \user\User() : new \user\User(['id' => $line['user']]),
				date: $line['date']
			);

		}

	}

	/**
	 * Les clés `facture-événement-règlement` des lignes que l'historique de ces factures porte déjà.
	 */
	private static function getExisting(\structure\Structure $eStructure, array $invoiceIds): array {

		$cEvent = \selling\Event::model()
			->select(['id', 'fqn'])
			->whereFqn('IN', [self::BANK, self::CASH, self::INVOICE, self::PAYMENT])
			->getCollection(index: 'id');

		$existing = [];

		foreach(array_chunk($invoiceIds, 1000) as $invoiceIdsChunk) {

			$cHistory = \selling\History::model()
				->select(['invoice', 'payment', 'event'])
				->whereStructure($eStructure)
				->whereInvoice('IN', $invoiceIdsChunk)
				->whereEvent('IN', $cEvent)
				->getCollection();

			foreach($cHistory as $eHistory) {
				$existing[] = $eHistory['invoice']['id'].'-'.$cEvent[$eHistory['event']['id']]['fqn'].'-'.($eHistory['payment']->empty() ? '' : $eHistory['payment']['id']);
			}

		}

		return $existing;

	}

	private static function getBank(\structure\Structure $eStructure): array {

		$cReconciliation = \bank\Reconciliation::model()
			->select(['id', 'invoice', 'invoicing', 'payment', 'cashflow', 'amount', 'createdAt'])
			->or(
				fn() => $this->whereInvoice('!=', NULL),
				fn() => $this->whereInvoicing('!=', NULL),
			)
			->getCollection();

		if($cReconciliation->empty()) {
			return [];
		}

		$invoicingIds = $cReconciliation
			->find(fn(\bank\Reconciliation $eReconciliation) => $eReconciliation['invoicing']->notEmpty())
			->getColumnCollection('invoicing')
			->getIds();

		$cInvoicing = ($invoicingIds === []) ? new \Collection() : \invoicing\Invoicing::model()
			->select(['id', 'invoice', 'number'])
			->whereId('IN', $invoicingIds)
			->getCollection(index: 'id');

		$invoiceIds = [];

		foreach($cReconciliation as $eReconciliation) {

			if($eReconciliation['invoice']->notEmpty()) {
				$invoiceIds[$eReconciliation['id']] = $eReconciliation['invoice']['id'];
			} else if($cInvoicing->offsetExists($eReconciliation['invoicing']['id']) and $cInvoicing[$eReconciliation['invoicing']['id']]['invoice']->notEmpty()) {
				$invoiceIds[$eReconciliation['id']] = $cInvoicing[$eReconciliation['invoicing']['id']]['invoice']['id'];
			}

		}

		if($invoiceIds === []) {
			return [];
		}

		// La base de la structure ne nomme une facture que par son id, que la base commune donne à tout le parc : seule
		// une facture de la structure reçoit une ligne, écrite sous la structure parcourue
		$cInvoice = \selling\Invoice::model()
			->select(['id', 'number'])
			->whereStructure($eStructure)
			->whereId('IN', array_values(array_unique($invoiceIds)))
			->getCollection(index: 'id');

		$lines = [];

		foreach($cReconciliation as $eReconciliation) {

			if(
				array_key_exists($eReconciliation['id'], $invoiceIds) === FALSE or
				$cInvoice->offsetExists($invoiceIds[$eReconciliation['id']]) === FALSE
			) {
				continue;
			}

			$invoiceId = $invoiceIds[$eReconciliation['id']];

			$lines[] = [
				'invoice' => $invoiceId,
				'payments' => $eReconciliation['payment']->empty() ? [] : [$eReconciliation['payment']['id']],
				'fqn' => self::BANK,
				'date' => $eReconciliation['createdAt'],
				'user' => NULL,
				'cashflow' => $eReconciliation['cashflow']['id'],
				'amount' => $eReconciliation['amount'],
				'invoicing' => $eReconciliation['invoicing']->empty() ? NULL : $eReconciliation['invoicing']['id'],
			];

		}

		return self::findBankAuthors($lines, $cInvoice, $cInvoicing);

	}

	/**
	 * L'auteur de chaque rapprochement, lu dans le journal des actions comptables : l'événement nomme l'opération,
	 * le montant et le numéro du document, sans l'id du rapprochement. Seules ces trois clés et l'auteur sont lus,
	 * jamais le libellé de l'opération que l'événement porte aussi. Un rapprochement que deux lignes du journal
	 * pourraient désigner reste sans auteur.
	 */
	private static function findBankAuthors(array $lines, \Collection $cInvoice, \Collection $cInvoicing): array {

		if($lines === []) {
			return [];
		}

		$cLog = \securing\Log::model()
			->select([
				'doneBy',
				'doneAt',
				'cashflow' => new \Sql("JSON_UNQUOTE(JSON_EXTRACT(data, '$.cashflow.id'))"),
				'amount' => new \Sql("JSON_UNQUOTE(JSON_EXTRACT(data, '$.reconciliation.amount'))"),
				'document' => new \Sql("JSON_UNQUOTE(JSON_EXTRACT(data, '$.reconciliation.document'))"),
			])
			->whereEvent(\securing\LogSetting::EVENT_RECONCILIATE_DO)
			->whereDoneBy('!=', NULL)
			->getCollection();

		$logs = [];

		foreach($cLog as $eLog) {
			$logs[$eLog['cashflow'].'|'.round((float)$eLog['amount'], 2).'|'.$eLog['document']][] = [strtotime($eLog['doneAt']), $eLog['doneBy']['id']];
		}

		foreach($lines as $position => $line) {

			// Le numéro du document que le journal nomme : celui de la facture électronique pour un rapprochement fait
			// depuis elle, celui de la facture sinon
			if($line['invoicing'] !== NULL) {
				$document = $cInvoicing[$line['invoicing']]['number'];
			} else {
				$document = $cInvoice[$line['invoice']]['number'];
			}

			$key = $line['cashflow'].'|'.round($line['amount'], 2).'|'.$document;

			$candidates = array_values(array_filter(
				$logs[$key] ?? [],
				fn(array $log) => abs($log[0] - strtotime($line['date'])) <= self::LOG_DELAY
			));

			if(count($candidates) === 1) {
				$lines[$position]['user'] = $candidates[0][1];
			}

			unset($lines[$position]['cashflow'], $lines[$position]['amount'], $lines[$position]['invoicing']);

		}

		return $lines;

	}

	private static function getCash(\structure\Structure $eStructure): array {

		$cPayment = \payment\Payment::model()
			->select(['id', 'invoice', 'cash'])
			->whereStructure($eStructure)
			->whereCash('!=', NULL)
			->whereInvoice('!=', NULL)
			->getCollection();

		if($cPayment->empty()) {
			return [];
		}

		$cCash = \cash\Cash::model()
			->select(['id', 'createdAt'])
			->whereId('IN', $cPayment->getColumnCollection('cash'))
			->getCollection(index: 'id');

		$groups = [];

		foreach($cPayment as $ePayment) {

			// Un lien vers une ligne effacée de la base de la structure ne date rien
			if($cCash->offsetExists($ePayment['cash']['id']) === FALSE) {
				continue;
			}

			$groups[$ePayment['invoice']['id'].'-'.$ePayment['cash']['id']][] = $ePayment;

		}

		$lines = [];

		foreach($groups as $payments) {
			$lines[] = [
				'invoice' => $payments[0]['invoice']['id'],
				'payments' => array_map(fn(\payment\Payment $ePayment) => $ePayment['id'], $payments),
				'fqn' => self::CASH,
				'date' => $cCash[$payments[0]['cash']['id']]['createdAt'],
				'user' => NULL,
			];
		}

		return $lines;

	}

	private static function getPayment(\structure\Structure $eStructure): array {

		$cPayment = \payment\Payment::model()
			->select(['id', 'invoice', 'accountingHash'])
			->whereStructure($eStructure)
			->whereAccountingHash('!=', NULL)
			->whereInvoice('!=', NULL)
			->getCollection();

		$groups = [];

		foreach($cPayment as $ePayment) {
			$groups[$ePayment['invoice']['id'].'-'.$ePayment['accountingHash']][] = $ePayment;
		}

		$operations = \journal\OperationLib::getFirstByHashes(array_values(array_unique($cPayment->getColumn('accountingHash'))));

		$lines = [];

		foreach($groups as $payments) {

			$hash = $payments[0]['accountingHash'];

			// Une empreinte sans écriture ne date rien : le jeu d'écritures a disparu sans la retirer
			if(array_key_exists($hash, $operations) === FALSE) {
				continue;
			}

			$lines[] = [
				'invoice' => $payments[0]['invoice']['id'],
				'payments' => array_map(fn(\payment\Payment $ePayment) => $ePayment['id'], $payments),
				'fqn' => self::PAYMENT,
			] + $operations[$hash];

		}

		return $lines;

	}

	private static function getInvoice(\structure\Structure $eStructure): array {

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'accountingHash'])
			->whereStructure($eStructure)
			->whereAccountingHash('!=', NULL)
			->getCollection();

		$operations = \journal\OperationLib::getFirstByHashes(array_values(array_unique($cInvoice->getColumn('accountingHash'))));

		$lines = [];

		foreach($cInvoice as $eInvoice) {

			if(array_key_exists($eInvoice['accountingHash'], $operations) === FALSE) {
				continue;
			}

			$lines[] = [
				'invoice' => $eInvoice['id'],
				'payments' => [],
				'fqn' => self::INVOICE,
			] + $operations[$eInvoice['accountingHash']];

		}

		return $lines;

	}

}
?>
