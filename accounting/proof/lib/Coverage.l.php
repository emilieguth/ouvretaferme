<?php
namespace proof;

/**
 * Ce que les justificatifs couvrent d'un paiement ou d'un groupe d'écritures (G3-7, G4-1) : un
 * rattachement partiel ne justifie que ce qu'il couvre.
 *
 * Un groupe est couvert en partie quand seuls des justificatifs le justifient, sans marque « sans
 * justificatif requis », sans facture électronique reçue, lettrage ni numéro de pièce
 * (`OperationLib::getJustifiedOtherwiseSql()`), que tous disent leur montant, et que la somme de ce
 * qu'ils opposent au paiement (`Proof::getAmountCompared()`) reste sous le total de ses débits. Sa
 * part non justifiée se répartit sur ses débits de charge au prorata de leur montant. Le point de
 * clôture ne la lit pas : il demande une pièce, et le groupe en a une (R-121).
 *
 * Chaque requête part d'un modèle neuf, jamais d'un singleton : `journal\OperationLib::applySearch()`
 * appelle ces lectures au milieu de la requête qu'elle construit sur `\journal\Operation::model()`, et
 * en joignant `OperationCashflow::model()`, dont elles consommeraient les conditions.
 */
class CoverageLib {

	/**
	 * La règle, dite une fois : ce que couvrent ces justificatifs, distincts, d'un total de `$total`,
	 * `covered` et `total` sans signe. Chacun couvre le montant qu'il oppose au paiement
	 * (`Proof::getAmountCompared()`), son reste à régler prouvé plutôt que son TTC (décidé le
	 * 2026-11-14). NULL sans justificatif, si l'un d'eux ne dit pas ce qu'il couvre, ce qui le fait
	 * passer pour couvrant tout, ou si le total est couvert. `CandidateLib::getPartlyCoveredSql()` en
	 * SQL : changer la règle de l'un demande de changer l'autre.
	 */
	public static function getCoverage(array $proofs, float $total): ?array {

		if($proofs === []) {
			return NULL;
		}

		$covered = 0.0;

		foreach($proofs as $eProof) {

			if($eProof->hasValues() === FALSE) {
				return NULL;
			}

			$amountCompared = $eProof->getAmountCompared();

			if($amountCompared === NULL) {
				return NULL;
			}

			$covered += abs($amountCompared);

		}

		$covered = round($covered, 2);
		$total = round(abs($total), 2);

		if($total - $covered <= 0.0) {
			return NULL;
		}

		return [
			'covered' => $covered,
			'total' => $total,
		];

	}

	/**
	 * La part non couverte d'une ligne de montant `$amount`, dans un groupe dont `$coverage` dit la
	 * couverture.
	 */
	public static function getUncoveredShare(float $amount, array $coverage): float {

		return round($amount * ($coverage['total'] - $coverage['covered']) / $coverage['total'], 2);

	}

	/**
	 * Parmi ces groupes d'écritures, ceux que leurs justificatifs ne couvrent qu'en partie, avec leur
	 * couverture, indexés par `hash`.
	 */
	public static function getPartialByHashes(array $hashes): array {

		if($hashes === []) {
			return [];
		}

		$totals = new \journal\OperationModel()
			->select([
				'hash',
				'total' => new \Sql(OperationLib::getGroupAmountSql(), 'float'),
			])
			->whereHash('IN', $hashes)
			->where(self::getProofOnlySql())
			->group(new \Sql('m1.hash'))
			->getCollection()
			->makeArray(function(\journal\Operation $eOperation, &$key) {
				$key = $eOperation['hash'];
				return $eOperation['total'];
			});

		if($totals === []) {
			return [];
		}

		$proofs = self::getProofsByHash(array_keys($totals));

		$partial = [];

		foreach($totals as $hash => $total) {

			$coverage = self::getCoverage(array_values($proofs[$hash]), $total);

			if($coverage !== NULL) {
				$partial[$hash] = $coverage;
			}

		}

		return $partial;

	}

