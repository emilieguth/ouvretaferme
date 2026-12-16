<?php
namespace cash;

/**
 * Le cahier de caisse face au FEC repris d'un cabinet, en deux gestes.
 *
 * 1. Les brouillons que le FEC porte déjà (getDrafts(), deleteDrafts()). Une structure qui commence à
 *    saisir son cahier alors que le cabinet tient encore la caisse se retrouve, après la reprise du
 *    FEC, avec la même opération deux fois : au journal, par le FEC, et au brouillard du cahier.
 *    Valider le brouillon l'écrirait une seconde fois. Premier cas, une structure (28/09/2026) : remise de
 *    chèques du 20/01/2026, 81,30 €, au brouillard du cahier et au journal 11 du cabinet.
 *
 * 2. Le report des mouvements du FEC dans le cahier (prepareReplay(), checkReplay(), replay()), pour
 *    que le cahier retombe sur le solde du compte. Une structure qui a ouvert son cahier sur le solde
 *    du compte de caisse, alors que le cabinet tenait encore la caisse, a un cahier resté à ce solde
 *    initial pendant que le FEC fait bouger le compte. Premier cas, la même structure (28/09/2026) : cahier à
 *    515,09 € depuis le 01/01/2026, 531 à 74,60 € au 23/03 après 13 mouvements du cabinet.
 *
 * Aucun auteur, comme un import FEC que la file traite : les opérations du cahier, leur validation
 * et le journal des événements sont écrits sans utilisateur en ligne.
 *
 * Appelé par les scripts cash/configure/fecDraft et cash/configure/fecReplay.
 */
class FecReplayLib {

