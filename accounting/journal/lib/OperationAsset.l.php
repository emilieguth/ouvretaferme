<?php
namespace journal;

class OperationAssetLib extends OperationAssetCrud {

	public static function delegateByOperation(): OperationAssetModel {

		return OperationAsset::model()
			->select(OperationAsset::getSelection())
			->delegateCollection('operation');

	}
	public static function delegateByAsset(): OperationAssetModel {

		return OperationAsset::model()
			->select(OperationAsset::getSelection())
			->delegateCollection('asset');

	}

	public static function getByOperationAndAsset(Operation $eOperation, \asset\Asset $eAsset): OperationAsset {

		return OperationAsset::model()
			->select(OperationAsset::getSelection())
			->whereOperation($eOperation)
			->whereAsset($eAsset)
			->get();

	}

	/**
	 * Les rattachements des écritures d'un formulaire de modification, rangés sous le rang de leur
	 * écriture.
	 *
	 * L'identifiant ne survit pas à une modification, qui détruit le groupe et le recrée : le rang
	 * dans le formulaire est le seul repère commun entre l'ancienne écriture et celle qui la remplace.
	 * Un rang sans identifiant est une ligne ajoutée en cours de modification, elle n'a rien à
	 * reprendre.
	 *
	 * @return array<int, \Collection>
	 */
	public static function getByOperationIndexes(array $operationIds): array {

		$operationIds = array_filter($operationIds);

		if($operationIds === []) {
			return [];
		}

		$cOperationAsset = OperationAsset::model()
			->select(OperationAsset::getSelection())
			->whereOperation('IN', array_values($operationIds))
			->getCollection();

		$byIndex = [];

		foreach($operationIds as $index => $operationId) {

			$byIndex[$index] = $cOperationAsset->find(fn($e) => $e['operation']['id'] === (int)$operationId);

		}

		return $byIndex;

	}

	/**
	 * Le rattachement depuis le registre porte sur l'écriture que la page a validée par
	 * acceptAttachAsset(), jamais sur une autre que le formulaire désignerait. Son mode se décide sur le
	 * compte, comme à la saisie (createFromSelection()) : les gardes de la vente ne lisent que les liens
	 * DISPOSAL, et un mode posté les ferait porter sur n'importe quel compte. Hors produit de cession, le
	 * formulaire ne choisit qu'entre dépense complémentaire et justification ; la dotation et le
	 * règlement ont leurs propres chemins.
	 */
	public static function getAttachInput(Operation $eOperation, array $input): array {

		if($eOperation->isAssetDisposalProduct()) {
			$mode = OperationAsset::DISPOSAL;
		} else if(in_array($input['mode'] ?? NULL, [OperationAsset::ADD, OperationAsset::MATCH], TRUE)) {
			$mode = $input['mode'];
		} else {
			$mode = NULL;
		}

		return ['operation' => $eOperation['id'], 'mode' => $mode] + $input;

	}