	/**
	 * Les débits de charge des groupes couverts en partie, chacun avec sa part non couverte
	 * (`uncovered`). `$apply` borne les écritures comme la liste qui les additionne, la balance par
	 * sa période et son compte.
	 */
	public static function getUncoveredOperations(\Closure $apply): \Collection {

		$cOperation = $apply(OperationLib::applyChargeDebit(new \journal\OperationModel()))
			->select(['id', 'hash', 'accountLabel', 'thirdParty', 'amount'])
			->where(self::getProofOnlySql())
			->getCollection();

		$partial = self::getPartialByHashes(array_values(array_unique($cOperation->getColumn('hash'))));

		$cOperationUncovered = $cOperation->find(fn(\journal\Operation $eOperation) => isset($partial[$eOperation['hash']]));

		foreach($cOperationUncovered as $eOperation) {
			$eOperation['uncovered'] = self::getUncoveredShare($eOperation['amount'], $partial[$eOperation['hash']]);
		}

		return $cOperationUncovered;

	}

	/**
	 * Les groupes couverts en partie dans ces bornes, que le livre journal ajoute à ses écritures sans
	 * justificatif : la balance y renvoie pour leur part non couverte.
	 */
	public static function getUncoveredHashes(\Closure $apply): array {

		return array_values(array_unique(self::getUncoveredOperations($apply)->getColumn('hash')));

	}

	/**
	 * Un groupe qui porte une pièce et que seuls des justificatifs justifient : la condition se pose
	 * en SQL pour que seuls ces groupes remontent, la couverture se calculant ensuite sur eux seuls.
	 */
	private static function getProofOnlySql(): \Sql {

		return new \Sql('(m1.hash IS NOT NULL AND '.OperationLib::getProofSql().' AND NOT '.OperationLib::getJustifiedOtherwiseSql().')', 'bool');

	}

	/**
	 * Les justificatifs de chacun de ces groupes, par les chemins de `OperationLib::fillOperations()` :
	 * le groupe, ses opérations bancaires, rattachées ou rapprochées d'une ligne de caisse, et sa
	 * ligne de caisse. Un justificatif atteint par deux chemins ne compte qu'une fois, et un groupe
	 * qu'aucun chemin n'atteint rend une liste vide.
	 */
	private static function getProofsByHash(array $hashes): array {

		$selection = ['proof' => ['reading', 'edited', 'nature', 'amount', 'amountDueForPayment']];

		$proofs = array_fill_keys($hashes, []);

		$cProofOperation = new OperationModel()
			->select(['hash'] + $selection)
			->whereHash('IN', $hashes)
			->getCollection();

		foreach($cProofOperation as $eProofOperation) {
			$proofs[$eProofOperation['hash']][$eProofOperation['proof']['id']] = $eProofOperation['proof'];
		}

		$hashesByCashflow = [];

		$cOperationCashflow = new \journal\OperationCashflowModel()
			->select(['cashflow', 'operation' => ['hash']])
			->whereOperation('IN', new \journal\OperationModel()->select('id')->whereHash('IN', $hashes)->getSql())
			->getCollection();

		foreach($cOperationCashflow as $eOperationCashflow) {
			$hashesByCashflow[$eOperationCashflow['cashflow']['id']][] = $eOperationCashflow['operation']['hash'];
		}

		$cReconciliation = new \bank\ReconciliationModel()
			->select(['cashflow', 'accountingHash'])
			->whereSource(\bank\Reconciliation::CASH)
			->whereAccountingHash('IN', $hashes)
			->getCollection();

		foreach($cReconciliation as $eReconciliation) {
			$hashesByCashflow[$eReconciliation['cashflow']['id']][] = $eReconciliation['accountingHash'];
		}

		$cProofCashflow = $hashesByCashflow === [] ? new \Collection() : new CashflowModel()
			->select(['cashflow'] + $selection)
			->whereCashflow('IN', array_keys($hashesByCashflow))
			->getCollection();

		foreach($cProofCashflow as $eProofCashflow) {
			foreach($hashesByCashflow[$eProofCashflow['cashflow']['id']] as $hash) {
				$proofs[$hash][$eProofCashflow['proof']['id']] = $eProofCashflow['proof'];
			}
		}

		$hashesByCash = new \cash\CashModel()
			->select(['id', 'accountingHash'])
			->whereAccountingHash('IN', $hashes)
			->getCollection()
			->makeArray(function(\cash\Cash $eCash, &$key) {
				$key = $eCash['id'];
				return $eCash['accountingHash'];
			});

		$cProofCash = $hashesByCash === [] ? new \Collection() : new CashModel()
			->select(['cash'] + $selection)
			->whereCash('IN', array_keys($hashesByCash))
			->getCollection();

		foreach($cProofCash as $eProofCash) {
			$proofs[$hashesByCash[$eProofCash['cash']['id']]][$eProofCash['proof']['id']] = $eProofCash['proof'];
		}

		return $proofs;

	}

}
?>