	/**
	 * Chaque brouillon de la structure, avec les écritures du compte de son cahier qui portent sa date
	 * et son montant. Le sens n'entre pas dans la correspondance : la saisie du cahier se trompe
	 * parfois de sens (une structure a noté en entrée une remise de chèques qui sort de la caisse).
	 *
	 * @return list<array{eCash: Cash, cOperation: \Collection}>
	 */
	public static function getDrafts(): array {

		$cCash = Cash::model()
			->select(Cash::getSelection())
			->whereStatus(Cash::DRAFT)
			->sort(['register' => SORT_ASC, 'date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$drafts = [];

		foreach($cCash as $eCash) {

			$cOperation = \journal\Operation::model()
				->select(['id', 'date', 'accountLabel', 'description', 'amount', 'type', 'journalCode' => ['code']])
				->whereAccountLabel('LIKE', $eCash['register']['accountNumber'].'%')
				->whereDate($eCash['date'])
				->whereAmount($eCash['amountIncludingVat'])
				->getCollection();

			$drafts[] = [
				'eCash' => $eCash,
				'cOperation' => $cOperation,
			];

		}

		return $drafts;

	}

	/**
	 * Supprime les brouillons désignés. Un brouillon n'est supprimé que si une écriture du compte du
	 * cahier porte sa date et son montant : un brouillon désigné sans son écriture arrête tout, avant
	 * toute suppression. Les opérations validées ne sont jamais touchées, leur période étant close.
	 *
	 * @param list<int> $cashIds
	 * @return list<Cash> les brouillons supprimés, ou à supprimer sans $write
	 */
	public static function deleteDrafts(array $drafts, array $cashIds, bool $write): array {

		$found = [];

		foreach($drafts as $draft) {

			if($draft['cOperation']->notEmpty()) {
				$found[] = $draft['eCash']['id'];
			}

		}

		$missing = array_diff($cashIds, $found);

		if($missing !== []) {
			throw new \Exception('Brouillons désignés sans écriture au journal : '.implode(', ', $missing));
		}

		$deleted = [];

		foreach($drafts as $draft) {

			$eCash = $draft['eCash'];

			if(in_array($eCash['id'], $cashIds) === FALSE) {
				continue;
			}

			if($write) {
				CashLib::delete($eCash);
			}

			$deleted[] = $eCash;

		}

		return $deleted;

	}

	/**
	 * Un cahier ne reçoit les mouvements du FEC que s'il est rattaché à un compte, alimenté à la main
	 * et pourvu d'un solde initial, sur lequel le report s'appuie.
	 */
	public static function checkRegister(Register $eRegister): Cash {

		if($eRegister->empty() or $eRegister['accountNumber'] === NULL) {
			throw new \Exception('Paramètre register=<id> requis, cahier rattaché à un compte');
		}

		if($eRegister->isFedByPartner()) {
			throw new \Exception('Cahier '.$eRegister['id'].' alimenté par un partenaire : ses mouvements viennent de l\'import, pas du FEC');
		}

		$eCashInitial = CashLib::getInitialByRegister($eRegister);

		if($eCashInitial->empty()) {
			throw new \Exception('Cahier '.$eRegister['id'].' sans solde initial');
		}

		return $eCashInitial;

	}

	/**
	 * Le compte du cahier et la date à partir de laquelle ses mouvements se reprennent : le lendemain
	 * de sa clôture, jamais avant son solde initial.
	 *
	 * @return array{accountLabel: string, fromDate: string}
	 */
	public static function getReplayStart(Register $eRegister, Cash $eCashInitial): array {

		return [
			'accountLabel' => \account\AccountLabelLib::pad($eRegister['accountNumber']),
			'fromDate' => max($eCashInitial['date'], date('Y-m-d', strtotime($eRegister['closedAt'].' + 1 DAY'))),
		];

	}

	/**
	 * Chaque pièce du FEC qui touche le compte du cahier après sa dernière opération validée devient
	 * une opération du cahier, construite par build() comme une saisie de l'écran. Rien n'est écrit.
	 *
	 * Ce que le cahier retient de la pièce :
	 * - le sens : un débit du compte de caisse est une entrée, un crédit une sortie ;
	 * - la nature, d'après la contrepartie la plus forte hors caisse et TVA : 58 ou 512 versement en
	 *   banque, 70 vente, 60 achat, tout autre compte saisie libre ;
	 * - la TVA de la pièce, quand elle tient dans le montant de caisse (une vente payée en espèces).
	 *   Une pièce qui ne passe en caisse qu'un reliquat (une structure, 09/02/2026 : 0,01 € d'une remise
	 *   carte) entre sans TVA. Le détail n'a qu'une valeur d'affichage, l'écriture étant celle du FEC.
	 *
	 * Une pièce déjà reportée (même hash sur le cahier) n'est pas reportée deux fois.
	 *
	 * @return array{pieces: list<array{eCash: Cash, hash: string, date: string, description: string, amount: float, vat: float, accountNumber: string}>, balance: float, lastDate: ?string}
	 */
	public static function prepareReplay(Register $eRegister, string $accountLabel, string $fromDate): array {

		$hashesReplayed = Cash::model()
			->select(['accountingHash'])
			->whereRegister($eRegister)
			->whereAccountingHash('!=', NULL)
			->getColumn('accountingHash');

		// L'à-nouveau est le solde initial du cahier, que celui-ci porte déjà
		$cOperationCash = \journal\Operation::model()
			->select(['id', 'hash', 'date', 'type', 'amount', 'description'])
			->whereAccountLabel($accountLabel)
			->whereIsOpening(FALSE)
			->whereDate('>=', $fromDate)
			->whereHash('NOT IN', $hashesReplayed, if: $hashesReplayed !== [])
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$pieces = [];

		foreach($cOperationCash as $eOperation) {

			$pieces[$eOperation['hash']] ??= ['date' => $eOperation['date'], 'description' => $eOperation['description'], 'signed' => 0.0];
			$pieces[$eOperation['hash']]['signed'] += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];

		}

		$replay = [
			'pieces' => [],
			'balance' => $eRegister['balance'],
			'lastDate' => NULL,
		];

		foreach($pieces as $hash => $piece) {

			$signed = round($piece['signed'], 2);

			if($signed === 0.0) {
				continue;
			}

			$cOperationPiece = \journal\Operation::model()
				->select(['accountLabel', 'accountNumber', 'type', 'amount'])
				->whereHash($hash)
				->whereAccountLabel('!=', $accountLabel)
				->getCollection();

			$counterparts = [];
			$vatSigned = 0.0;

			foreach($cOperationPiece as $eOperation) {

				if(str_starts_with($eOperation['accountLabel'], '445')) {
					$vatSigned += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
				} else {
					$counterparts[$eOperation['accountNumber']] = ($counterparts[$eOperation['accountNumber']] ?? 0.0) + $eOperation['amount'];
				}

			}

			// Le numéro de l'écriture et non son libellé : l'import l'a rattachée au compte du plan
			// qui l'accueille (70 pour un 70300000 que le plan ne détaille pas)
			arsort($counterparts);
			$counterpart = (string)array_key_first($counterparts);

			$amount = abs($signed);
			$vat = round(abs($vatSigned), 2);

			if($vat >= $amount) {
				$vat = 0.0;
			}

			$amountExcludingVat = round($amount - $vat, 2);

			$eCash = new Cash([
				'register' => $eRegister,
				'transaction' => new Transaction(),
				'source' => self::getSource($counterpart),
				'type' => ($signed > 0) ? Cash::CREDIT : Cash::DEBIT,
				'date' => NULL,
			]);

			$input = [
				'date' => $piece['date'],
				'type' => $eCash['type'],
				'amountIncludingVat' => $amount,
				'accountNumber' => $counterpart,
				'amountExcludingVat' => $amountExcludingVat,
				'vatRate' => ($vat > 0.0) ? round($vat / $amountExcludingVat * 100, 1) : 0.0,
				'vat' => $vat,
				'description' => $piece['description'],
			];

			$fw = new \FailWatch();

			$eCash->build(['date'], $input);
			$eCash->build(CashLib::getPropertiesCreate()($eCash), $input);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Pièce '.$hash.' refusée : '.$fw));

			$replay['pieces'][] = [
				'eCash' => $eCash,
				'hash' => $hash,
				'date' => $piece['date'],
				'description' => $piece['description'],
				'amount' => $amount,
				'vat' => $vat,
				'accountNumber' => $counterpart,
			];

			$replay['balance'] = round($replay['balance'] + $signed, 2);
			$replay['lastDate'] = $piece['date'];

		}

		return $replay;

	}

	/**
	 * Les garde-fous d'un report : le nombre de pièces et le solde attendus, quand ils sont donnés,
	 * doivent tomber juste ; un brouillon déjà présent dans la période arrête tout, la validation
	 * l'emporterait avec les mouvements repris (cf. getDrafts()).
	 */
	public static function checkReplay(Register $eRegister, array $replay, ?int $expected, ?float $balanceExpected): void {

		$count = count($replay['pieces']);

		if($expected !== NULL and $count !== $expected) {
			throw new \Exception('Attendu '.$expected.' pièce(s), trouvé '.$count);
		}

		if($balanceExpected !== NULL and round($balanceExpected, 2) !== $replay['balance']) {
			throw new \Exception('Solde attendu '.$balanceExpected.', calculé '.$replay['balance']);
		}

		$drafts = Cash::model()
			->whereRegister($eRegister)
			->whereStatus(Cash::DRAFT)
			->whereDate('<=', $replay['lastDate'])
			->count();

		if($drafts > 0) {
			throw new \Exception($drafts.' brouillon(s) dans la période : la validation les emporterait');
		}

	}

	/**
	 * Écrit un report préparé par prepareReplay() et passé par checkReplay(). Chaque opération est
	 * validée puis marquée intégrée en comptabilité par le hash de sa pièce, exactement comme le fait
	 * l'import de la pré-comptabilité : elle ne repart jamais au journal, et le badge du cahier renvoie
	 * à la pièce du cabinet. La validation clôt le cahier la veille du dernier mouvement repris, comme
	 * au geste de l'écran : les jours suivants restent ouverts à la saisie de la structure.
	 *
	 * @return Register le cahier relu après le report
	 */
	public static function replay(Register $eRegister, array $replay): Register {

		Cash::model()->beginTransaction();

			foreach($replay['pieces'] as $piece) {
				CashLib::create($piece['eCash']);
			}

			CashLib::validateUntilDate($eRegister, $replay['lastDate']);

			foreach($replay['pieces'] as $piece) {
				CashLib::setImported($piece['eCash'], $piece['hash']);
			}

			$eRegister = RegisterLib::getById($eRegister['id']);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_VALIDATE, [
				'register' => $eRegister,
				'to' => $eRegister['closedAt'],
				'nCash' => count($replay['pieces']),
			]);

		Cash::model()->commit();

		return $eRegister;

	}

	private static function getSource(string $accountLabel): string {

		if(str_starts_with($accountLabel, '58') or str_starts_with($accountLabel, '512')) {
			return Cash::BANK_MANUAL;
		} else if(str_starts_with($accountLabel, '70')) {
			return Cash::SELL_MANUAL;
		} else if(str_starts_with($accountLabel, '60')) {
			return Cash::BUY_MANUAL;
		} else {
			return Cash::OTHER;
		}

	}

}
?>