	/**
	 * Le rattachement désigné dans le formulaire de saisie.
	 *
	 * Jamais en mode ADD : la fiche existe déjà avec sa valeur, et l'écriture ne fait que la justifier.
	 * C'est ce qui garde l'écriture modifiable, un lien porteur de valeur étant le seul à la figer.
	 * Augmenter la valeur brute d'une immobilisation reste un geste explicite, celui du panneau de
	 * rattachement, où l'utilisateur choisit entre dépense complémentaire et justification.
	 *
	 * `$cOperationAssetReplaced` porte les liens que deleteFormDriven() vient de retirer à l'écriture
	 * réécrite : la fiche dont elle était déjà le produit de cession n'a rien à refuser.
	 *
	 * `$input` et `$index` portent la date d'accord de l'assureur, que la ligne demande sur le 757 d'une fiche
	 * sinistrée (`AssetLib::buildIndemnity()`).
	 */
	public static function createFromSelection(Operation $eOperation, ?string $assetId, \Collection $cOperationAssetReplaced = new \Collection(), array $input = [], ?int $index = NULL): void {

		// La collection porte ce que l'écriture a vraiment en base : acceptAttachAsset() la somme pour
		// décider s'il reste à rattacher, et l'absence de la clé lui fait répondre oui par ignorance.
		// Elle n'est initialisée que si personne ne l'a posée : deleteFormDriven() y laisse les liens
		// qu'elle a conservés, et les écraser les ferait disparaître du calcul.
		if(isset($eOperation['cOperationAsset']) === FALSE) {
			$eOperation['cOperationAsset'] = new \Collection();
		}

		if($assetId === NULL or $assetId === '') {
			return;
		}

		$eAsset = \asset\AssetLib::getById($assetId);

		if($eAsset->empty()) {
			Operation::fail('asset.notFound');
			return;
		}

		// Le champ ne paraît pas au livre des recettes hors de l'achat du bien et de son produit de cession, mais le POST le peut
		if($eOperation->acceptAssetLink($eOperation['financialYear']) === FALSE) {
			Operation::fail('asset.cashReceipts');
			return;
		}

		if($eOperation->isAssetDisposalProduct()) {

			// Une fiche n'a qu'un produit de cession : un second ferait vendre deux fois le même bien
			if(\asset\AssetLib::getDisposalProducts($eAsset)->notEmpty()) {
				Operation::fail('asset.alreadySold');
				return;
			}

			$isReplaced = $cOperationAssetReplaced
				->find(fn($e) => $e['asset']->is($eAsset) and $e['mode'] === OperationAsset::DISPOSAL)
				->notEmpty();

			if($isReplaced === FALSE and \asset\AssetLib::isSaleWrittenFromSheet($eAsset)) {
				Operation::fail('asset.saleOnDelivery');
				return;
			}

			$mode = OperationAsset::DISPOSAL;

			// Une date refusée l'est sous son champ, comme les refus ci-dessus : le 757 ne se rattache pas
			if($eAsset->acceptIndemnity() and \asset\AssetLib::buildIndemnity($eAsset, $eOperation, $input, $index) === FALSE) {
				return;
			}

		} else if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS)) {
			$mode = OperationAsset::SETTLEMENT;
		} else {
			$mode = OperationAsset::MATCH;
		}

		$eOperationAsset = new OperationAsset([
			'operation' => $eOperation,
			'asset' => $eAsset,
			'amount' => $eOperation['amount'],
			'mode' => $mode,
		]);

		self::create($eOperationAsset);

		if($mode === OperationAsset::DISPOSAL) {
			\asset\AssetLib::synchronizeSaleVatRate($eAsset, $eOperation);
		}

		if($mode === OperationAsset::DISPOSAL and $eAsset->acceptIndemnity()) {
			\asset\AssetLib::synchronizeIndemnity($eAsset, $eOperation);
		}

		$eOperation['cOperationAsset']->append($eOperationAsset);

	}

	/**
	 * Rend à une écriture recréée les rattachements de celle qu'elle remplace.
	 *
	 * Sans passer par AssetLib::attach() : le mode ADD y augmenterait une seconde fois la valeur brute
	 * de la fiche, alors que rien ne l'a diminuée entre-temps. Le cas ne se présente d'ailleurs pas,
	 * un lien porteur de valeur interdisant la modification, mais l'écrire ici évite d'en dépendre.
	 */
	public static function restore(Operation $eOperation, \Collection $cOperationAsset): void {

		$eOperation['cOperationAsset'] = new \Collection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperationAssetNew = new OperationAsset([
				'operation' => $eOperation,
				'asset' => $eOperationAsset['asset'],
				'amount' => $eOperationAsset['amount'],
				'mode' => $eOperationAsset['mode'],
			]);

			self::create($eOperationAssetNew);

			$eOperation['cOperationAsset']->append($eOperationAssetNew);

		}

	}

	/**
	 * Les liens qu'une écriture réécrite doit reperdre : ceux que le champ du formulaire pilote.
	 *
	 * MATCH, DISPOSAL et SETTLEMENT sont les modes que createFromSelection() pose, et les seuls que le
	 * champ puisse déplacer ou retirer. ADD dit qu'une dépense a augmenté la valeur brute de la fiche et
	 * interdit de toute façon de toucher à l'écriture ; AMORTIZATION désigne un mouvement que le
	 * produit a calculé — dotation, quote-part de subvention, reprise — et n'appartient pas à la saisie.
	 *
	 * L'élément conserve les liens épargnés : ils comptent encore dans amountLeftToAttachToAsset().
	 * Les liens retirés sont rendus, pour que createFromSelection() reconnaisse celui qu'elle repose.
	 */
	public static function deleteFormDriven(Operation $eOperation): \Collection {

		$cOperationAsset = OperationAsset::model()
			->select(OperationAsset::getSelection())
			->whereOperation($eOperation)
			->getCollection();

		$cOperationAssetKept = new \Collection();
		$cOperationAssetDeleted = new \Collection();

		foreach($cOperationAsset as $eOperationAsset) {

			if(in_array($eOperationAsset['mode'], [OperationAsset::MATCH, OperationAsset::DISPOSAL, OperationAsset::SETTLEMENT]) === FALSE) {
				$cOperationAssetKept->append($eOperationAsset);
				continue;
			}

			$cOperationAssetDeleted->append($eOperationAsset);

			OperationAsset::model()
				->whereOperation($eOperationAsset['operation'])
				->whereAsset($eOperationAsset['asset'])
				->delete();

		}

		$eOperation['cOperationAsset'] = $cOperationAssetKept;

		return $cOperationAssetDeleted;

	}

	/**
	 * Une de ces écritures fonde-t-elle la valeur d'une fiche (Operation::isLinkedToAssetAcquisition()) ?
	 *
	 * $lock pour la suppression d'un groupe, comme OperationLib::isValidated() : relue dans la transaction
	 * qui efface, une lecture verrouillante rend aussi le lien qu'un rattachement aurait validé depuis la
	 * lecture de la page, et retient celui qui arriverait pendant l'effacement.
	 */
	public static function hasAcquisitionByOperations(\Collection $cOperation, bool $lock = FALSE): bool {

		if($cOperation->empty()) {
			return FALSE;
		}

		$mOperationAsset = OperationAsset::model()
			->whereOperation('IN', $cOperation->getIds())
			->whereMode('IN', OperationAsset::ACQUISITION);

		if($lock) {
			$mOperationAsset->option('for-update');
		}

		return $mOperationAsset->exists();

	}

	/**
	 * Les liens d'un groupe d'écritures qu'on supprime.
	 *
	 * Rien ne les emportait : tant que toute écriture liée était intouchable, le cas ne pouvait pas
	 * se produire. Depuis que seuls les liens d'acquisition (ADD, MATCH) retiennent l'écriture, supprimer un groupe
	 * qui porte une dotation ou une écriture de sortie laisserait des liens pointant sur des
	 * écritures disparues, que amountLeftToAttach() sommerait encore et que la fiche afficherait.
	 */
	public static function deleteByOperations(\Collection $cOperation): void {

		if($cOperation->empty()) {
			return;
		}

		// La table n'a pas de clé propre : son identité est le couple (operation, asset), et c'est
		// par lui que chaque ligne se supprime.
		$cOperationAsset = OperationAsset::model()
			->select(['operation', 'asset'])
			->whereOperation('IN', $cOperation->getIds())
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			OperationAsset::model()
				->whereOperation($eOperationAsset['operation'])
				->whereAsset($eOperationAsset['asset'])
				->delete();

		}

	}
}
