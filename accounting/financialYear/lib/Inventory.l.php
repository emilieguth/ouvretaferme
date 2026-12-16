<?php
namespace financialYear;

/**
 * L'inventaire des stocks de fin d'exercice.
 *
 * La comptabilité française tient les stocks en inventaire **intermittent** : les comptes de
 * classe 3 ne bougent pas au fil des achats et des ventes, ils restent figés toute l'année et sont
 * remis à leur valeur réelle une seule fois, à la clôture. Tant que personne ne passe cette
 * écriture, le bilan affiche le stock de l'exercice précédent — mesuré sur la copie de production :
 * 31 couples exercice × compte de stock sur 139 sont dans ce cas.
 *
 * Cet écran fait donc trois choses que la saisie manuelle laissait à la charge de l'utilisateur :
 * il rappelle ce que porte chaque compte, il reçoit ce qui a été compté, et il écrit les deux
 * écritures dans le bon sens.
 *
 * La saisie est **par compte** et non ligne à ligne : le détail (quantités, prix unitaires) reste
 * un tableur, que le justificatif fiscal impose de conserver mais que rien n'oblige à ressaisir
 * ici. C'est aussi ce que font macompta.fr, Pennylane et Indy.
 */
Class InventoryLib extends InventoryCrud {

	/**
	 * La contrepartie de l'écriture d'inventaire dépend de l'origine du stock : ce qui a été acheté
	 * se solde en 603, ce qui a été produit en 713.
	 *
	 * Volontairement à la racine, et non par sous-compte : la table de correspondance
	 * \account\AccountSetting::STOCK_VARIATION_CLASSES existe, mais confrontée aux données elle ne couvre
	 * que 8 des 34 comptes de stock relevés — ni les 301, ni les 374, ni les 355, les plus
	 * fréquents. Les racines 603 et 713, elles, existent dans les 299 plans comptables de la copie
	 * de production.
	 */
	const PURCHASED_STOCK_CLASSES = ['30', '31', '32', '37'];

	// Le plan agricole range les animaux et les avances aux cultures sous la racine 31 des approvisionnements,
	// alors que leur variation est une production stockée (notice 2139, case EG ; règlement ANC 2020-04,
	// comptes 713551, 713552 pour les animaux, 713553, 713554 pour les avances aux cultures)
	const PRODUCED_STOCK_CLASSES = ['3112', '3113', '3114', '3115'];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['financialYear', 'accountLabel', 'value', 'variationAccountLabel'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['value', 'variationAccountLabel'];
	}

	public static function getByFinancialYear(FinancialYear $eFinancialYear): \Collection {

		return Inventory::model()
			->select(Inventory::getSelection())
			->whereFinancialYear($eFinancialYear)
			->getCollection(index: 'accountLabel');

	}

	/**
	 * Le compte de variation qui fait face à un compte de stock donné.
	 */
	public static function getVariationClass(string $accountLabel): string {

		$accountLabel = \account\AccountLabelLib::pad($accountLabel);

		$isPurchased = (
			in_array(mb_substr($accountLabel, 0, 2), self::PURCHASED_STOCK_CLASSES) and
			in_array(mb_substr($accountLabel, 0, 4), self::PRODUCED_STOCK_CLASSES) === FALSE
		);

		return $isPurchased
			? \account\AccountSetting::STOCK_VARIATION_SUPPLIES_CLASS
			: \account\AccountSetting::STOCK_VARIATION_PRODUCTS_CLASS;

	}

	public static function isInVariationClass(string $accountLabel, string $variationAccountLabel): bool {
		return str_starts_with($variationAccountLabel, self::getVariationClass($accountLabel));
	}

	/**
	 * Les lignes de l'écran : un compte de stock, ce qu'il porte aujourd'hui, ce qui a été compté.
	 *
	 * Trois origines se réunissent ici, et il faut les trois.
	 *
	 * Les comptes qui ont des écritures, bien sûr. Les comptes déjà inventoriés sur cet exercice,
	 * qui doivent rester visibles même après que leur écriture les a ramenés à zéro — sans quoi une
	 * ligne saisie puis soldée disparaîtrait de l'écran et ne pourrait plus être corrigée.
	 *
	 * Et **les comptes inventoriés à l'exercice précédent**, même s'ils n'ont plus ni solde ni
	 * écriture. Un stock épuisé l'an dernier n'a laissé aucune trace comptable cette année : sans
	 * cette troisième source, le compte disparaîtrait de l'écran l'année suivante alors que c'est
	 * précisément celui qu'il faut recompter. C'est ce que le livret appelle reconduire la méthode
	 * d'un exercice à l'autre — mêmes comptes, mêmes quantités décomptées.
	 *
	 * `current` est le solde **hors écritures produites par cet inventaire** : c'est ce que
	 * l'écriture d'annulation doit solder. Compter nos propres écritures reviendrait à annuler
	 * l'annulation.
	 */
	public static function getLines(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$cInventory = self::getByFinancialYear($eFinancialYear);

		$balances = \journal\OperationLib::getStockBalances($eFinancialYear, self::getHashes($cInventory));

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);
		$cInventoryPrevious = $eFinancialYearPrevious->notEmpty()
			? self::getByFinancialYear($eFinancialYearPrevious)
			: new \Collection();

		$accountLabels = array_unique(array_merge(
			array_map(strval(...), array_keys($balances)),
			array_map(strval(...), array_keys($cInventory->getArrayCopy())),
			array_map(strval(...), array_keys($cInventoryPrevious->getArrayCopy()))
		));
		sort($accountLabels, SORT_STRING);

		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$lines = [];

		foreach($accountLabels as $accountLabel) {

			$accountLabel = \account\AccountLabelLib::pad($accountLabel);

			$lines[$accountLabel] = self::getLine(
				$cAccount,
				$accountLabel,
				$cInventory[$accountLabel] ?? new Inventory(),
				round($balances[$accountLabel] ?? 0.0, 2),
				$cInventoryPrevious[$accountLabel]['variationAccountLabel'] ?? NULL
			);

		}

		return $lines;

	}

	/**
	 * Une ligne, telle que l'écran l'affiche et que getOperations() la consomme.
	 *
	 * Extraite pour servir aussi aux comptes qu'on vient d'ajouter au sélecteur : ceux-là n'ont ni
	 * écriture ni inventaire, donc rien à annuler, mais ils ont besoin de la même forme.
	 */
	public static function getLine(\Collection $cAccount, string $accountLabel, Inventory $eInventory, float $current, ?string $variationAccountLabelPrevious = NULL): array {

		$eAccount = \account\AccountLib::findByAccountNumber($cAccount, $accountLabel);

		// build() refuse une contrepartie hors de la famille du stock : une reconduction qui en sort bloquerait la saisie
		if(
			$variationAccountLabelPrevious !== NULL and
			self::isInVariationClass($accountLabel, $variationAccountLabelPrevious) === FALSE
		) {
			$variationAccountLabelPrevious = NULL;
		}

		// La contrepartie de l'an dernier fait défaut avant la racine : c'est la reconduction de
		// méthode que réclame le livret. Une structure qui ventile ses variations en 60311 pour les
		// engrais et 60327 pour les emballages retrouve ses comptes plutôt que de tout reparamétrer
		// chaque année, et la comparaison d'un exercice à l'autre garde son sens.
		$variationAccountLabel = $eInventory['variationAccountLabel']
			?? $variationAccountLabelPrevious
			?? \account\AccountLabelLib::pad(self::getVariationClass($accountLabel));

		return [
			'accountLabel' => $accountLabel,
			'description' => $eAccount->notEmpty() ? $eAccount['description'] : NULL,
			'eAccount' => $eAccount,
			'eInventory' => $eInventory,
			'current' => $current,
			'value' => $eInventory->notEmpty() ? (float)$eInventory['value'] : NULL,
			// La racine est le défaut, pas une contrainte : une structure qui tient des sous-comptes
			// de variation — 60311 pour les engrais, 60327 pour les emballages, comme le font les
			// inventaires importés d'autres logiciels — choisit le sien.
			'variationClass' => self::getVariationClass($accountLabel),
			'variationAccountLabel' => $variationAccountLabel,
			'eAccountVariation' => \account\AccountLib::findByAccountNumber($cAccount, $variationAccountLabel),
		];

	}

	/**
	 * La feuille de comptage jointe à l'inventaire.
	 *
	 * Le contenu est stocké tel quel sur l'exercice, comme le fait l'import FEC : ce n'est pas un
	 * média — rien n'en sera affiché ni redimensionné — et passer par la table `media` aurait imposé
	 * les trois seuls formats qu'elle sait reconnaître, PDF, JPEG et PNG. Or ce qu'on veut recevoir
	 * ici, c'est précisément un tableur, `.ods` ou `.csv`.
	 *
	 * Le logiciel ne lit jamais ce fichier : c'est le justificatif fiscal, et ce qui permet de
	 * repartir des mêmes bases l'année suivante. Aucun format n'est donc imposé.
	 */
	public static function getFile(FinancialYear $eFinancialYear): File {

		return FileLib::getByType($eFinancialYear, FileLib::TYPE_INVENTORY);

	}

	public static function storeFile(FinancialYear $eFinancialYear, array $file): void {

		FileLib::store($eFinancialYear, FileLib::TYPE_INVENTORY, $file);

	}

	public static function deleteFile(FinancialYear $eFinancialYear): void {

		FileLib::deleteByType($eFinancialYear, FileLib::TYPE_INVENTORY);

	}

	/**
	 * Les comptes de stock du plan qu'on peut encore ajouter à l'inventaire.
	 *
	 * getLines() ne montre que les comptes déjà mouvementés, ce qui suffit pour corriger un stock
	 * existant mais laisse sans recours celui qui a acheté ou produit un stock d'une nature
	 * nouvelle — et celui qui commence tout court, dont l'écran serait vide.
	 *
	 * Les comptes déjà présents à l'écran sont écartés : les proposer une seconde fois offrirait
	 * de saisir deux valeurs pour le même compte.
	 */
	public static function getAddableAccounts(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $lines): array {

		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);
		$accounts = [];

		foreach($cAccount as $eAccount) {

			$class = (string)$eAccount['class'];

			if(str_starts_with($class, (string)\account\AccountSetting::STOCK_GENERAL_CLASS) === FALSE) {
				continue;
			}

			if(str_starts_with($class, (string)\account\AccountSetting::STOCK_DEPRECIATION_CLASS)) {
				continue;
			}

			$accountLabel = \account\AccountLabelLib::pad($class);

			if(array_key_exists($accountLabel, $lines)) {
				continue;
			}

			$accounts[$accountLabel] = $class.' · '.$eAccount['description'];

		}

		ksort($accounts, SORT_STRING);

		return $accounts;

	}

	/**
	 * Les hash des écritures déjà produites par l'inventaire de cet exercice.
	 */
	public static function getHashes(\Collection $cInventory): array {

		$hashes = [];

		foreach($cInventory as $eInventory) {
			if($eInventory['hash'] !== NULL) {
				$hashes[] = $eInventory['hash'];
			}
		}

		return $hashes;

	}

	/**
	 * Enregistre l'inventaire compté et réécrit les écritures qui en découlent.
	 *
	 * Les écritures sont produites tout de suite, et non gardées pour la clôture comme les dotations
	 * aux amortissements. C'est un choix : le point de contrôle reproche précisément à l'utilisateur
	 * que son bilan affiche le stock de l'an dernier, et différer l'écriture le laisserait dans cet
	 * état après avoir saisi son inventaire. Il en voit donc l'effet immédiatement, et peut
	 * corriger.
	 *
	 * Corriger, justement : chaque ligne retient le hash du groupe d'écritures qu'elle a produit, et
	 * réenregistrer supprime **ce groupe-là** avant d'en écrire un nouveau. Surtout pas tout le
	 * journal de stock : 25 des 418 bases de la copie de production y ont déjà des écritures, des
	 * inventaires réels importés d'un autre logiciel, que rien ne justifie de détruire.
	 *
	 * La collection reçue porte des éléments déjà construits par build() : c'est la page qui les
	 * valide, contrainte de schéma comprise — une valeur négative n'arrive donc jamais ici.
	 */
	public static function record(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cInventoryPosted): void {

		Inventory::model()->beginTransaction();

		foreach($cInventoryPosted as $eInventoryPosted) {

			if(($eInventoryPosted['hash'] ?? NULL) !== NULL) {
				\journal\OperationLib::deleteByHash($eInventoryPosted['hash']);
			}

		}

		// Relus après les suppressions : les soldes à annuler sont ceux qui restent une fois les
		// écritures du précédent enregistrement retirées.
		$lines = self::getLines($eStructure, $eFinancialYear);

		foreach($cInventoryPosted as $eInventoryPosted) {

			$accountLabel = $eInventoryPosted['accountLabel'];

			// Un compte ajouté par le sélecteur n'a pas de ligne : il n'a encore reçu aucune
			// écriture, donc rien à annuler, seulement une valeur à constater.
			$line = $lines[$accountLabel] ?? self::getLine(
				\account\AccountLib::deferred($eStructure, $eFinancialYear),
				$accountLabel,
				$eInventoryPosted,
				0.0
			);

			// La ligne relue porte l'état d'avant : elle sert pour le solde à annuler et pour
			// l'élément du compte de stock, mais la contrepartie est un choix que l'utilisateur
			// vient de faire, et c'est celui-là qui doit s'écrire.
			if(($eInventoryPosted['variationAccountLabel'] ?? NULL) !== NULL) {
				$line['variationAccountLabel'] = $eInventoryPosted['variationAccountLabel'];
			}

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_INVENTORY);
			$cOperation = self::getOperations($eFinancialYear, $line, (float)$eInventoryPosted['value'], $hash);

			foreach($cOperation as $eOperation) {
				\journal\OperationLib::create($eOperation);
			}

			// Pas de hash quand rien n'a été écrit : un compte déjà soldé et inventorié à zéro ne
			// produit aucune écriture, et retenir un hash sans écriture ferait échouer la
			// suppression au prochain enregistrement.
			$eInventoryPosted['hash'] = $cOperation->empty() ? NULL : $hash;

			self::save($eInventoryPosted);

		}

		Inventory::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_INVENTORY, [
			'financialYear' => $eFinancialYear,
			'nAccount' => $cInventoryPosted->count(),
			'value' => array_sum($cInventoryPosted->getColumn('value')),
		]);

	}

	/**
	 * Retirer une ligne d'inventaire, c'est aussi retirer les écritures qu'elle a produites.
	 *
	 * Les laisser derrière rendrait la suppression invisible au bilan, qui continuerait d'afficher
	 * la valeur comptée ; et le prochain enregistrement ne pourrait plus les rattraper, leur hash
	 * ayant disparu avec la ligne. Le compte revient donc à ce qu'il portait avant le comptage.
	 */
	public static function delete(Inventory $e): void {

		$e->expects(['hash', 'accountLabel', 'financialYear']);

		Inventory::model()->beginTransaction();

		if($e['hash'] !== NULL) {
			\journal\OperationLib::deleteByHash($e['hash']);
		}

		parent::delete($e);

		Inventory::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_INVENTORY_DELETE, [
			'financialYear' => $e['financialYear'],
			'accountLabel' => $e['accountLabel'],
		]);

	}

	/**
	 * Une ligne d'inventaire, créée ou mise à jour.
	 */
	private static function save(Inventory $eInventory): void {

		if($eInventory->exists()) {
			self::update($eInventory, ['value', 'variationAccountLabel', 'hash']);
			return;
		}

		self::create($eInventory);

	}

	/**
	 * Les écritures d'une ligne d'inventaire, dans l'ordre où le livret les demande.
	 *
	 * D'abord l'annulation de ce que le compte porte, toujours ; puis la constatation de ce qui a
	 * été compté, s'il reste quelque chose. Deux gestes distincts et non une écriture nette de la
	 * différence : c'est ce qui permet de relire, des années plus tard, ce qu'il y avait au bilan et
	 * ce qui a été inventorié.
	 *
	 * Elles partagent un seul hash, et c'est volontaire : les quatre lignes s'équilibrent entre
	 * elles, elles forment une seule écriture d'inventaire pour ce compte, et c'est ce hash qui
	 * permettra plus tard de la remplacer sans toucher au reste du journal.
	 *
	 * Le sens suit le solde : un compte de stock est un actif, donc débiteur, et son annulation le
	 * crédite. Un solde créditeur est une anomalie de saisie, mais elle s'annule dans l'autre sens
	 * plutôt que de creuser l'écart.
	 */
	public static function getOperations(FinancialYear $eFinancialYear, array $line, float $value, string $hash): \Collection {

		$cOperation = new \Collection();

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_STOCK);
		// getLine() résout toujours le compte : celui de cette année, sinon celui de l'an dernier,
		// sinon la racine. Retomber ici sur la famille reviendrait à reconstruire ce qu'on a déjà.
		$variationAccountLabel = $line['variationAccountLabel'];
		$eAccountVariation = \account\AccountLib::findByAccountNumber(\account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear), $variationAccountLabel);
		$document = FinancialYearUi::getInventoryDocument($eFinancialYear);

		$current = round($line['current'], 2);

		if($current !== 0.0) {

			$cOperation->mergeCollection(self::getOperationPair(
				$eFinancialYear, $eJournalCode, $hash, $line, $eAccountVariation, $variationAccountLabel, $document,
				description: FinancialYearUi::getInventoryCancelDescription($line),
				amount: abs($current),
				// Solder un compte débiteur, c'est le créditer.
				stockType: $current > 0 ? \journal\Operation::CREDIT : \journal\Operation::DEBIT
			));

		}

		if(round($value, 2) > 0.0) {

			$cOperation->mergeCollection(self::getOperationPair(
				$eFinancialYear, $eJournalCode, $hash, $line, $eAccountVariation, $variationAccountLabel, $document,
				description: FinancialYearUi::getInventoryRecordDescription($line),
				amount: round($value, 2),
				stockType: \journal\Operation::DEBIT
			));

		}

		return $cOperation;

	}

	/**
	 * Les deux lignes équilibrées d'un même geste : le compte de stock d'un côté, son compte de
	 * variation de l'autre.
	 */
	private static function getOperationPair(
		FinancialYear $eFinancialYear,
		\journal\JournalCode $eJournalCode,
		string $hash,
		array $line,
		\account\Account|\company\GenericAccount $eAccountVariation,
		string $variationAccountLabel,
		string $document,
		string $description,
		float $amount,
		string $stockType
	): \Collection {

		$common = [
			'financialYear' => $eFinancialYear,
			'journalCode' => $eJournalCode,
			'hash' => $hash,
			'date' => $eFinancialYear['endDate'],
			'document' => $document,
			'documentDate' => $eFinancialYear['endDate'],
			'description' => $description,
			'amount' => $amount,
			// Écriture d'inventaire : aucun règlement ne lui correspond.
			'paymentDate' => NULL,
		];

		$eOperationStock = new \journal\Operation($common + [
			'account' => $line['eAccount'],
			'accountNumber' => $line['eAccount']->notEmpty() ? $line['eAccount']['class'] : NULL,
			'accountLabel' => $line['accountLabel'],
			'type' => $stockType,
		]);

		$eOperationVariation = new \journal\Operation($common + [
			'account' => $eAccountVariation,
			'accountNumber' => $eAccountVariation->notEmpty() ? $eAccountVariation['class'] : NULL,
			'accountLabel' => $variationAccountLabel,
			'type' => $stockType === \journal\Operation::DEBIT ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
		]);

		return new \Collection([$eOperationStock, $eOperationVariation]);

	}

}
?>
