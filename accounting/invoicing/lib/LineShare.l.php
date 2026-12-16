<?php
namespace invoicing;

/**
 * Les parts d'une ligne de frais (livraison, installation) dans la valeur des biens de sa facture (I4 du
 * sujet « une immobilisation depuis une ligne »). Seuls les coûts directement attribuables au bien entrent
 * dans sa valeur (PCG art. 213-8) : ce qu'aucune part ne prend reste dans le compte de la ligne de frais,
 * et n'est stocké nulle part, valant le HT de la ligne moins ses parts.
 *
 * Une part ne se pose qu'entre deux lignes de même taux de TVA : la part entre dans l'écriture de son bien
 * (`RatioTransactionLib::getAccounts()`), qui se ventile par taux, et un bien écrit sous deux taux aurait
 * deux écritures pour une fiche.
 */
Class LineShareLib extends LineShareCrud {

	/** La liste sous laquelle `distribute()` construit la part qui porte la somme de toutes (`LineShare::properties()`). */
	const SUM = 'sum';

	public static function delegateByLine(): LineShareModel {

		return LineShare::model()
			->select(['id', 'lineAsset', 'amount'])
			->sort(['id' => SORT_ASC])
			->delegateCollection('line', 'id');

	}

	/**
	 * La répartition proposée d'une ligne de frais entre des biens (I4b), par index de part : un seul bien
	 * prend tout ce que la charge laisse ; plusieurs, au prorata de leur HT, le dernier prenant le reste
	 * pour que la somme tombe au centime. C'est le seul endroit du prorata.
	 *
	 * Un prorata arrondi peut dépasser le reste quand les montants sont de quelques centimes (0,02 entre
	 * quatre biens égaux arrondit chaque part à 0,01) : une part ne prend jamais plus que ce qui reste,
	 * pour qu'aucune ne soit négative. Une charge plus grande que la ligne ne laisse rien aux biens, et la
	 * somme fausse se dit à l'enregistrement.
	 *
	 * @return array<int|string, float> par id de ligne de bien, puis `LineShare::CHARGE`
	 */
	public static function getProposal(Line $eLineFee, \Collection $cLineAsset, float $charge = 0.0): array {

		$eLineFee->expects(['netPriceExcludingVat']);
		$cLineAsset->expects(['netPriceExcludingVat']);

		$distributable = max(0.0, round($eLineFee['netPriceExcludingVat'] - $charge, 2));
		$total = round(array_sum($cLineAsset->getColumn('netPriceExcludingVat')), 2);
		$lastId = $cLineAsset->last()['id'];

		$proposal = [];
		$distributed = 0.0;

		foreach($cLineAsset as $eLineAsset) {

			$rest = round($distributable - $distributed, 2);

			if($eLineAsset['id'] === $lastId) {
				$amount = $rest;
			} else {
				$amount = min($rest, round($distributable * $eLineAsset['netPriceExcludingVat'] / $total, 2));
			}

			$proposal[$eLineAsset['id']] = $amount;
			$distributed = round($distributed + $amount, 2);

		}

		$proposal[LineShare::CHARGE] = $charge;

		return $proposal;

	}

	/**
	 * Les biens entre lesquels une ligne de frais peut se répartir (`isAssetOf()`), relus en base. La
	 * proposition se calcule à l'étape des comptes, qui la passe ici par id de ligne.
	 *
	 * @param array<int, string> $accountsProposed le compte proposé, par id de ligne
	 */
	public static function getAssets(Line $eLineFee, array $accountsProposed = []): \Collection {

		$eLineFee->expects(['id', 'invoicing', 'vatRate']);

		return Line::model()
			->select([
				'id', 'subtype', 'name', 'number', 'accountNumber', 'dictionaryNature', 'vatRate', 'netPriceExcludingVat',
				'invoicing' => ['profile']
			])
			->whereInvoicing($eLineFee['invoicing'])
			->whereId('!=', $eLineFee['id'])
			->whereVatRate($eLineFee['vatRate'])
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id')
			->find(fn(Line $eLine) => self::isAssetOf($eLineFee, $eLine, $accountsProposed));

	}

	/**
	 * Une ligne est un bien de la ligne de frais quand elle est de la même facture et du même taux, de HT
	 * positif, et que son compte posé, ou proposé quand aucun n'est posé, est une immobilisation (classe 2
	 * hors 28) : une part se pose sur un bien seulement proposé. L'étape des comptes l'applique aux lignes
	 * qu'elle a déjà en mémoire, `distribute()` aux lignes relues, et c'est la même règle.
	 *
	 * @param array<int, string> $accountsProposed le compte proposé, par id de ligne
	 */
	public static function isAssetOf(Line $eLineFee, Line $eLine, array $accountsProposed): bool {

		return (
			$eLine['invoicing']->is($eLineFee['invoicing']) and
			$eLine->is($eLineFee) === FALSE and
			$eLine['vatRate'] === $eLineFee['vatRate'] and
			$eLine['netPriceExcludingVat'] > 0.0 and
			$eLine->acceptUpdateAccountNumber() and
			self::isAsset($eLine['accountNumber'] ?? ($accountsProposed[$eLine['id']] ?? NULL))
		);

	}

	/**
	 * Une ligne qui peut se répartir : de HT positif sur une facture reçue qui n'est pas d'acompte, avec un
	 * compte posé ou proposé qui n'est pas lui-même un bien. Un avoir porte des HT négatifs, et n'a donc
	 * aucune part ; une facture émise peut porter une ligne en classe 2, la cession d'un bien, qui n'a
	 * aucune valeur d'acquisition à recevoir.
	 */
	public static function acceptDistribute(Line $eLineFee, array $accountsProposed): bool {

		$eLineFee->expects(['id', 'netPriceExcludingVat', 'accountNumber', 'invoicing']);
		$eLineFee['invoicing']->expects(['direction']);

		$accountNumber = $eLineFee['accountNumber'] ?? ($accountsProposed[$eLineFee['id']] ?? NULL);

		return (
			$eLineFee['invoicing']['direction'] === Invoicing::IN and
			$eLineFee['netPriceExcludingVat'] > 0.0 and
			$eLineFee->acceptUpdateAccountNumber() and
			$accountNumber !== NULL and
			self::isAsset($accountNumber) === FALSE
		);

	}

	private static function isAsset(?string $accountNumber): bool {

		return ($accountNumber !== NULL and \asset\AssetLib::isAsset($accountNumber));

	}

	/**
	 * La répartition d'une ligne de frais postée, en `amount[<id de la ligne du bien>]` et
	 * `amount[charge]` (I4a à I4c). Les index postés sont exactement les biens que la ligne peut prendre,
	 * relus ici, plus la charge : un bien qui a changé de compte, de taux ou de facture depuis l'affichage
	 * refuse le geste entier. Chaque part se construit sous son propre champ, et la somme se juge ensuite,
	 * au centime : une somme fausse n'écrit rien, et la ligne garde sa dernière répartition valide.
	 *
	 * La charge n'est pas écrite, elle est ce que les parts laissent, et une part nulle ne s'écrit pas.
	 *
	 * La ligne de frais et chaque bien qui reçoit une part, seulement proposés, reçoivent leur compte
	 * proposé dans la même transaction, comme une acceptation (CL-I4-06, CL-I4-08) : une part ne vit
	 * qu'entre deux comptes posés, et seul un écrivain du compte la défait (I4e).
	 *
	 * @param \Collection $cLineAccepted les lignes de la facture sans compte posé dont l'étape des comptes
	 * propose un compte, par id, préparées comme une acceptation (`preaccounting\PurchaseLib::applyAcceptedProposal()`).
	 * Calculées par le serveur, jamais lues dans le POST : elles disent quels index sont légitimes et quel
	 * compte chaque ligne reçoit
	 * @param array $propertiesAccept les colonnes qu'une acceptation écrit (`preaccounting\PurchaseLib::getPropertiesAccept()`)
	 */
	public static function distribute(Line $eLineFee, array $input, \Collection $cLineAccepted, array $propertiesAccept): void {

		$fw = new \FailWatch();

		$accountsProposed = [];

		foreach($cLineAccepted as $id => $eLineAccepted) {
			$accountsProposed[$id] = $eLineAccepted['accountNumber'];
		}

		$cLineAsset = self::getAssets($eLineFee, $accountsProposed);

		$amounts = $input['amount'] ?? [];

		$indexesPosted = is_array($amounts) ? array_map(strval(...), array_keys($amounts)) : [];
		$indexesExpected = array_merge(array_map(strval(...), $cLineAsset->getIds()), [LineShare::CHARGE]);

		sort($indexesPosted);
		sort($indexesExpected);

		if(
			self::acceptDistribute($eLineFee, $accountsProposed) === FALSE or
			$cLineAsset->empty() or
			$indexesPosted !== $indexesExpected
		) {
			\Fail::log('preaccounting\Purchase::goodsChanged');
		}

		$fw->validate();

		// La charge se construit comme une part, sur un élément jamais écrit : même borne, même message
		$eLineShareCharge = new LineShare(['line' => $eLineFee, 'lineAsset' => new Line()]);
		$eLineShareCharge->buildIndex(['amount'], $input, LineShare::CHARGE);

		$cLineShare = new \Collection();

		foreach($cLineAsset as $eLineAsset) {

			$eLineShare = new LineShare(['line' => $eLineFee, 'lineAsset' => $eLineAsset]);
			$eLineShare->buildIndex(['amount'], $input, $eLineAsset['id']);

			$cLineShare[] = $eLineShare;

		}

		$fw->validate();

		$sum = round($eLineShareCharge['amount'] + array_sum($cLineShare->getColumn('amount')), 2);

		new LineShare(['line' => $eLineFee])->build(['amount'], ['amount' => $sum], new \PropertyList(self::SUM));

		$fw->validate();

		$cLineShareWritten = $cLineShare->find(fn(LineShare $eLineShare) => $eLineShare['amount'] !== 0.0);

		$lineIdsWritten = array_merge([$eLineFee['id']], $cLineShareWritten->getColumnCollection('lineAsset')->getIds());

		$cLineAcceptedWritten = $cLineAccepted->find(fn(Line $eLineAccepted) => in_array($eLineAccepted['id'], $lineIdsWritten, TRUE));

		// Le rollback explicite, comme `PurchaseLib::chooseSet()` : la page intercepte l'Action avant le
		// gestionnaire de route qui défait tout
		LineShare::model()->beginTransaction();

		try {

			// Les comptes avant les parts : accepter un bien seulement proposé ne défait aucune part
			// (`synchronizeAccount()`), et la ligne de frais qui reçoit son compte n'en a encore aucune
			foreach($cLineAcceptedWritten as $eLineAccepted) {

				LineLib::update($eLineAccepted, $propertiesAccept);

				$fw->validate();

			}

			self::deleteByLines(new \Collection([$eLineFee['id'] => $eLineFee]));

			foreach($cLineShareWritten as $eLineShare) {
				self::create($eLineShare);
			}

		} catch(\Throwable $e) {

			LineShare::model()->rollBack();

			throw $e;

		}

		LineShare::model()->commit();

	}

	/**
	 * « Ne plus répartir » : la ligne de frais retrouve sa proposition de charge, entière (I4e). Ses parts
	 * partent avant son compte, qu'une ligne répartie peut ne pas avoir posé.
	 */
	public static function resetByLine(Line $eLineFee): void {

		LineShare::model()->beginTransaction();

		try {

			self::deleteByLines(new \Collection([$eLineFee['id'] => $eLineFee]));

			LineLib::removeAccountNumber($eLineFee);

		} catch(\Throwable $e) {

			LineShare::model()->rollBack();

			throw $e;

		}

		LineShare::model()->commit();

	}

	/**
	 * Des biens qui ne le sont plus, ou plus sous le même compte : chaque ligne de frais qui leur donnait une
	 * part retrouve sa proposition de charge, entière, y compris ce qu'elle donnait à d'autres biens (I4e).
	 */
	public static function resetByAsset(\Collection $cLineAsset): void {

		if($cLineAsset->empty()) {
			return;
		}

		$lineFeeIds = LineShare::model()
			->select('line')
			->whereLineAsset('IN', $cLineAsset)
			->getCollection()
			->getColumnCollection('line')
			->getIds();

		foreach(array_unique($lineFeeIds) as $lineFeeId) {
			self::resetByLine(new Line(['id' => $lineFeeId]));
		}

	}

	private static function deleteByLines(\Collection $cLine): void {

		$cLineShare = LineShare::model()
			->select('id')
			->whereLine('IN', $cLine)
			->getCollection();

		foreach($cLineShare as $eLineShare) {
			self::delete($eLineShare);
		}

	}

	/**
	 * Les parts que le compte écrit sur des lignes défait, appelé par chaque écrivain de `Line.accountNumber`
	 * avant d'écrire, dans sa transaction, pour lire le compte d'avant (I4e). Une ligne de bien change quand
	 * son compte passe à un autre, ou sort des immobilisations : accepter la proposition d'un bien (rien,
	 * puis 2154) ne change rien, une part se posant sur un bien seulement proposé. Une ligne de frais
	 * change quand son compte passe à un autre ou devient une immobilisation : ses parts partent, et son
	 * nouveau compte reçoit tout.
	 *
	 * @param ?string $accountNumber le compte qui va s'écrire sur toutes les lignes, NULL pour un retrait
	 */
	public static function synchronizeAccount(\Collection $cLine, ?string $accountNumber): void {

		$ids = $cLine->getIds();

		$cLineShare = LineShare::model()
			->select(['line', 'lineAsset'])
			->or(
				fn() => $this->whereLine('IN', $ids),
				fn() => $this->whereLineAsset('IN', $ids)
			)
			->getCollection();

		if($cLineShare->empty()) {
			return;
		}

		$lineFeeIds = array_unique($cLineShare->getColumnCollection('line')->getIds());
		$lineAssetIds = array_unique($cLineShare->getColumnCollection('lineAsset')->getIds());

		$cLineBefore = Line::model()
			->select(['id', 'accountNumber'])
			->whereId('IN', array_intersect($ids, array_merge($lineFeeIds, $lineAssetIds)))
			->getCollection(index: 'id');

		$cLineFeeChanged = new \Collection();
		$cLineAssetChanged = new \Collection();

		foreach($cLineBefore as $id => $eLineBefore) {

			$accountNumberBefore = $eLineBefore['accountNumber'];

			if($accountNumberBefore === $accountNumber) {
				continue;
			}

			if(
				in_array($id, $lineFeeIds) and
				($accountNumberBefore !== NULL or self::isAsset($accountNumber))
			) {
				$cLineFeeChanged[$id] = $eLineBefore;
			}

			if(
				in_array($id, $lineAssetIds) and
				($accountNumberBefore !== NULL or self::isAsset($accountNumber) === FALSE)
			) {
				$cLineAssetChanged[$id] = $eLineBefore;
			}

		}

		if($cLineFeeChanged->notEmpty()) {
			self::deleteByLines($cLineFeeChanged);
		}

		self::resetByAsset($cLineAssetChanged);

	}

	/**
	 * À la réinitialisation de la comptabilité (`LineLib::removeAccountNumbers()`), avant l'écriture de
	 * masse qui ne laisserait plus voir ce qu'elle vide : une part dont l'une des deux lignes perd son
	 * compte posé, ou son compte proposé quand aucun n'est posé, ne tient plus, le plan qui faisait de
	 * l'une un bien et de l'autre une charge étant effacé. Une ligne que la réinitialisation ne touche
	 * pas garde ses parts. Le critère est celui des deux écritures de masse, appliqué aux seules lignes
	 * qui portent une part.
	 */
	public static function deleteByReset(array $classesKept): void {

		$cLineShare = LineShare::model()
			->select(['id', 'line', 'lineAsset'])
			->getCollection();

		if($cLineShare->empty()) {
			return;
		}

		$lineIds = array_unique(array_merge(
			$cLineShare->getColumnCollection('line')->getIds(),
			$cLineShare->getColumnCollection('lineAsset')->getIds()
		));

		$cLineEmptied = Line::model()
			->select(['id', 'accountNumber', 'proposedAccountNumber'])
			->whereId('IN', $lineIds)
			->getCollection(index: 'id')
			->find(fn(Line $eLine) => (
				$eLine['accountNumber'] !== NULL ?
					in_array($eLine['accountNumber'], $classesKept) === FALSE :
					($eLine['proposedAccountNumber'] !== NULL and in_array($eLine['proposedAccountNumber'], $classesKept) === FALSE)
			));

		foreach($cLineShare as $eLineShare) {

			if(
				$cLineEmptied->offsetExists($eLineShare['line']['id']) or
				$cLineEmptied->offsetExists($eLineShare['lineAsset']['id'])
			) {
				self::delete($eLineShare);
			}

		}

	}

}
?>
