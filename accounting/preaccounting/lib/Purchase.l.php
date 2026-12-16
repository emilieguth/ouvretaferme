<?php
namespace preaccounting;

/**
 * Ce qu'une ligne d'achat à régler vaut pour l'écran : dans quel état elle est, et ce que l'accepter
 * écrit.
 *
 * L'état vit ici et non dans l'Ui parce que deux choses le lisent : la marque qui l'affiche et le
 * geste de masse qui décide ce qu'il embarque. Séparés, ils ont divergé.
 */
Class PurchaseLib {

	/** Le compte est posé, il n'y a plus rien à décider. */
	const SETTLED = 'settled';
	/** Accepter en masse est légitime : la nature de l'article est sûre et donne un compte ouvert. */
	const PROPOSED = 'proposed';
	/**
	 * Aucun compte ne s'impose : la structure est hors de la bêta des natures, ou des comptes sont à
	 * cliquer, ou seulement le champ pour un article que les modèles n'ont pas classé.
	 */
	const TO_CHOOSE = 'to-choose';

	/** ⚠️ Les deux dernières sont posées, jamais construites depuis le POST, comme la nature de `getPropertiesAccept()`. */
	const PROPERTIES_ACCEPT = ['accountNumber', 'proposedAccountNumber', 'proposedAccountOrigin'];

	/** Un rang de frais sans part : ses biens se cliquent. */
	const SHARE_NONE = 'none';
	/** Toutes ses parts sur un seul bien, rien en charge : « Comptée avec ». */
	const SHARE_GOOD = 'good';
	/** Toute autre répartition : le tableau des parts. */
	const SHARE_TABLE = 'table';

	/** La place d'un rang à l'écran, que le geste poste : seul, dans un groupe, ou sous « Déjà retenus ». */
	const PLACE_ALONE = 'alone';
	const PLACE_SET = 'set';
	const PLACE_FOLD = 'fold';

	/**
	 * Sous les natures, accepter retient aussi la nature : une ligne retenue sans elle ne se mesurerait
	 * plus (R20), et c'est elle que la structure apprend (R16).
	 */
	public static function getPropertiesAccept(\structure\Structure $eStructure): array {

		if(\company\CompanySetting::isNatureActive($eStructure)) {
			return array_merge(self::PROPERTIES_ACCEPT, ['dictionaryNature']);
		}

		return self::PROPERTIES_ACCEPT;

	}

	/**
	 * Le mois de l'écran des factures reçues et de ses gestes, pris dans l'exercice dont la page vérifie qu'il s'écrit : une date
	 * postée hors de lui atteindrait les lignes d'un exercice clos dont les règlements ne sont pas encore
	 * importés.
	 *
	 * @return `[premier jour, dernier jour]`, ou NULL quand le mois sort de l'exercice
	 */
	public static function getMonthInFinancialYear(\financialYear\FinancialYear $eFinancialYear, ?string $from): ?array {

		// Sans `determineFromTo()`, qui permute une date postée après la fin de l'exercice avec cette fin et la
		// ramène ainsi dedans
		$month = mb_substr($from ?? $eFinancialYear['startDate'], 0, 7);

		// La liste des mois de l'exercice suffit à valider : elle ne contient que des `AAAA-MM`. Le mois se
		// ramène à son premier jour, sans quoi `?from=2026-09-15` lirait et importerait du 15 au 14.
		if(in_array($month, PreaccountingLib::extractMonths($eFinancialYear['startDate'], $eFinancialYear['endDate']), TRUE) === FALSE) {
			return NULL;
		}

		$from = $month.'-01';

		return [$from, date('Y-m-d', strtotime($from.' + 1 MONTH - 1 DAY'))];

	}

	public static function getState(\invoicing\Line $eLine): string {

		if($eLine['accountNumber'] !== NULL) {
			return self::SETTLED;
		}

		// Hors de la bêta des natures, aucune ligne ne porte de proposition : elles se choisissent toutes
		$proposal = $eLine['proposal'];

		if($proposal === NULL) {
			return self::TO_CHOOSE;
		}

		// Une ligne qui n'a pas de compte d'office se choisit, et ce qu'elle a à cliquer ne s'accepte pas
		// en masse
		return ($proposal['accountNumber'] === '') ? self::TO_CHOOSE : self::PROPOSED;

	}

	/** L'état du rang, son montant et les comptes qu'il propose seul, posés pour l'écran de la bêta. */
	public static function applyState(\invoicing\Line $eLine): void {

		$eLine['state'] = self::getState($eLine);
		$eLine['amount'] = self::getAmount($eLine);
		$eLine['choice'] = self::getChoice($eLine);

	}

	/**
	 * Les comptes que le rang propose quand il est seul : sa proposition, ou sur la ligne d'un groupe celle
	 * que son propre montant lui donne. C'est ce que montre une ligne sortie du groupe.
	 *
	 * @return ?array{accountNumber: string, accountNumbers: string[], asset: bool}
	 */
	private static function getChoice(\invoicing\Line $eLine): ?array {

		$proposal = $eLine['proposal'];

		if($proposal === NULL) {
			return NULL;
		}

		if($proposal['set'] !== NULL) {
			return $proposal['alone'];
		}

		return [
			'accountNumber' => $proposal['accountNumber'],
			'accountNumbers' => $proposal['accountNumbers'],
			'asset' => $proposal['asset'],
		];

	}

	/**
	 * Les rangs de l'écran répartis dans ses deux blocs : ce qui reste à paramétrer, dans l'ordre des
	 * factures, et ce qui est retenu.
	 *
	 * Les lignes d'un même groupe (`set`, une facture et une nature) se suivent à la place de la première
	 * d'entre elles, sous une tête qui porte leur total et les comptes qui se cliquent une fois pour toutes.
	 * Un rang hors groupe occupe seul sa place.
	 *
	 * @return array{decide: array<array{set: ?array, cLine: \Collection}>, decideCount: int, acceptable: int, settled: \Collection}
	 */
	public static function getBlocks(\Collection $cItemMissing): array {

		// Avant le décompte : une ligne de frais qui porte ses biens ne compte pas parmi les propositions
		// que le bouton accepte (`getAcceptable()`)
		self::applyShares($cItemMissing);

		$places = [];
		$decideCount = 0;
		$cLineSettled = new \Collection();

		foreach($cItemMissing as $key => $eLine) {

			self::applyState($eLine);

			if($eLine['state'] === self::SETTLED) {
				$cLineSettled[$key] = $eLine;
				continue;
			}

			$decideCount++;

			$set = ($eLine['proposal'] === NULL) ? NULL : $eLine['proposal']['set'];
			$place = $set ?? 'row-'.$key;

			$places[$place] ??= [
				'set' => ($set === NULL) ? NULL : self::getSetHead($eLine),
				'cLine' => new \Collection(),
			];

			$places[$place]['cLine'][$key] = $eLine;

			if($set !== NULL) {
				$places[$place]['set']['number']++;
			}

		}

		// La suite se lit sur la facture d'une place à l'autre : seule la tête d'un groupe l'interrompt,
		// parce qu'elle s'intercale entre deux rangs
		$invoicingsPrevious = NULL;

		foreach($places as ['set' => $set, 'cLine' => $cLinePlace]) {

			if($set !== NULL) {
				$invoicingsPrevious = NULL;
			}

			$invoicingsPrevious = self::applyFollowup($cLinePlace, $invoicingsPrevious);

		}

		self::applyFollowup($cLineSettled);

		return [
			'decide' => array_values($places),
			'decideCount' => $decideCount,
			'acceptable' => self::getAcceptable($cItemMissing)->count(),
			'settled' => $cLineSettled,
		];

	}

	/**
	 * La tête d'un groupe, prise sur l'une de ses lignes : toutes portent la proposition du groupe.
	 *
	 * @param $amount le total des lignes que la tête réunit, quand ce ne sont pas toutes celles du groupe
	 */
	public static function getSetHead(\invoicing\Line $eItemMissing, ?float $amount = NULL, int $number = 0, ?string $accountNumber = NULL): array {

		return [
			'key' => $eItemMissing['proposal']['set'],
			'amount' => $amount ?? $eItemMissing['proposal']['setAmount'],
			'number' => $number,
			'accountNumbers' => $eItemMissing['proposal']['accountNumbers'],
			'asset' => $eItemMissing['proposal']['asset'],
			'accountNumber' => $accountNumber,
		];

	}

	/**
	 * Un rang qui suit un rang des mêmes factures ne répète ni le fournisseur ni les factures en colonne :
	 * le premier rang les porte une fois. Sur les identifiants des factures et non sur ce qui s'affiche, deux
	 * factures homonymes ne formant pas une suite.
	 *
	 * @param $invoicingsPrevious les factures du rang qui précède la collection, quand la suite la traverse
	 * @return les factures du dernier rang, pour la collection suivante
	 */
	private static function applyFollowup(\Collection $cLine, ?string $invoicingsPrevious = NULL): ?string {

		foreach($cLine as $eLine) {

			$invoicings = implode(',', $eLine['cInvoicing']->getIds());

			$eLine['followup'] = ($invoicings === $invoicingsPrevious);

			$invoicingsPrevious = $invoicings;

		}

		return $invoicingsPrevious;

	}

	/**
	 * La répartition de chaque rang de frais (Q2 A, I4), posée en `share` sur le rang, NULL sur tout autre
	 * rang. Un rang de frais est la ligne seule d'une livraison ou d'une installation
	 * (`\company\NatureLib::ASSET_COSTS`), que `LineShareLib::acceptDistribute()` laisse répartir, et
	 * dont la facture porte au moins un bien. Ses biens se lisent sur les lignes de sa facture que la liste
	 * a déjà en mémoire, par la règle de `LineShareLib::isAssetOf()` qui juge aussi le geste.
	 *
	 * La forme se déduit des parts écrites, rien ne la stocke : aucune part, les biens à cliquer ; toutes
	 * sur un seul bien, sans rien en charge, « Comptée avec » ; sinon, le tableau.
	 */
	public static function applyShares(\Collection $cItemMissing): void {

		$rowsByLine = self::getRowsByLine($cItemMissing);

		foreach($cItemMissing as $eItemMissing) {
			$eItemMissing['share'] = self::getShare($eItemMissing, $rowsByLine);
		}

	}

	/** @return array<int, \invoicing\Line> le rang de chaque ligne de la liste, par id de ligne */
	private static function getRowsByLine(\Collection $cItemMissing): array {

		$rowsByLine = [];

		foreach($cItemMissing as $eItemMissing) {
			foreach($eItemMissing['cLineCouple'] as $eLine) {
				$rowsByLine[$eLine['id']] = $eItemMissing;
			}
		}

		return $rowsByLine;

	}

	/**
	 * @param array<int, \invoicing\Line> $rowsByLine le rang de chaque ligne de la liste, par id de ligne
	 * @return ?array{mode: string, goods: array, good: ?array, cLineAsset: \Collection, accounts: array<int, string>, amounts: array<int, float>, charge: float, total: float, accountNumber: string}
	 */
	private static function getShare(\invoicing\Line $eItemMissing, array $rowsByLine): ?array {

		if(
			$eItemMissing['proposal'] === NULL or
			in_array($eItemMissing['proposal']['nature'], \company\NatureLib::ASSET_COSTS, TRUE) === FALSE or
			$eItemMissing['cLineCouple']->count() !== 1
		) {
			return NULL;
		}

		$eLineFee = $eItemMissing['cLineCouple']->first();

		$accountsProposed = self::getAccountsProposed($eLineFee['invoicing'], $rowsByLine);

		if(\invoicing\LineShareLib::acceptDistribute($eLineFee, $accountsProposed) === FALSE) {
			return NULL;
		}

		$cLineAsset = $eLineFee['invoicing']['cLine']->find(fn(\invoicing\Line $eLine) => \invoicing\LineShareLib::isAssetOf($eLineFee, $eLine, $accountsProposed));

		if($cLineAsset->empty()) {
			return NULL;
		}

		$accounts = [];
		$amounts = [];

		foreach($cLineAsset as $id => $eLineAsset) {
			$accounts[$id] = $eLineAsset['accountNumber'] ?? $accountsProposed[$id];
			$amounts[$id] = 0.0;
		}

		foreach($eLineFee['cLineShare'] as $eLineShare) {
			$amounts[$eLineShare['lineAsset']['id']] = $eLineShare['amount'];
		}

		$total = (float)$eLineFee['netPriceExcludingVat'];
		$charge = round($total - array_sum($amounts), 2);

		$goods = self::getGoods($cLineAsset, $accounts, $rowsByLine);
		$good = self::getShareGood($goods, $amounts, $charge);

		// Le mode se lit sur les montants, seuls gardés en base. Sous le seul bien d'une facture, un tableau à
		// tout sur le bien et rien en charge ne se distingue pas d'un clic sur le bien : l'ouvrir n'écrit
		// donc rien, et seule une part changée l'enregistre (`PurchaseUi::getShare()`)
		if($eLineFee['cLineShare']->empty()) {
			$mode = self::SHARE_NONE;
		} else if($good !== NULL) {
			$mode = self::SHARE_GOOD;
		} else {
			$mode = self::SHARE_TABLE;
		}

		return [
			'mode' => $mode,
			'goods' => $goods,
			// Le bien que « Comptée avec » nomme
			'good' => $good,
			'cLineAsset' => $cLineAsset,
			'accounts' => $accounts,
			'amounts' => $amounts,
			'charge' => $charge,
			'total' => $total,
			'accountNumber' => $eLineFee['accountNumber'] ?? $accountsProposed[$eLineFee['id']],
		];

	}

	/**
	 * Le compte que l'étape des comptes propose aux lignes sans compte posé de la facture, par id de ligne :
	 * celui qu'« Accepter » écrirait sur leur rang.
	 *
	 * @param array<int, \invoicing\Line> $rowsByLine
	 * @return array<int, string>
	 */
	private static function getAccountsProposed(\invoicing\Invoicing $eInvoicing, array $rowsByLine): array {

		$accountsProposed = [];

		foreach($eInvoicing['cLine'] as $eLine) {

			$eItemMissing = $rowsByLine[$eLine['id']] ?? NULL;

			if(
				$eLine['accountNumber'] === NULL and
				$eItemMissing !== NULL and
				self::hasProposedAccount($eItemMissing)
			) {
				$accountsProposed[$eLine['id']] = self::getAccountNumberProposed($eItemMissing);
			}

		}

		return $accountsProposed;

	}

	/**
	 * Les biens d'une facture, un bouton chacun : une ligne, ou les lignes qu'un groupe « un seul équipement »
	 * réunit sous un même compte et une même nature, comme l'écriture les réunira
	 * (`RatioTransactionLib::getAssets()`). Un bien se nomme par sa première ligne.
	 *
	 * @param array<int, string> $accounts le compte de chaque bien, posé ou proposé
	 * @return array<int, array{lines: int[], name: string}> par id de la première ligne
	 */
	private static function getGoods(\Collection $cLineAsset, array $accounts, array $rowsByLine): array {

		$linesBySet = [];

		foreach($cLineAsset as $id => $eLineAsset) {

			$nature = ($eLineAsset['accountNumber'] === NULL) ? $rowsByLine[$id]['proposal']['nature'] : $eLineAsset['dictionaryNature'];

			if($nature !== NULL and array_key_exists($nature, \company\NatureLib::ASSET_ACCOUNTS)) {
				$linesBySet[$accounts[$id].'|'.$nature][] = $eLineAsset;
			} else {
				$linesBySet[$accounts[$id].'|'.$id] = [$eLineAsset];
			}

		}

		$goods = [];

		foreach($linesBySet as $lines) {

			$linesGoods = \company\NatureLib::isOneAsset($lines) ? [$lines] : array_map(fn(\invoicing\Line $eLine) => [$eLine], $lines);

			foreach($linesGoods as $linesGood) {

				$goods[$linesGood[0]['id']] = [
					'lines' => array_map(fn(\invoicing\Line $eLine) => $eLine['id'], $linesGood),
					'name' => $linesGood[0]['name'],
				];

			}

		}

		return $goods;

	}

	/**
	 * Le bien que toutes les parts rejoignent, sans rien en charge, ou NULL.
	 *
	 * @param array<int, float> $amounts la part de chaque ligne de bien
	 */
	private static function getShareGood(array $goods, array $amounts, float $charge): ?array {

		$linesShared = array_keys(array_filter($amounts, fn(float $amount) => $amount !== 0.0));

		if($linesShared === [] or $charge !== 0.0) {
			return NULL;
		}

		foreach($goods as $good) {

			if(array_diff($linesShared, $good['lines']) === []) {
				return $good;
			}

		}

		return NULL;

	}

	/**
	 * Le geste de répartition d'un rang de frais (`doShareLine`), qui ne dit que son intention ou les
	 * montants saisis : un bien cliqué y prend tout, « Répartir entre les biens » propose le prorata, une
	 * part en charge saisie recalcule les biens au prorata de ce qu'elle laisse (I4b), et la répartition
	 * défaite rend la ligne à sa charge. Le prorata ne vit que dans `LineShareLib::getProposal()`. Une part
	 * de bien saisie ne recalcule rien.
	 *
	 * Les lignes seulement proposées que la répartition accepte se préparent comme une acceptation, depuis
	 * leur rang de la liste relue, jamais depuis le POST (CL-I4-08).
	 */
	public static function shareLine(\structure\Structure $eStructure, \Collection $cItemMissing, \invoicing\Line $eItemMissing, array $input): void {

		$fw = new \FailWatch();

		if($eItemMissing->empty() or $eItemMissing['share'] === NULL) {
			\Fail::log('preaccounting\Purchase::goodsChanged');
		}

		$fw->validate();

		$share = $eItemMissing['share'];

		$eLineFee = $eItemMissing['cLineCouple']->first();
		$cLineAsset = $share['cLineAsset'];

		// « Détacher » et « Ne plus répartir » : la ligne retrouve sa proposition de charge, entière (I4e). Sans
		// part, il n'y a rien à détacher, et le compte posé à la main sur la ligne n'est pas à effacer
		if(($input['unshare'] ?? NULL) === '1') {

			if($share['mode'] === self::SHARE_NONE) {
				\Fail::log('preaccounting\Purchase::goodsChanged');
			}

			$fw->validate();

			\invoicing\LineShareLib::resetByLine($eLineFee);
			return;

		}

		$good = $input['good'] ?? NULL;

		if($good !== NULL) {

			if(array_key_exists((int)$good, $share['goods']) === FALSE) {
				\Fail::log('preaccounting\Purchase::goodsChanged');
			}

			$fw->validate();

			$lines = $share['goods'][(int)$good]['lines'];

			$amounts = array_map(fn() => 0.0, $share['amounts']);
			$amounts = \invoicing\LineShareLib::getProposal($eLineFee, $cLineAsset->find(fn(\invoicing\Line $eLine) => in_array($eLine['id'], $lines, TRUE))) + $amounts;

		} else if(($input['split'] ?? NULL) === '1') {

			$amounts = \invoicing\LineShareLib::getProposal($eLineFee, $cLineAsset);

		} else {

			$amounts = is_array($input['amount'] ?? NULL) ? $input['amount'] : [];

			// La part en charge commande : les biens se recalculent sur ce qu'elle laisse, et elle-même passe
			// telle que saisie, pour que son refus tombe sous son champ
			if(($input['origin'] ?? NULL) === \invoicing\LineShare::CHARGE) {
				$amounts = [\invoicing\LineShare::CHARGE => $amounts[\invoicing\LineShare::CHARGE] ?? NULL] + \invoicing\LineShareLib::getProposal($eLineFee, $cLineAsset, (float)($amounts[\invoicing\LineShare::CHARGE] ?? 0.0));
			}

		}

		$rowsByLine = self::getRowsByLine($cItemMissing);
		$lineIds = array_merge([$eLineFee['id']], $cLineAsset->getIds());

		$cLineAccepted = new \Collection();

		foreach(self::getAccountsProposed($eLineFee['invoicing'], $rowsByLine) as $id => $accountNumber) {

			if(in_array($id, $lineIds, TRUE) === FALSE) {
				continue;
			}

			$eLineAccepted = clone $eLineFee['invoicing']['cLine'][$id];
			$eLineAccepted->build(['accountNumber'], ['accountNumber' => $accountNumber]);

			self::applyAcceptedProposal($eStructure, $eLineAccepted, $rowsByLine[$id]);

			$cLineAccepted[$id] = $eLineAccepted;

		}

		$fw->validate();

		\invoicing\LineShareLib::distribute($eLineFee, ['amount' => $amounts], $cLineAccepted, self::getPropertiesAccept($eStructure));

	}

	/**
	 * La place de chaque rang de la facture, telle que l'écran la montre et la poste (`place[<id du rang>]`,
	 * `Preaccounting.setPurchasePlaces()`) : la réponse repeint chaque rang là où il est. La base ne la dit
	 * pas, un rang accepté par un geste précédent restant à sa place jusqu'au rechargement alors qu'une
	 * relecture le rangerait sous « Déjà retenus ». Un rang de la facture sans place connue dit un écran
	 * périmé.
	 *
	 * @return array<int, array{inSet: bool, isFold: bool}>
	 */
	public static function getPlacesPosted(\Collection $cItemMissingInvoicing, array $input): array {

		$posted = $input['place'] ?? [];

		$places = [];

		$fw = new \FailWatch();

		foreach($cItemMissingInvoicing as $eItemMissing) {

			$place = match(is_array($posted) ? ($posted[$eItemMissing['id']] ?? NULL) : NULL) {
				self::PLACE_ALONE => ['inSet' => FALSE, 'isFold' => FALSE],
				self::PLACE_SET => ['inSet' => TRUE, 'isFold' => FALSE],
				self::PLACE_FOLD => ['inSet' => FALSE, 'isFold' => TRUE],
				default => NULL,
			};

			if($place === NULL) {
				\Fail::log('preaccounting\Purchase::goodsChanged');
				break;
			}

			$places[$eItemMissing['id']] = $place;

		}

		$fw->validate();

		return $places;

	}

	/**
	 * Les places après le geste : un rang de « Déjà retenus » qui a perdu son compte, une ligne de frais
	 * détachée, reste dans le pli jusqu'au rechargement mais y prend la forme d'un rang seul, le pli ne
	 * sachant montrer qu'un compte retenu.
	 *
	 * Un rang relu sans place est un rang que le geste a fait naître : la ligne réglée d'un couple dont
	 * l'autre ligne reste à décider se dédouble en deux rangs (`ResumeLib::getMissingAccounts()`), que
	 * l'écran n'a jamais montrés. Rien ne dit où les repeindre, et la réponse recharge l'écran (NULL).
	 *
	 * @return ?array<int, array{inSet: bool, isFold: bool}>
	 */
	public static function getPlacesWritten(array $places, \Collection $cItemMissingInvoicing): ?array {

		$placesWritten = [];

		foreach($cItemMissingInvoicing as $eItemMissing) {

			if(array_key_exists($eItemMissing['id'], $places) === FALSE) {
				return NULL;
			}

			['inSet' => $inSet, 'isFold' => $isFold] = $places[$eItemMissing['id']];

			$placesWritten[$eItemMissing['id']] = [
				'inSet' => $inSet,
				'isFold' => ($isFold and $eItemMissing['state'] === self::SETTLED),
			];

		}

		return $placesWritten;

	}

	/**
	 * Les rangs qui portent une ligne de la facture : une répartition change la ligne de frais, et ses
	 * biens quand elle accepte leur proposition (CL-I4-08).
	 */
	public static function getRowsByInvoicing(\Collection $cItemMissing, \invoicing\Invoicing $eInvoicing): \Collection {

		return $cItemMissing->find(fn(\invoicing\Line $eItemMissing) => $eItemMissing['cLineCouple']->find(fn(\invoicing\Line $eLine) => $eLine['invoicing']->is($eInvoicing))->notEmpty());

	}

	/**
	 * Les factures reçues que portent des rangs : un compte posé sur un rang s'écrit sur tout son couple,
	 * qui peut traverser plusieurs factures du mois.
	 */
	public static function getInvoicingsByRows(\Collection $cItemMissing): \Collection {

		$cInvoicing = new \Collection();

		foreach($cItemMissing as $eItemMissing) {
			foreach($eItemMissing['cLineCouple'] as $eLine) {
				$cInvoicing[$eLine['invoicing']['id']] = $eLine['invoicing'];
			}
		}

		return $cInvoicing;

	}

	/**
	 * Les opérations de l'import du mois qu'écrivent des factures reçues : les factures elles-mêmes à
	 * l'engagement, leurs règlements sinon. Ce sont celles dont un compte posé ou une répartition change
	 * les écritures.
	 */
	public static function getMonthOperationsByInvoicing(\Collection $cDocument, \Collection $cOperation, \Collection $cInvoicing): \Collection {

		$invoicings = $cInvoicing->getIds();

		return $cDocument->find(fn(\Element $eDocument) => $eDocument instanceof \invoicing\Invoicing and in_array($eDocument['id'], $invoicings, TRUE))
			->mergeCollection($cOperation->find(fn(\Element $eOperation) => (
				$eOperation instanceof \payment\Payment and
				$eOperation['source'] === \payment\Payment::INVOICING and
				in_array($eOperation['invoicing']['id'], $invoicings, TRUE)
			)));

	}

	/**
	 * Ce que l'import du mois écrira, à l'étape qui le montre : à l'engagement, les factures reçues du mois,
	 * bornées à l'exercice comme dans `ImportLib::do()`, puis les règlements, chacun avec ce que l'import
	 * laissera de côté, décidé par le même code que `doImport`.
	 *
	 * @return array{0: \Collection, 1: \Collection} les factures, puis les règlements
	 */
	public static function getMonthOperations(\structure\Structure $eStructure, string $from, string $to): array {

		$eFinancialYear = $eStructure['eFinancialYear'];

		if($eFinancialYear->isAccrualEnabled()) {
			$cDocument = ResumeLib::getDocuments(
				$eStructure, 'invoicing',
				max($from, $eFinancialYear['startDate']), min($to, $eFinancialYear['endDate']),
				\invoicing\Invoicing::IN
			);
		} else {
			$cDocument = new \Collection();
		}

		$cOperation = ResumeLib::getMonthPayments(
			$eStructure, 'invoicing', $cDocument, $from, $to,
			\invoicing\Invoicing::IN
		);

		ImportLib::applyIgnoredReasons($cDocument);
		ImportLib::applyIgnoredReasons($cOperation, $cDocument);

		return [$cDocument, $cOperation];

	}

	/**
	 * Les rangs du mois tels que l'écran les montre, lignes réglées comprises : un geste se relit sur la
	 * même liste que celle qui l'a affiché, donc sur la même découpe des couples.
	 */
	public static function getRowsByMonth(\structure\Structure $eStructure, string $from, string $to): \Collection {

		return ResumeLib::getMissingAccounts(
			$eStructure, 'invoicing', $from, $to,
			\invoicing\Invoicing::IN,
			withSettled: TRUE
		);

	}

	/**
	 * Le rang de l'écran qui porte la ligne, retrouvé sur la liste relue : un geste agit sur ce que
	 * l'écran montre, et un rang dédoublé par ligne se retrouve par la sienne.
	 */
	public static function getRow(\Collection $cItemMissing, \invoicing\Line $eLine): \invoicing\Line {

		$key = ResumeLib::getCoupleKey($eLine);

		return $cItemMissing->find(fn($eItemMissing) => $eItemMissing['cLineCouple']->offsetExists($key), limit: 1, default: fn() => new \invoicing\Line());

	}

	/**
	 * Les biens du mois à immobiliser : les écritures d'immobilisation sans fiche (`OperationLib::getWithoutAssetByMonth()`)
	 * qu'une facture reçue a écrites, chacune avec sa facture (`eInvoicing`), le nom du bien (`assetName`) et son
	 * montant signé (`assetAmount`).
	 *
	 * La facture se retrouve par l'empreinte de la pièce : à l'engagement, celle de la facture ; en trésorerie, celle du
	 * règlement, qui vit dans la base commune et ne se joint donc pas à l'écriture. Une écriture qu'aucune facture reçue
	 * n'a écrite, une saisie à la main par exemple, n'y entre pas : le journal filtré la propose déjà.
	 *
	 * Trois écritures restent dehors, faute de geste juste à proposer :
	 * - celles d'un exercice fermé à l'écriture, où ni fiche ni rattachement ne se font depuis cet écran ;
	 * - celles d'une pièce qui porte une reprise d'acompte (CL-I1-08) : la reprise débite le compte du bien d'une part du
	 *   prix sur une ligne à part, ventilée par compte et non par bien, donc l'écriture du bien ne porte pas son prix entier
	 *   et la ligne de reprise passerait pour un bien de plus. La fiche se fait à la main ;
	 * - un avoir qu'aucune fiche du même compte ne peut recevoir : il ne fait pas naître de fiche
	 *   (`Operation::acceptCreateAsset()`), et le rattachement qui baisse la valeur est refusé à une fiche déjà
	 *   amortie, dépréciée ou sortie (`Asset::acceptAttach()`). Ce sont les fiches que le panneau de rattachement propose.
	 */
	public static function getAssetsByMonth(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $from, string $to): \Collection {

		if($eFinancialYear->acceptAccountingWrite() === FALSE) {
			return new \Collection();
		}

		$cOperation = \journal\OperationLib::getWithoutAssetByMonth($eFinancialYear, $from, $to);

		if($cOperation->empty()) {
			return $cOperation;
		}

		$hashes = array_values(array_unique($cOperation->getColumn('hash')));

		$cInvoicing = \invoicing\Invoicing::model()
			->select(['id', 'number', 'profile', 'visible', 'accountingHash'])
			->whereDirection(\invoicing\Invoicing::IN)
			->whereAccountingHash('IN', $hashes)
			->getCollection(index: 'accountingHash');

		$invoicingByPayment = \payment\Payment::model()
			->select(['accountingHash', 'invoicing'])
			->whereStructure($eStructure)
			->whereSource(\payment\Payment::INVOICING)
			->whereAccountingHash('IN', $hashes)
			->getCollection()
			->makeArray(function($ePayment, &$key) {
				$key = $ePayment['accountingHash'];
				return $ePayment['invoicing']['id'];
			});

		// Sans règlement à relire, aucune requête : un IN vide ne filtrerait rien
		if($invoicingByPayment === []) {
			$cInvoicingPaid = new \Collection();
		} else {
			$cInvoicingPaid = \invoicing\Invoicing::model()
				->select(['id', 'number', 'profile', 'visible'])
				->whereDirection(\invoicing\Invoicing::IN)
				->whereId('IN', array_values($invoicingByPayment))
				->getCollection(index: 'id');
		}

		$attachable = [];

		$cOperation = $cOperation->find(function(\journal\Operation $eOperation) use ($cInvoicing, $invoicingByPayment, $cInvoicingPaid, &$attachable) {

			if($cInvoicing->offsetExists($eOperation['hash'])) {
				$eInvoicing = $cInvoicing[$eOperation['hash']];
			} else if(
				array_key_exists($eOperation['hash'], $invoicingByPayment) and
				$cInvoicingPaid->offsetExists($invoicingByPayment[$eOperation['hash']])
			) {
				$eInvoicing = $cInvoicingPaid[$invoicingByPayment[$eOperation['hash']]];
			} else {
				return FALSE;
			}

			$hasDepositTakeover = $eOperation['cOperationHash']->contains(
				fn($eOperationHash) => \account\AccountLabelLib::isFromClass($eOperationHash['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS)
			);

			if($hasDepositTakeover or $eOperation->acceptAttachAsset() === FALSE) {
				return FALSE;
			}

			if($eOperation->acceptCreateAsset() === FALSE) {

				$attachable[$eOperation['accountLabel']] ??= \asset\AssetLib::getAll(new \Search(['accountLabel' => $eOperation['accountLabel']]))
					->contains(fn($eAsset) => $eAsset->acceptAttach());

				if($attachable[$eOperation['accountLabel']] === FALSE) {
					return FALSE;
				}

			}

			$eOperation['eInvoicing'] = $eInvoicing;
			$eOperation['assetName'] = self::getAssetName($eOperation['description'], $eInvoicing['number']);
			// Un avoir crédite le bien : son montant se lit négatif, comme sur la facture qui le porte
			$eOperation['assetAmount'] = match($eOperation['type']) {
				\journal\Operation::DEBIT => $eOperation['amount'],
				\journal\Operation::CREDIT => -$eOperation['amount'],
			};

			return TRUE;

		});

		// Les biens d'une même facture se suivent, triés par date puis par écriture : le tableau ne nomme le
		// fournisseur et la facture qu'en tête de chaque suite
		$invoicingPrevious = NULL;

		foreach($cOperation as $eOperation) {
			$eOperation['isFollowup'] = ($eOperation['eInvoicing']['id'] === $invoicingPrevious);
			$invoicingPrevious = $eOperation['eInvoicing']['id'];
		}

		return $cOperation;

	}

	/** Le libellé de l'écriture sans le numéro de facture que la génération lui ajoute (`RatioTransactionLib::getAssetDescription()`). */
	private static function getAssetName(string $description, ?string $number): string {

		$suffix = ' · '.$number;

		if($number !== NULL and str_ends_with($description, $suffix)) {
			return mb_substr($description, 0, mb_strlen($description) - mb_strlen($suffix));
		}

		return $description;

	}

	/**
	 * Le compte choisi pour un rang, cliqué sous son champ ou tapé dedans. Reprendre le compte proposé vaut
	 * l'accepter (R25), sans quoi l'historique enregistrerait un choix là où il n'y a eu qu'un accord. Un
	 * autre compte retient la nature qui le propose, et celle de l'article quand il n'en propose aucun : la
	 * structure le choisit alors pour elle (R18).
	 *
	 * @param $eItemMissing le rang de la ligne, relu sur le mois
	 */
	public static function chooseAccount(\structure\Structure $eStructure, \invoicing\Line $eLine, \invoicing\Line $eItemMissing, string $accountNumber): void {

		$fw = new \FailWatch();

		if(self::hasProposedAccount($eItemMissing) and $accountNumber === self::getAccountNumberProposed($eItemMissing)) {

			$eLine->build(['accountNumber'], ['accountNumber' => $accountNumber], new \PropertyList('update'));

			$fw->validate();

			self::applyAcceptedProposal($eStructure, $eLine, $eItemMissing);

			\invoicing\LineLib::updateCollection($eItemMissing['cLineCouple'], $eLine, self::getPropertiesAccept($eStructure));

			return;

		}

		$eLine->build(['accountNumber'], ['accountNumber' => $accountNumber], new \PropertyList('update'));

		$fw->validate();

		$properties = ['accountNumber'];

		if($eItemMissing['isNature']) {
			$eLine['dictionaryNature'] = self::getNatureByAccount($eStructure, $eItemMissing, $accountNumber);
			$properties[] = 'dictionaryNature';
		}

		\invoicing\LineLib::updateCollection($eItemMissing['cLineCouple'], $eLine, $properties);

	}

	/**
	 * Le compte cliqué ou tapé en tête d'un groupe, écrit sur chacune de ses lignes. Les lignes postées sont
	 * celles que l'écran garde dans le groupe, une ligne sortie n'en est plus : elles doivent toutes
	 * appartenir au même groupe et dépasser ensemble le seuil, sinon l'écran ne montre plus ce que la base
	 * porte et le geste entier se refuse.
	 *
	 * Un second compte en tête remplace le premier : les lignes portent alors toutes un même compte que la
	 * tête a pu écrire, qui se retire avant que le nouveau s'écrive. Une ligne qu'un compte tapé à la main a
	 * fait sortir en porte un autre, et le geste se refuse au lieu de l'effacer.
	 *
	 * @param $lines les ids des lignes postées
	 */
	public static function chooseSet(\structure\Structure $eStructure, string $from, string $to, array $lines, string $accountNumber): \Collection {

		$fw = new \FailWatch();

		$eLine = new \invoicing\Line();
		$eLine->build(['accountNumber'], ['accountNumber' => $accountNumber], new \PropertyList('update'));

		$fw->validate();

		// Le groupe ne propose aucun compte d'office : celui de la tête est toujours un choix, que
		// l'apprentissage compare à la proposition (`LineLib::learn()`)
		$eLine['proposedAccountNumber'] = NULL;

		$cItemMissingPosted = self::getRowsByMonth($eStructure, $from, $to)->find(fn(\invoicing\Line $eItemMissing) => in_array($eItemMissing['id'], $lines, TRUE));

		$sets = array_unique($cItemMissingPosted->makeArray(fn(\invoicing\Line $eItemMissing) => self::getSetKey($eItemMissing)));
		$accountNumbers = array_unique($cItemMissingPosted->makeArray(fn(\invoicing\Line $eItemMissing) => $eItemMissing['accountNumber']));
		$amount = array_sum($cItemMissingPosted->makeArray(fn(\invoicing\Line $eItemMissing) => self::getAmount($eItemMissing)));

		if(
			$cItemMissingPosted->count() !== count(array_unique($lines)) or
			$cItemMissingPosted->count() < 2 or
			$sets === [NULL] or
			count($sets) !== 1 or
			count($accountNumbers) !== 1 or
			\company\NatureLib::exceeds($amount) === FALSE
		) {
			\Fail::log('preaccounting\Purchase::setChanged');
		}

		$fw->validate();

		// Une transaction pour le geste : un compte en tête ne laisse pas la moitié du groupe écrite. Le
		// rollback explicite, parce que la page intercepte l'Action avant le gestionnaire de route qui défait tout.
		\invoicing\Line::model()->beginTransaction();

		try {

			if($accountNumbers !== [NULL]) {

				\invoicing\LineLib::removeAccountNumberCollection(self::getLinesCouple($cItemMissingPosted));

				// Vidées, les lignes retrouvent le groupe que porte leur proposition, et la tête se relit sur elle
				$cItemMissingPosted = self::getRowsByMonth($eStructure, $from, $to)->find(fn(\invoicing\Line $eItemMissing) => in_array($eItemMissing['id'], $lines, TRUE));

			}

			foreach($cItemMissingPosted as $eItemMissing) {

				$eLine['dictionaryNature'] = $eItemMissing['proposal']['nature'];

				\invoicing\LineLib::updateCollection($eItemMissing['cLineCouple'], $eLine, ['accountNumber', 'dictionaryNature']);

			}

		} catch(\Throwable $e) {

			\invoicing\Line::model()->rollBack();

			throw $e;

		}

		\invoicing\Line::model()->commit();

		return $cItemMissingPosted;

	}

	/**
	 * Le groupe d'un rang : celui de sa proposition tant qu'il n'a pas de compte, et, une fois que la tête l'a
	 * écrit, sa facture et la nature qu'elle lui a donnée, la clé que pose `NatureLib::getSets()`.
	 */
	private static function getSetKey(\invoicing\Line $eItemMissing): ?string {

		if($eItemMissing['accountNumber'] === NULL) {
			return ($eItemMissing['proposal'] === NULL) ? NULL : $eItemMissing['proposal']['set'];
		}

		return self::isWrittenBySet($eItemMissing)
			? $eItemMissing['invoicing']['id'].'|'.$eItemMissing['dictionaryNature']
			: NULL;

	}

	/** Les lignes de tous les rangs d'un geste, réunies pour un seul retrait (`\invoicing\LineLib::removeAccountNumberCollection()`). */
	private static function getLinesCouple(\Collection $cItemMissing): \Collection {

		$cLine = new \Collection();

		foreach($cItemMissing as $eItemMissing) {
			foreach($eItemMissing['cLineCouple'] as $eLineCouple) {
				$cLine[$eLineCouple['id']] = $eLineCouple;
			}
		}

		return $cLine;

	}

	/**
	 * Un compte que la tête a pu écrire : celui d'une nature qui s'immobilise, que la tête pose avec le
	 * compte. Une ligne réglée sur une autre nature, ou sans nature, a reçu le sien d'ailleurs.
	 */
	private static function isWrittenBySet(\invoicing\Line $eItemMissing): bool {

		return (
			$eItemMissing['accountNumber'] !== NULL and
			$eItemMissing['dictionaryNature'] !== NULL and
			array_key_exists($eItemMissing['dictionaryNature'], \company\NatureLib::ASSET_ACCOUNTS)
		);

	}

	/**
	 * Le compte de la tête ne vaut plus pour une ligne qui sort du groupe, ni pour celles que le groupe
	 * rend en se défaisant : elles repartent de leur propre proposition. Seul se retire un compte que la
	 * tête a pu écrire (`isWrittenBySet()`).
	 *
	 * @param $lines les ids des lignes postées
	 * @return \Collection les rangs dont le compte est retiré, lus avant l'écriture
	 */
	public static function leaveSet(\structure\Structure $eStructure, string $from, string $to, array $lines): \Collection {

		$cItemMissingLeft = self::getRowsByMonth($eStructure, $from, $to)->find(fn(\invoicing\Line $eItemMissing) => (
			in_array($eItemMissing['id'], $lines, TRUE) and
			self::isWrittenBySet($eItemMissing)
		));

		$fw = new \FailWatch();

		if($cItemMissingLeft->count() !== count(array_unique($lines))) {
			\Fail::log('preaccounting\Purchase::setChanged');
		}

		$fw->validate();

		// Une transaction pour le geste, comme le clic en tête qu'il défait
		\invoicing\Line::model()->beginTransaction();

		try {

			\invoicing\LineLib::removeAccountNumberCollection(self::getLinesCouple($cItemMissingLeft));

		} catch(\Throwable $e) {

			\invoicing\Line::model()->rollBack();

			throw $e;

		}

		\invoicing\Line::model()->commit();

		return $cItemMissingLeft;

	}

	/**
	 * La nature qu'un compte retient sur un rang : la nature de l'article quand elle est sûre, sinon, quand
	 * les modèles ne s'accordent pas, celle des leurs dont le compte est l'un des comptes, s'il n'est qu'à elle.
	 */
	public static function getNatureByAccount(\structure\Structure $eStructure, \invoicing\Line $eItemMissing, string $accountNumber): ?string {

		$proposal = $eItemMissing['proposal'];

		if($proposal === NULL) {
			return NULL;
		}

		if($proposal['nature'] !== NULL) {
			return $proposal['nature'];
		}

		$natures = array_values(array_filter(
			$proposal['natures'],
			fn(string $nature) => in_array($accountNumber, \company\NatureLib::getAccounts($nature, $eStructure['eFinancialYear']['plan'], $eStructure['eFinancialYear']['legalCategory']), TRUE)
		));

		return (count($natures) === 1) ? $natures[0] : NULL;

	}

	/**
	 * La même recherche que celle du panneau d'une ligne (`AccountUi::query()`, avec les classes ouvertes à un
	 * achat), et les comptes que le rang propose en tête : ce sont ceux qu'on cherche le plus souvent.
	 */
	public static function getAccountsByQuery(\structure\Structure $eStructure, string $query, array $accountsProposed): \Collection {

		$eFinancialYear = $eStructure['eFinancialYear'];

		$search = new \Search([
			// Une saisie numérique cherche les comptes qui commencent par elle, comme dans le panneau d'une ligne
			'strictOrPrefix' => FALSE,
			'classPrefixes' => \invoicing\Line::getAccountClassPrefixes(),
			'status' => \account\Account::ACTIVE,
			'visible' => TRUE,
			'financialYear' => $eFinancialYear,
			'forReceiptAccounting' => $eFinancialYear->isCashReceipts(),
		]);

		$search->set('vatOnDebits', $search->get('forReceiptAccounting') and \structure\ConfigurationLib::getVatOnDebitsByDate($eStructure, \Clock::date()));

		return \account\AccountLib::getAll($search, $query)->sort(fn(\account\Account $eAccount1, \account\Account $eAccount2) => (
			(int)in_array($eAccount2['class'], $accountsProposed, TRUE) <=> (int)in_array($eAccount1['class'], $accountsProposed, TRUE)
		));

	}

	/** Le montant de chaque rang, pour l'écran d'avant la bêta, qui ne lit pas l'état. */
	public static function applyAmounts(\Collection $cItemMissing): void {

		foreach($cItemMissing as $eLine) {
			$eLine['amount'] = self::getAmount($eLine);
		}

	}

	/** Le montant du rang, pas de la ligne : c'est lui qui dit si l'article passe le seuil d'immo. */
	private static function getAmount(\invoicing\Line $eLine): float {

		return array_sum($eLine['cLineCouple']->getColumn('netPriceExcludingVat'));

	}

	/**
	 * ⚠️ Lecture unique : elle sert le bouton d'un rang, le décompte de la tête de tableau et la
	 * présence de l'étape. Deux chemins pour la même question divergeraient.
	 */
	public static function getWithoutAccount(\Collection $cItemMissing): \Collection {

		return $cItemMissing->find(fn($eLine) => self::getState($eLine) !== self::SETTLED);

	}

	/**
	 * Le rang porte un compte à accepter, ce que la proposition par nature ne fait que lorsque la nature
	 * en donne un d'office.
	 */
	public static function hasProposedAccount(\invoicing\Line $eLine): bool {

		return ($eLine['proposal'] !== NULL and self::getAccountNumberProposed($eLine) !== '');

	}

	/**
	 * Le compte qu'« Accepter » écrit. Sur la ligne d'un groupe, c'est celui qu'elle propose seule :
	 * le groupe ne propose rien d'office, et « Accepter » ne s'y montre qu'une fois la ligne sortie.
	 */
	public static function getAccountNumberProposed(\invoicing\Line $eLine): string {

		return self::getChoice($eLine)['accountNumber'];

	}

	/**
	 * Ce qu'un seul clic a le droit de régler : ce que l'écran annonce comme proposé, et rien d'autre. Une
	 * ligne de frais qui montre « Avec le bien » (`share`) se décide sur sa ligne (CL-I4-10) : accepter sa
	 * charge d'office passerait en charge une part du coût d'un bien (PCG 213-8) sans que le choix ait été
	 * vu. Le bouton se compte et s'exécute sur cette seule lecture.
	 *
	 * ⚠️ La répartition se lit sur la liste de l'écran, réglés compris (`getRowsByMonth()`), après
	 * `applyShares()` : sans ses biens déjà retenus, une ligne de frais n'aurait pas de biens à montrer.
	 */
	public static function getAcceptable(\Collection $cItemMissing): \Collection {

		return $cItemMissing->find(fn($eLine) => (self::getState($eLine) === self::PROPOSED and $eLine['share'] === NULL));

	}

	/**
	 * « Accepter les n propositions » : ce que `getAcceptable()` retient sur la liste de l'écran, réglés
	 * compris, et rien d'autre.
	 */
	public static function acceptProposals(\structure\Structure $eStructure, string $from, string $to): void {

		$cItemMissing = self::getRowsByMonth($eStructure, $from, $to);
		self::applyShares($cItemMissing);

		$fw = new \FailWatch();

		// Une transaction pour tout le geste : un clic annoncé comme un geste ne peut pas laisser la moitié
		// des couples écrits. Le compteur du cadriciel empile celles que le Lib ouvre par couple
		// (Module.php:1853), et le rollback explicite est nécessaire parce que Page.php:316 intercepte
		// l'Action avant le gestionnaire de Route.php qui porte rollBackEverything().
		\invoicing\Line::model()->beginTransaction();

		try {

			// Un couple à la fois, et non un seul UPDATE pour tout l'écran : chaque couple porte son propre
			// compte, et c'est aussi la maille de la règle apprise.
			foreach(self::getAcceptable($cItemMissing) as $eLine) {

				$eLine->build(['accountNumber'], ['accountNumber' => self::getAccountNumberProposed($eLine)]);

				self::applyAcceptedProposal($eStructure, $eLine, $eLine);

				\invoicing\LineLib::updateCollection($eLine['cLineCouple'], $eLine, self::getPropertiesAccept($eStructure));

			}

			$fw->validate();

		} catch(\Throwable $e) {

			\invoicing\Line::model()->rollBack();

			throw $e;

		}

		\invoicing\Line::model()->commit();

	}

	/**
	 * Posé même quand la proposition n'est pas celle qui est acceptée : c'est la comparaison des deux
	 * colonnes qui donne le taux d'acceptation.
	 */
	public static function applyAcceptedProposal(\structure\Structure $eStructure, \invoicing\Line $eLine, \invoicing\Line $eItemMissing): void {

		$eLine['proposedAccountNumber'] = self::getAccountNumberProposed($eItemMissing);
		// L'origine ne date que de la bibliothèque des comptes d'achats, qu'une nature ne connaît pas : la
		// colonne se vide, sinon une ligne acceptée une seconde fois garderait l'origine de la première
		$eLine['proposedAccountOrigin'] = NULL;

		if($eItemMissing['isNature']) {
			$eLine['dictionaryNature'] = self::getNatureByAccount($eStructure, $eItemMissing, $eLine['proposedAccountNumber']);
		}

	}

}
?>
