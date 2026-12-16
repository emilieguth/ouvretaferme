<?php
namespace proof;

/**
 * Les documents rattachés directement à une immobilisation (IM-1), sans passer par une écriture : la
 * carte grise d'un véhicule, un acte. Un document de l'immobilisation n'est plus à rattacher (IM-4).
 */
class AssetLib extends AssetCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['proof', 'asset'];
	}

	public static function exists(Proof $eProof, \asset\Asset $eAsset): bool {

		return Asset::model()
			->whereProof($eProof)
			->whereAsset($eAsset)
			->exists();

	}

	/**
	 * Les documents de l'immobilisation, du dernier déposé au premier, comme la liste des justificatifs.
	 * Un justificatif mis à la corbeille garde son lien, qu'une restauration lui rend.
	 */
	public static function getByAsset(\asset\Asset $eAsset): \Collection {

		return Asset::model()
			->select(Asset::getSelection())
			->whereAsset($eAsset)
			->where(new ProofModel()->whereId(new \Sql('m1.proof'))->whereStatus(Proof::ACTIVE)->existsSql())
			->getCollection()
			->sort(['proof' => ['createdAt' => SORT_DESC]]);

	}

	/**
	 * Pour chacune de ces immobilisations, indexé par fiche, le nombre de ses documents que l'expert
	 * peut ouvrir et celui des documents dont le fichier n'est pas conservé, que l'onglet de la fiche
	 * montre encore : un justificatif à la corbeille ne compte nulle part, un fichier effacé ne vaut
	 * pas carte grise (arbitrage du 2026-10-17).
	 */
	public static function countByAssets(\Collection $cAsset): array {

		$counts = array_fill_keys($cAsset->getIds(), ['proofs' => 0, 'erased' => 0]);

		if($cAsset->empty()) {
			return $counts;
		}

		$mProofActive = fn() => new ProofModel()->whereId(new \Sql('m1.proof'))->whereStatus(Proof::ACTIVE);

		$cAssetProof = Asset::model()
			->select([
				'asset',
				'proofs' => new \Sql('SUM('.$mProofActive()->whereErasedAt(NULL)->existsSql().')', 'int'),
				'erased' => new \Sql('SUM('.$mProofActive()->whereErasedAt('!=', NULL)->existsSql().')', 'int'),
			])
			->whereAsset('IN', $cAsset)
			->where($mProofActive()->existsSql())
			->group('asset')
			->getCollection();

		foreach($cAssetProof as $eAssetProof) {
			$counts[$eAssetProof['asset']['id']] = $eAssetProof->extracts(['proofs', 'erased']);
		}

		return $counts;

	}

	/**
	 * Les justificatifs d'un bien ont une seule définition, celle de la recherche et de la vue
	 * « Immobilisations » : ses documents, puis ceux des groupes d'écritures qui le concernent, par les
	 * chemins de l'étiquette d'une écriture (`OperationLib::fillOperations()`, R-18), sur le groupe, sur
	 * l'opération bancaire dont il est issu ou qui a reçu sa ligne de caisse rapprochée, sur sa ligne de
	 * caisse. Chaque chemin part de la table de lien du justificatif (`<alias>1`, qui porte `proof`) et
	 * finit sur `asset`, joint pour que l'appelant puisse en lire l'identifiant comme la description :
	 * `$apply` reçoit le modèle et l'alias de cette table, et y pose sa corrélation, sa sélection ou son
	 * filtre.
	 */
	public static function getPathModels(string $alias, \Closure $apply): array {

		$on = fn(string $condition) => str_replace('@', $alias, $condition);

		$mDocument = new AssetModel()
			->join(new \asset\AssetModel(), $on('@1.asset = @2.id'));

		$mOperation = new OperationModel()
			->join(new \journal\OperationModel(), $on('@1.hash = @2.hash'))
			->join(new \journal\OperationAssetModel(), $on('@2.id = @3.operation'))
			->join(new \asset\AssetModel(), $on('@3.asset = @4.id'));

		$mCashflowOperation = new CashflowModel()
			->join(new \journal\OperationCashflowModel(), $on('@1.cashflow = @2.cashflow'))
			->join(new \journal\OperationModel(), $on('@2.operation = @3.id'))
			->join(new \journal\OperationModel(), $on('@3.hash = @4.hash'))
			->join(new \journal\OperationAssetModel(), $on('@4.id = @5.operation'))
			->join(new \asset\AssetModel(), $on('@5.asset = @6.id'));

		$mCashflowReconciliation = new CashflowModel()
			->join(new \bank\ReconciliationModel(), $on('@1.cashflow = @2.cashflow'))
			->join(new \journal\OperationModel(), $on('@2.accountingHash = @3.hash'))
			->join(new \journal\OperationAssetModel(), $on('@3.id = @4.operation'))
			->join(new \asset\AssetModel(), $on('@4.asset = @5.id'))
			->where($on('@2.source'), \bank\Reconciliation::CASH);

		$mCash = new CashModel()
			->join(new \cash\CashModel(), $on('@1.cash = @2.id'))
			->join(new \journal\OperationModel(), $on('@2.accountingHash = @3.hash'))
			->join(new \journal\OperationAssetModel(), $on('@3.id = @4.operation'))
			->join(new \asset\AssetModel(), $on('@4.asset = @5.id'));

		return [
			$apply($mDocument, $on('@2')),
			$apply($mOperation, $on('@4')),
			$apply($mCashflowOperation, $on('@6')),
			$apply($mCashflowReconciliation, $on('@5')),
			$apply($mCash, $on('@5')),
		];

	}

	/**
	 * Les justificatifs actifs de chaque bien, indexés par bien puis par justificatif, les biens dans
	 * l'ordre de leur numéro. Un groupe de plusieurs lignes sur le même bien rend la même paire plusieurs
	 * fois, que l'index réunit ; un justificatif de deux biens paraît sous chacun. Une subvention n'est
	 * pas un bien, comme dans `countAssets()` : ses justificatifs restent sur sa fiche, dans « Rattachés »
	 * et dans la recherche par son nom.
	 */
	public static function getProofsByAsset(\Search $search): array {

		$proofIds = NULL;

		// Les justificatifs trouvés se lisent à part : la recherche corrèle sur `m1.id`, qui désignerait
		// ici la table de lien et non le justificatif si elle était citée dans les chemins.
		if($search->notEmpty()) {

			$proofIds = ProofLib::applySearch(new ProofModel(), $search)
				->select(['id'])
				->whereStatus(Proof::ACTIVE)
				->getCollection()
				->getIds();

			if($proofIds === []) {
				return [];
			}

		}

		$models = self::getPathModels('m', fn(\ModuleModel $m, string $asset) => $m
			->select([
				'proofId' => new \Sql('m1.proof', 'int'),
				'assetId' => new \Sql($asset.'.id', 'int')
			])
			->where($asset.'.isGrant', FALSE)
			->where(new ProofModel()->whereId(new \Sql('m1.proof'))->whereStatus(Proof::ACTIVE)->existsSql())
			->where('m1.proof', 'IN', $proofIds, if: $proofIds !== NULL));

		$proofs = [];

		foreach($models as $model) {
			foreach($model->getCollection() as $eLink) {
				$proofs[$eLink['assetId']][$eLink['proofId']] = TRUE;
			}
		}

		ksort($proofs);

		return $proofs;

	}

	/**
	 * Un justificatif de deux biens ne compte qu'une fois (décision du 2026-10-16).
	 */
	public static function countProofs(array $proofsByAsset): int {

		$proofs = [];

		foreach($proofsByAsset as $proofsOfAsset) {
			$proofs = array_merge($proofs, array_keys($proofsOfAsset));
		}

		return count(array_unique($proofs));

	}

	/**
	 * Une subvention se range parmi les fiches d'immobilisation sans être un bien.
	 */
	public static function countAssets(): int {

		return \asset\Asset::model()
			->whereIsGrant(FALSE)
			->count();

	}

	/**
	 * Les premiers biens documentés, que montre la carte « Immobilisations », chacun avec son nombre de
	 * justificatifs.
	 */
	public static function getPreview(array $proofsByAsset): \Collection {

		$proofsByAsset = array_slice($proofsByAsset, 0, ProofSetting::FOLDER_PREVIEW, TRUE);

		$cAsset = self::getAssets(array_keys($proofsByAsset));

		foreach($cAsset as $eAsset) {
			$eAsset['proofs'] = count($proofsByAsset[$eAsset['id']]);
		}

		return $cAsset;

	}

	/**
	 * Une page de la vue « Immobilisations » : les biens dans l'ordre de leur numéro, et sous chacun ses
	 * justificatifs, du dernier déposé au premier. La page se compte en lignes, un justificatif de deux
	 * biens y prenant deux lignes.
	 */
	public static function getByPage(array $proofsByAsset, int $page, \Search $search, \Collection $cFolder, array $waitingProof): \Collection {

		if($proofsByAsset === []) {
			return new \Collection();
		}

		$ranks = array_flip(Proof::model()
			->select(['id'])
			->whereId('IN', array_keys(array_replace(...array_values($proofsByAsset))))
			->sort([
				'createdAt' => SORT_DESC,
				'id' => SORT_DESC
			])
			->getCollection()
			->getIds());

		$links = [];

		foreach($proofsByAsset as $assetId => $proofsOfAsset) {

			$proofIds = array_keys($proofsOfAsset);
			usort($proofIds, fn(int $proofId1, int $proofId2) => $ranks[$proofId1] <=> $ranks[$proofId2]);

			foreach($proofIds as $proofId) {
				$links[] = [$assetId, $proofId];
			}

		}

		$links = array_slice($links, $page * ProofSetting::PROOFS_PER_PAGE, ProofSetting::PROOFS_PER_PAGE);

		$cProof = Proof::model()
			->select(Proof::getSelection())
			->whereId('IN', array_unique(array_column($links, 1)))
			->getCollection(index: 'id');

		ProofLib::fillList($cProof, $search, $cFolder, $waitingProof);

		$cAsset = self::getAssets(array_unique(array_column($links, 0)));

		foreach($cAsset as $eAsset) {
			$eAsset['cProof'] = new \Collection();
		}

		foreach($links as [$assetId, $proofId]) {
			$cAsset[$assetId]['cProof'][$proofId] = $cProof[$proofId];
		}

		return $cAsset;

	}

	public static function countLinks(array $proofsByAsset): int {

		return array_sum(array_map(count(...), $proofsByAsset));

	}

	private static function getAssets(array $assetIds): \Collection {

		return \asset\Asset::model()
			->select(['id', 'description'])
			->whereId('IN', $assetIds)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les justificatifs proposés au rattachement direct à cette immobilisation (IM-3), comme depuis une
	 * écriture : sans recherche, aucun.
	 */
	public static function getProofs(\asset\Asset $eAsset, \Search $search, bool $expanded = FALSE): \Collection {

		if($search->get('text') === '') {
			return new \Collection();
		}

		$default = $expanded ? NULL : CandidateLib::getProofDefaultSql(NULL);

		$cProof = ProofLib::getAttachable(self::getLinkedSql($eAsset), $search, default: $default);

		CandidateLib::fillProofs($cProof, NULL);

		return $cProof;

	}

	public static function getLinkedSql(\asset\Asset $eAsset): \Sql {

		return new AssetModel()
			->whereAsset($eAsset)
			->whereProof(new \Sql('m1.id'))
			->existsSql();

	}

	/**
	 * Depuis le panneau de rattachement de l'immobilisation : les liens décochés se détachent, les
	 * justificatifs cochés s'y rattachent, ensemble.
	 */
	public static function attach(\Collection $cProofAsset, \Collection $cProofAssetDetach = new \Collection()): void {

		Asset::model()->beginTransaction();

			foreach($cProofAssetDetach as $eProofAsset) {
				self::delete($eProofAsset);
			}

			foreach($cProofAsset as $eProofAsset) {
				self::create($eProofAsset);
			}

		Asset::model()->commit();

	}

	/**
	 * Un document de l'immobilisation ne justifie aucune écriture : ses propositions de rattachement
	 * restent, ni le lien ni son retrait n'y touchent.
	 */
	public static function create(Asset $e): void {

		$e->expects(['proof', 'asset']);

		Asset::model()->beginTransaction();

			parent::create($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_ATTACH, $e);

		Asset::model()->commit();

	}

	public static function delete(Asset $e): void {

		$e->expects(['id', 'proof', 'asset']);

		Asset::model()->beginTransaction();

			parent::delete($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_DETACH, $e);

		Asset::model()->commit();

	}

	public static function deleteByProof(Proof $eProof): void {

		$cProofAsset = Asset::model()
			->select(['id', 'proof', 'asset'])
			->whereProof($eProof)
			->getCollection();

		foreach($cProofAsset as $eProofAsset) {
			self::delete($eProofAsset);
		}

	}

	/**
	 * Une immobilisation supprimée détache ses documents : ils restent dans la structure, et reviennent
	 * à rattacher (IM-7).
	 */
	public static function deleteByAsset(\asset\Asset $eAsset): void {

		$cProofAsset = Asset::model()
			->select(['id', 'proof', 'asset'])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cProofAsset as $eProofAsset) {
			self::delete($eProofAsset);
		}

	}

}
?>
