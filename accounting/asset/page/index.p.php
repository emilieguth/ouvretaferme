<?php
new \asset\AssetPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->quick(['description', 'acquisitionVat'], action: function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->e]
		);

		throw new ReloadLayerAction();

	}, validate: fn(string $property) => match($property) {
		'description' => ['canUpdate', 'acceptUpdate'],
		'acquisitionVat' => ['canUpdate', 'acceptUpdateAcquisitionVat'],
	})
	->getCreateElement(function($data) {

		return new \asset\Asset([
			'id' => NULL,
			'eOperation' => \journal\OperationLib::getByIdWithElements(INPUT('operation', 'int')),
			'eAssetInProgress' => \asset\AssetLib::getById(INPUT('assetInProgress')),
		]);

	})
	->create(function($data) {

		$data->eOperation = $data->e['eOperation'];

		$data->eAssetInProgress = $data->e['eAssetInProgress'];
		if(GET('assetInProgress')) {
			if($data->eAssetInProgress->empty() or $data->eAssetInProgress['status'] !== \asset\Asset::WAITING) {
				throw new NotExistsAction();
			}
		}

		// Références de durées
		$data->cAmortizationDuration = \company\AmortizationDurationLib::getAll();

		// Au livre, la durée fiscale ne se montre que pour un bien qui se déprécie (`RegisterUi`)
		$data->e['isAmortizableAccount'] = ($data->eOperation->notEmpty() and \asset\AmortizationLib::isAmortizableAccount($data->eOperation['accountLabel']));
		// Le libellé de la date suit le compte que l'écriture donne déjà à la fiche (`AssetUi::getAcquisitionDateLabel()`)
		$data->e['isGrant'] = ($data->eOperation->notEmpty() and \asset\AssetLib::isGrant($data->eOperation['accountLabel']));
		\asset\AssetLib::prepareFiscalAmortizationBefore($data->e, $data->eOperation);
		\asset\AssetLib::prepareAcquisitionVatForm($data->eStructure, $data->e, $data->eOperation->empty() ? NULL : $data->eOperation['date']);

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_CREATE,
			['asset' => $data->e]
		);

		if(\asset\AssetLib::isAsset($data->e['accountLabel'])) {
			throw new ReloadAction('asset', 'Asset::asset.created');
		} elseif(\asset\AssetLib::isGrant($data->e['accountLabel'])) {
			throw new ReloadAction('asset', 'Asset::grant.created');
		}

	})
	->update(function($data) {

		$data->eAssetInProgress = \asset\AssetLib::getById($data->e['assetInProgress']);

		// Références de durées
		$data->cAmortizationDuration = \company\AmortizationDurationLib::getAll();

		$data->e['isAmortizableAccount'] = \asset\AmortizationLib::isAmortizableAccount($data->e['accountLabel']);
		\asset\AssetLib::prepareFiscalAmortizationBefore($data->e);
		\asset\AssetLib::prepareAcquisitionVatForm($data->eStructure, $data->e, $data->e['acquisitionDate']);

		$data->isFiscal = FALSE;

		throw new ViewAction($data);

	}, addValidate: ['acceptUpdateAll'])
	->doUpdate(function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->e]
		);

		if(\asset\AssetLib::isAsset($data->e['accountLabel'])) {
			throw new ReloadAction('asset', 'Asset::asset.updated');
		} elseif(\asset\AssetLib::isGrant($data->e['accountLabel'])) {
			throw new ReloadAction('asset', 'Asset::grant.updated');
		}

	}, addValidate: ['acceptUpdateAll'])
	// Le formulaire de la modification, réduit à ce que la sortie fiscale d'un bien sorti demande encore
	->update(function($data) {

		$data->eAssetInProgress = new \asset\Asset();
		$data->cAmortizationDuration = \company\AmortizationDurationLib::getAll();

		$data->e['isAmortizableAccount'] = \asset\AmortizationLib::isAmortizableAccount($data->e['accountLabel']);
		\asset\AssetLib::prepareFiscalAmortizationBefore($data->e);

		$data->isFiscal = TRUE;

		throw new ViewAction($data, ':update');

	}, propertiesUpdate: \asset\AssetLib::getPropertiesUpdateFiscal(), page: 'updateFiscal', validate: ['canUpdate', 'acceptUpdateFiscal'])
	->doUpdateProperties('doUpdateFiscal', \asset\AssetLib::getPropertiesUpdateFiscal(), function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->e]
		);

		throw new ReloadAction('asset', 'Asset::asset.updated');

	}, validate: ['canUpdate', 'acceptUpdateFiscal'])
	->post('query', function($data) {

		$data->isSalePrefilled = FALSE;

		// Rattachement d'une subvention : le jeu de candidats n'est pas celui du rattachement à une
		// écriture — il exclut les subventions, les biens non amortissables, et ceux que cette
		// subvention finance déjà.
		if(GET('action') === 'allocate') {

			$eAsset = \asset\AssetLib::getById(GET('grant'));

			if($eAsset->empty()) {
				throw new NotExistsAction();
			}

			$data->cAsset = \asset\AllocationLib::getAllocatableAssets($eAsset, INPUT('query'));

			throw new ViewAction($data);

		}

		// Le champ d'une ligne de charge à la saisie : les biens qui peuvent en recevoir le frais, à la date de la ligne
		if(GET('action') === 'expense') {

			$data->cAsset = \asset\ExpenseLib::getAssetsForQuery(new Search([
				'query' => INPUT('query'),
				'date' => \journal\Operation::POST('date', 'date'),
			]));

			throw new ViewAction($data);

		}

		// Le champ du formulaire de saisie : le jeu de candidates se déduit du compte de la ligne, sans
		// que l'utilisateur ait à qualifier son rattachement. Sur un compte de produit de cession, les
		// biens cessibles ; partout ailleurs, ceux dont la valeur brute n'est pas encore justifiée.
		if(GET('action') === 'write') {

			// Sur la créance de cession, les cessions du tiers de la ligne dont la TVA attend son règlement
			if(\account\AccountLabelLib::isFromClass(GET('accountLabel'), \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS)) {

				$data->cAsset = \asset\AssetLib::getSettleable(\thirdParty\ThirdPartyLib::getById(POST('thirdParty')), INPUT('query'));

				throw new ViewAction($data, ':querySettlement');

			}

			// La date de la ligne, que la saisie depuis l'opération bancaire transmet : le taux dont la vente se
			// préremplit en dépend (`AssetLib::getForDisposalProduct()`).
			$search = new Search([
				'accountLabel' => GET('accountLabel'),
				'query' => INPUT('query'),
				'date' => \asset\Asset::GET('date', 'endedDate'),
			]);

			$isDisposalProduct = \asset\AssetLib::isDisposalProduct(GET('accountLabel'));

			// Sous l'opération bancaire seule (`OperationWriteUi::getAssetField()`), le choix de la fiche préremplit la vente : sa règle et son taux de TVA
			$data->isSalePrefilled = ($isDisposalProduct and GET('sale') === '1');

			if($isDisposalProduct) {

				$data->cAsset = \asset\AssetLib::getForDisposalProduct($data->eStructure, $search);

				// La ligne demande alors la date d'accord de l'assureur, à la date que la fiche garde ou sinon à celle de
				// l'opération bancaire (`AssetLib::buildIndemnity()`)
				foreach($data->cAsset as $eAsset) {
					$eAsset['isIndemnityDateAsked'] = ($search->get('date') !== NULL and \asset\AssetLib::isIndemnityDateAsked($eAsset, $search->get('date')));
				}

			} else {
				$data->cAsset = \asset\AssetLib::getAll($search)->find(fn($e) => $e->amountLeftToAttach() > 0);
			}

			throw new ViewAction($data);

		}

		$search = new Search([
			'accountLabel' => GET('accountLabel'),
			'query' => INPUT('query'),
			'excludedAssetIds' => array_filter(array_map(intval(...), explode(',', POST('excludedAssets')))),
		]);

		$data->cAsset = match(POST('mode')) {
			\journal\OperationAsset::MATCH => \asset\AssetLib::getAll($search)->find(fn($e) => $e->amountLeftToAttach() > 0),
			\journal\OperationAsset::ADD => \asset\AssetLib::getAll($search)->find(fn($e) => $e->acceptAttach()),
			\journal\OperationAsset::DISPOSAL => \asset\AssetLib::getForDisposalProduct($data->eStructure, $search),
			default => \asset\AssetLib::getAll($search),
		};

		throw new ViewAction($data);

	})
	->doDelete(function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_DELETE,
			['asset' => $data->e]
		);

		// Supprimée depuis sa propre fiche, l'immobilisation n'a plus d'écran où revenir : recharger l'URL
		// courante redemanderait la fiche qui vient de disparaître. Le registre est le lieu qui la
		// contenait, ouvert sur l'onglet qui la listait.
		if(POST('origin') === 'asset') {

			if($data->e->isInProgress()) {
				$tab = 'inProgress';
			} else if(\asset\AssetLib::isGrant($data->e['accountLabel'])) {
				$tab = 'grant';
			} else {
				$tab = 'asset';
			}

			throw new RedirectAction(\structure\StructureUi::urlAssets($data->eStructure).'?tab='.$tab.'&success=asset\\Asset::asset.deleted');

		}

		throw new ReloadAction('asset', 'Asset::asset.deleted');

	})
;

new \asset\AssetPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->read('/immobilisation/{id}', function($data) {

		// Le plan se calcule avant de choisir l'onglet : c'est lui qui dit si l'onglet a lieu d'être,
		// une fiche reprise après la fin de son plan n'ayant aucune période à montrer.
		$data->e['table'] = $data->e['isGrant'] ? \asset\AmortizationLib::computeGrantTable($data->e) : \asset\AmortizationLib::computeTable($data->e);

		// « VNC fin » : la valeur nette comptable, comme au registre. Une subvention n'a ni valeur résiduelle ni
		// dépréciation, sa fin de segment est déjà ce qui reste à reprendre.
		foreach($data->e['table'] as $position => $period) {
			$data->e['table'][$position]['netValue'] = $data->e['isGrant'] ? (float)$period['endValue'] : \asset\DepreciationLib::getNetValueAtPeriodEnd($data->e, $period);
		}
		$data->e['hasReintegrated'] = \asset\AmortizationLib::hasReintegrated($data->e, $data->e['table']);
		$data->e['hasReintegratedDeducted'] = \asset\AmortizationLib::hasReintegratedDeducted($data->e, $data->e['table']);
		$data->e['realPassage'] = \asset\AssetLib::getRealPassage($data->e, $data->eStructure['cFinancialYear'], $data->e['table']);

		$data->e['canProof'] = $data->eStructure->canProof();

		\asset\AssetLib::prepareValueVat($data->eStructure, $data->e);

		$data->e['nExpense'] = \asset\ExpenseLib::countByAsset($data->e);

		$data->tab = \asset\AssetUi::getTab($data->e, GET('tab'));

		if($data->tab === \asset\AssetUi::TAB_EXPENSE) {

			$data->e['expenses'] = \asset\ExpenseLib::getByAsset($data->e);

			if($data->e['canProof']) {
				\proof\OperationLib::fillOperations(\asset\ExpenseLib::getOperations($data->e['expenses']), onEveryLine: TRUE);
			}

		}

		$data->e['canExpense'] = new \asset\Expense(['asset' => $data->e])->assertCreate();
		$data->e['canDelete'] = $data->e->assertDelete();

		// Les deux questions de la route `allocation:create` : l'état de la subvention et le droit d'écrire
		$data->e['canAllocate'] = (
			$data->e->acceptAllocate() and
			new \asset\Allocation(['grant' => $data->e])->assertCreate()
		);

		$data->e['cOperation'] = ($data->tab === \asset\AssetUi::TAB_OPERATION)
			? \journal\OperationLib::getByIds($data->e['cOperationAsset']->getColumnCollection('operation'))
			: new Collection();

		if($data->e['canProof']) {

			\proof\OperationLib::fillOperations($data->e['cOperation']);

			$data->e['cProofAsset'] = \proof\AssetLib::getByAsset($data->e);

		}

		$data->nOperation = $data->e['cOperationAsset']->count();

		$data->e['eAssetCounterpart'] = \asset\AssetLib::getContributionCounterpart($data->e);

		// Le menu propose la reprise selon ce qu'il reste au compte 29 et la place que laisse le plan
		// initial : deux calculs, donc la page et non l'UI.
		$data->e['recoverableAmount'] = \asset\DepreciationLib::getRecoverableAmount(
			$data->e,
			$data->eStructure['eFinancialYear']
		);

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		// Un mouvement du compte 29 se décide sur l'exercice affiché, et seulement s'il est ouvert
		$data->e['canDepreciate'] = (
			$data->e->acceptDepreciate() and
			new \asset\Depreciation(['asset' => $data->e, 'financialYear' => $eFinancialYear, 'way' => \asset\Depreciation::DOTATION])->assertCreate()
		);

		$data->e['canRecover'] = (
			$data->e->acceptRecover() and
			new \asset\Depreciation(['asset' => $data->e, 'financialYear' => $eFinancialYear, 'way' => \asset\Depreciation::RECOVERY])->assertCreate()
		);

		$data->e['hasAncillary'] = (
			$eFinancialYear->acceptAncillaryResult() and
			$data->e->acceptAncillary($eFinancialYear)
		);

		if($data->e['hasAncillary']) {

			$data->e['eAncillary'] = \asset\AncillaryLib::getByAsset($data->e, $eFinancialYear);

			$data->e['canUpdateAncillary'] = (
				new \asset\Ancillary(['asset' => $data->e, 'financialYear' => $eFinancialYear])->assertCreate() and
				\asset\AncillaryLib::getCategories($eFinancialYear, $data->e['eAncillary']) !== []
			);

		}

		// Les biens financés, avec leur taux de subventionnement
		if($data->e['isGrant']) {

			$data->e['cAllocation'] = \asset\AllocationLib::getByGrant($data->e);

			foreach($data->e['cAllocation'] as $eAllocation) {
				$eAllocation['rate'] = \asset\AllocationLib::getRate($eAllocation);
				$eAllocation['canDelete'] = $eAllocation->assertDelete();
			}

		}

		if($data->e->isInProgress() and $data->e['status'] === \asset\Asset::ENDED) {
			$data->e['asset'] = \asset\AssetLib::getByInProgress($data->e);
		}

		$eFinancialYearDisposal = \asset\AssetLib::getDisposalFinancialYear($data->e);

		if($data->e['status'] === \asset\Asset::SOLD and $data->e['disposalReason'] === \asset\Asset::SALE) {
			\asset\AssetLib::prepareSale($data->e, $eFinancialYearDisposal);
		}

		\asset\AssetLib::prepareSummary($data->e, $eFinancialYearDisposal);

		$data->e['eFinancialYearDisposal'] = $eFinancialYearDisposal;

		$data->e['disposalExemption'] = \asset\AssetLib::getFiscalExemption($data->eStructure, $eFinancialYearDisposal, $data->e['disposalFiscal']);

		// Les boutons de l'exonération mènent à la saisie des recettes et à l'année de création : les questions de
		// leurs routes, et seulement sur la fiche, où l'utilisateur revient voir le taux
		if($data->e['disposalExemption'] !== []) {
			$data->e['disposalExemption'] = \taxReturn\ExemptionLib::applyLinks($data->e['disposalExemption'], $data->eStructure, $eFinancialYearDisposal);
		}

		throw new ViewAction($data);

	});

new \asset\AssetPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->applyElement(function($data, \asset\Asset $e) {
		\asset\AssetLib::prepareSale($e, \asset\AssetLib::getDisposalFinancialYear($e));
	})
	->read('sale', function($data) {

		if($data->e['vatRate'] !== NULL) {
			$data->vatRate = $data->e['vatRate'];
		} else {
			$data->vatRate = \asset\AssetLib::getSaleVatRateDefault($data->eStructure, $data->e, $data->e['endedDate']);
		}

		$data->saleOperations = \asset\AssetLib::getSaleOperationsForAsset($data->e, $data->vatRate);

		throw new ViewAction($data);

	}, addValidate: ['canWrite', 'acceptSale'])
	->write('calculateSale', function($data) {

		$vatRate = (POST('vatRate') === '') ? NULL : POST('vatRate', 'float');

		$data->saleOperations = \asset\AssetLib::getSaleOperationsForAsset($data->e, $vatRate);

		throw new ViewAction($data);

	}, addValidate: ['acceptSale'])
	->write('doSale', function($data) {

		\asset\AssetLib::sell($data->e, $_POST);

		\securing\LogLib::createByValues(\securing\LogSetting::ASSET_SALE, ['asset' => $data->e]);

		$success = '&success=asset\\Asset::sold';

		if(POST('origin') === 'closing' and POST('originFinancialYear', 'int')) {

			throw new RedirectAction(
				\structure\StructureUi::urlConnected('/financialYear/:close', $data->eStructure)
				.'&id='.POST('originFinancialYear', 'int')
				.'&tab='.\financialYear\ClosingLib::PHASE_INVENTORY
				.$success
			);

		}

		throw new RedirectAction(
			\structure\StructureUi::urlConnected('/immobilisation/'.$data->e['id'], $data->eStructure)
			.$success
		);

	}, addValidate: ['acceptSale']);

new \asset\AssetPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	$data->eAsset = \asset\AssetLib::getById(REQUEST('id'))->validate();

})
	// La fiche lue ci-dessus sert aussi d'élément aux actions, qui sinon la reliraient par `getById()`
	->getElement(fn($data) => $data->eAsset)
	->read('dispose', function($data) {

		// Revenir ici sur un bien déjà sorti, par le bouton précédent ou par un signet, ne doit pas
		// rendre une 404 : la cession a eu lieu, sa fiche la raconte. Le contrôle reste entier sur
		// doDispose, qui est le seul à écrire.
		if($data->eAsset->acceptDispose() === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/immobilisation/'.$data->eAsset['id'], $data->eStructure));
		}

		$cFinancialYearOpen = $data->eStructure['cFinancialYear']->find(fn($eFinancialYear) => $eFinancialYear->isClosed() === FALSE);

		if(\financialYear\HasVatLib::prepare($data, \financialYear\HasVatLib::getMissing($data->eStructure, $cFinancialYearOpen), 'disposal')) {
			throw new ViewAction($data, 'financialYear/hasVat:panel');
		}

		// L'écriture de produit déjà rattachée, quand on arrive ici juste après l'avoir saisie : elle
		// donne le prix et la date, et surtout elle prouve que le produit est comptabilisé, ce que le
		// panneau doit dire au lieu de réclamer une saisie qui vient d'avoir lieu.
		$data->cOperationSold = \asset\AssetLib::getDisposalProducts($data->eAsset);

		// Les autres biens vendus par le même groupe d'écritures et pas encore sortis : l'enchaînement
		// mène sur le premier, le panneau nomme les suivants.
		$data->cAssetOtherPending = \asset\AssetLib::getOtherPendingDisposals(
			$data->eAsset,
			$data->cOperationSold->getColumn('hash')
		);

		// L'acquéreur est déjà connu quand la vente est passée en comptabilité : le champ du panneau
		// le reprend plutôt que de le faire ressaisir, sans écraser celui que la fiche porterait déjà.
		// Cherché sur le groupe entier et pas sur la seule ligne de produit, le tiers étant posé au
		// rapprochement bancaire, donc sur la ligne 512.
		if($data->eAsset['thirdParty']->empty()) {

			$eThirdParty = \journal\OperationLib::getThirdPartyByHashes($data->cOperationSold->getColumn('hash'));

			if($eThirdParty->notEmpty()) {
				$data->eAsset['thirdParty'] = $eThirdParty;
			}

		}

		// Le panneau propose d'écrire la vente dès qu'un exercice ouvert l'écrit à la cession : à
		// l'engagement, ou quand sa TVA est due à la livraison. La date saisie tranche ensuite. L'exigibilité
		// change au 1er janvier 2027 pour l'option pour les débits seule (`AssetSetting::SALE_DEBITS_OPTION_CLOSED_FROM`) :
		// sur un exercice à cheval, elle se lit aussi au premier jour, une cession de la fin 2026 restant due à la livraison.
		$data->isSaleOnDisposal = $cFinancialYearOpen->find(fn($eFinancialYear) => (
			$eFinancialYear->isAccrualEnabled() or
			\asset\AssetLib::isSaleChargeableOnDelivery($data->eAsset, $eFinancialYear, $eFinancialYear['endDate']) or
			\asset\AssetLib::isSaleOnDebits($data->eAsset, $eFinancialYear['startDate'])
		))->notEmpty();

		// Encaissée avant sa cession, une vente dont la TVA est due à la livraison ne se cède pas avant cet
		// encaissement : la date du panneau en porte la borne, que `Asset::endedDate.beforeSale` garde au POST.
		$dateSold = max($data->cOperationSold->getColumn('date') ?: [NULL]);

		$eFinancialYearSold = ($dateSold !== NULL) ? \financialYear\FinancialYearLib::getOpenFinancialYearByDate($dateSold) : new \financialYear\FinancialYear();

		$data->dateSoldMin = (
			$dateSold !== NULL and
			\asset\AssetLib::isSaleChargeableOnDelivery($data->eAsset, $eFinancialYearSold, $dateSold)
		) ? $dateSold : NULL;

		// L'exercice dont le champ prend ses bornes, et dont il lit aussi les motifs et les titres. Sans aucun exercice
		// qui reçoive la sortie, le panneau dit qu'il faut créer l'exercice suivant, et `doDispose` reste refusé par
		// `Asset::endedDate.closed`.
		$eFinancialYearDisposal = \asset\AssetLib::getFinancialYearForDisposal($data->eStructure['eFinancialYear']);

		$data->eAsset['eFinancialYearDisposal'] = $eFinancialYearDisposal;

		\asset\AssetLib::prepareValueVat($data->eStructure, $data->eAsset);

		if($eFinancialYearDisposal->empty()) {

			\asset\AssetLib::prepareSummary($data->eAsset, \asset\AssetLib::getDisposalFinancialYear($data->eAsset));

			throw new ViewAction($data, ':disposeClosed');

		}

		$data->endedDateRange = ($data->dateSoldMin !== NULL)
			? \asset\AssetLib::getEndedDateRange($eFinancialYearDisposal, $eFinancialYearSold, $data->dateSoldMin)
			: NULL;

		// La date dont le panneau s'ouvre, et dont le taux proposé se lit : la règle change au 1er janvier 2027
		// (`AssetSetting::SALE_UNDEDUCTED_EXEMPTION_CLOSED_FROM`), et `calculateDispose` le relit à chaque date saisie.
		// Elle se prend entre les bornes du champ : le jour ou l'encaissement, quand ils tombent hors de l'exercice,
		// ouvriraient le panneau sur une date que le champ refuse et liraient les motifs sur un autre exercice.
		[$endedDateMin, $endedDateMax] = $data->endedDateRange ?? [$eFinancialYearDisposal['startDate'], $eFinancialYearDisposal['endDate']];

		$data->endedDateDefault = min(max($dateSold ?? \Clock::date(), $endedDateMin), $endedDateMax);

		// Les motifs se lisent sur l'exercice de cette date, celui dont `Asset::endedDate.withdrawalCompany` lit la
		// forme juridique, et le JS lit ceux qui demandent un montant ou un tiers plutôt que de redéfinir la règle.
		$eFinancialYearDefault = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($data->endedDateDefault);
		$disposalReasons = \asset\AssetLib::getDisposalReasons($eFinancialYearDefault, $data->eAsset);

		$data->eAsset['disposalReasons'] = $disposalReasons;
		$data->eAsset['disposalAmountReasons'] = \asset\AssetLib::filterDisposalReasons($disposalReasons, fn(string $disposalReason) => \asset\AssetLib::acceptDisposalAmount($disposalReason));
		$data->eAsset['disposalAmountRequiredReasons'] = \asset\AssetLib::filterDisposalReasons($disposalReasons, fn(string $disposalReason) => \asset\AssetLib::requireDisposalAmount($disposalReason));
		$data->eAsset['disposalThirdPartyReasons'] = \asset\AssetLib::filterDisposalReasons($disposalReasons, fn(string $disposalReason) => \asset\AssetLib::acceptDisposalThirdParty($disposalReason));
		$data->eAsset['disposalInKindReasons'] = \asset\AssetLib::filterDisposalReasons($disposalReasons, fn(string $disposalReason) => \asset\AssetLib::isDisposalInKind($disposalReason));

		// Le compte des titres d'un apport se propose au 261, qui suppose un lien durable avec la société (décision 3)
		$data->eAsset['eAccountTitles'] = \account\AccountLib::askByClass(\account\AccountSetting::PARTICIPATING_INTERESTS_CLASS);
		$data->eAsset['acceptDisposalTitles'] = \asset\AssetLib::acceptDisposalTitles($data->eAsset, $eFinancialYearDefault);

		$data->amountSoldDefault = \asset\AssetLib::getAmountSoldDefault($data->eAsset);

		$data->vatRateDefault = \asset\AssetLib::getSaleVatRateDefault($data->eStructure, $data->eAsset, $data->endedDateDefault);

		// Le champ du taux, pour une vente que le panneau n'écrit pas et qui n'a pas de taux proposé : la date
		// saisie dit ensuite s'il s'affiche (`calculateDispose`).
		$data->isVatRateAsked = (
			$data->cOperationSold->empty() and
			\asset\AssetLib::getSaleVatRateCashAccounting($data->eStructure, $data->eAsset, $data->endedDateDefault) === NULL
		);

		\asset\AssetLib::prepareSummary($data->eAsset, \asset\AssetLib::getDisposalFinancialYear($data->eAsset));

		$data->eAsset['cGrantAllocatable'] = \asset\AllocationLib::getAllocatableGrants($data->eAsset);

		foreach($data->eAsset['cGrantAllocatable'] as $eGrant) {
			$eGrant['remainingAmount'] = \asset\AllocationLib::getRemainingAmount($eGrant);
		}

		throw new ViewAction($data);

	})
	->write('calculateDispose', function($data) {

		$disposalReason = \asset\AssetLib::buildDisposalReason($data->eAsset, $_POST);

		// L'exigibilité de la TVA et l'écriture à la cession se lisent avec le motif, qu'un apport ou un retrait change
		$data->eAsset['disposalReason'] = $disposalReason;

		$acceptAmount = ($disposalReason !== NULL and \asset\AssetLib::acceptDisposalAmount($disposalReason));
		$requireAmount = ($disposalReason !== NULL and \asset\AssetLib::requireDisposalAmount($disposalReason));

		$data->cOperationSold = \asset\AssetLib::getDisposalProducts($data->eAsset);

		$date = \util\DateLib::isValid(POST('endedDate')) ? POST('endedDate') : \Clock::date();

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, \financialYear\FinancialYearLib::getByDate($date));

		$fw->validate();

		$data->hasVat = \structure\ConfigurationLib::getHasVatByDate($data->eStructure, $date);

		// La vente de titres est exonérée (`AssetLib::isSaleTaxable()`) : le panneau n'en demande ni n'en écrit la
		// TVA, comme chez une structure non assujettie, et dit seulement l'exonération à une structure assujettie.
		$data->hasSaleVat = ($data->hasVat and $data->eAsset->isFinancial() === FALSE);
		$data->isVatExemptSentence = ($data->hasVat and $data->eAsset->isFinancial());
		$data->isFinancial = $data->eAsset->isFinancial();
		$data->productClass = $data->eAsset->getDisposalProductClass();

		$eFinancialYearSale = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($date);
		$isChargeableOnDelivery = \asset\AssetLib::isSaleChargeableOnDelivery($data->eAsset, $eFinancialYearSale, $date);
		$data->isSaleOnDisposal = \asset\AssetLib::isSaleOnDisposal($data->eAsset, $date);

		$data->eAsset['cOperationSold'] = $data->cOperationSold;
		$data->eAsset['eFinancialYearSale'] = $eFinancialYearSale;
		$data->eAsset['isSaleChargeableOnDelivery'] = $isChargeableOnDelivery;
		$data->acceptSaleOperation = $data->eAsset->acceptSaleOnDisposal($disposalReason);
		$data->saleOperation = ($data->acceptSaleOperation and POST('saleOperation', 'bool'));

		// L'apport et le retrait n'ont pas de oui / non : leur pièce s'écrit à la sortie, sauf au livre des recettes
		$data->isDisposalInKind = \asset\AssetLib::isDisposalInKind($disposalReason);
		$data->isDisposalInKindWritten = \asset\AssetLib::isDisposalInKindWritten($data->eAsset, $eFinancialYearSale);
		$data->isDisposalInKindVatRateAsked = \asset\AssetLib::isDisposalInKindVatRateAsked($data->eAsset, $eFinancialYearSale);
		$data->acceptDisposalTitles = \asset\AssetLib::acceptDisposalTitles($data->eAsset, $eFinancialYearSale);

		// La simulation prend le taux de la vente que le panneau écrira, comme `doDispose`, pour que le
		// reversement proposé soit celui de la sortie. Tant que le taux est vide, elle fait comme si la vente
		// ne s'écrivait pas : sa construction refuserait le champ pendant la saisie.
		$saleSimulated = ($data->saleOperation and POST('vatRate') !== '');

		// Un prix laissé au nominal proposé suit la part cédée : tout ce qui suit lit le prix que le panneau va
		// afficher, et non celui de la saisie précédente.
		$disposedValue = \asset\AssetLib::getDisposedValue($data->eAsset, $_POST);

		$data->amountSoldDefault = ($data->cOperationSold->empty() and $disposalReason === \asset\Asset::SALE)
			? \asset\AssetLib::getAmountSoldDefault($data->eAsset, $disposedValue)
			: NULL;
		$data->amountSoldRender = \asset\AssetLib::isAmountSoldDefaultRender($_POST, $data->amountSoldDefault);

		$amountSold = $data->amountSoldRender ? (string)$data->amountSoldDefault : POST('amountSold');
		$input = ['amountSold' => $amountSold] + $_POST;

		if(
			($disposalReason !== NULL and $requireAmount === FALSE)
			or $amountSold
		) {

			$data->eAsset['cAllocationPending'] = \asset\AllocationLib::getPendingFromInput($data->eAsset, $input);

			$data->cOperation = ($disposedValue === NULL)
				? \asset\AssetLib::dispose($data->eAsset, $input, simulate: TRUE, sale: $saleSimulated)
				: \asset\AssetLib::disposePartially($data->eAsset, $disposedValue, $input, simulate: TRUE, sale: $saleSimulated);

			// Sur la simulation, même vide : au livre des recettes, la sortie n'écrit pas d'OD, et le défaut se
			// calcule sans elle.
			$data->vatReversal = \asset\AssetLib::getVatReversalProposed($data->eAsset, $input, $saleSimulated, $data->cOperation, \asset\AssetLib::getDisposedRatio($data->eAsset, $disposedValue));

		} else {
			$data->cOperation = new Collection();
			$data->vatReversal = NULL;
		}

		// À l'engagement, la sortie écrit l'indemnité d'un sinistre à la date d'accord de l'assureur, que le panneau
		// demande dès qu'un montant est saisi. Ce motif n'exige pas de montant, la simulation a donc toujours construit
		// sur la fiche la date de sortie et l'indemnité qu'elle lit.
		$data->isIndemnityDateAsked = ($disposalReason === \asset\Asset::LOSS and \asset\AssetLib::isIndemnityWrittenOnDisposal($data->eAsset));
		$data->isIndemnityEntered = ($disposalReason === \asset\Asset::LOSS and var_filter($amountSold, 'float') > 0.0);

		$data->disposal = \asset\AssetLib::getDisposalResult(
			$data->cOperation,
			$disposalReason,
			($acceptAmount and ($requireAmount or $amountSold !== '')) ? var_filter($amountSold, 'float') : NULL
		);

		// La fiche sortie en mémoire par la simulation, comme la liasse la classera une fois enregistrée. La
		// valeur nette fiscale se compare à la valeur nette comptable que montre le résultat, absent sans écriture.
		$data->disposalFiscal = \asset\AssetLib::getFiscalDisposal($data->eAsset, $eFinancialYearSale);
		$data->fiscalNetValue = \asset\AssetLib::getFiscalNetValue($data->disposalFiscal, $data->cOperation->empty() ? NULL : $data->disposal['netValue']);
		$data->fiscalNetValueCalculation = \asset\AssetLib::getFiscalNetValueCalculation($data->disposalFiscal, $eFinancialYearSale);
		$data->disposalExemption = \asset\AssetLib::getFiscalExemption($data->eStructure, $eFinancialYearSale, $data->disposalFiscal);

		// Le panneau n'offre aucun bouton, mais ne promet la saisie depuis la fiche qu'à qui pourra la faire
		if($data->disposalExemption !== []) {
			$data->disposalExemption = \taxReturn\ExemptionLib::applyLinks($data->disposalExemption, $data->eStructure, $eFinancialYearSale);
		}

		$data->vatReversalRender = \asset\AssetLib::isVatReversalRender($_POST, $data->vatReversal);

		// Ce qui rend la TVA due à la cession, que le bandeau énonce : l'option pour les débits, sinon
		// l'affectation du bien à l'activité non agricole sur l'exercice de la cession.
		$data->isVatOnDebits = ($isChargeableOnDelivery and \asset\AssetLib::isSaleOnDebits($data->eAsset, $date));
		$data->eAncillarySale = ($isChargeableOnDelivery and $data->isVatOnDebits === FALSE)
			? \asset\AncillaryLib::getByAsset($data->eAsset, $eFinancialYearSale)
			: new \asset\Ancillary();
		$data->eFinancialYearSale = $eFinancialYearSale;

		// Sans vente écrite à la cession, la consigne suit le taux proposé, et celui que le panneau
		// demande quand il n'en propose aucun. Un apport ou un retrait prend toujours le taux saisi.
		$vatRateSale = ($data->isSaleOnDisposal === FALSE and $data->isDisposalInKind === FALSE)
			? \asset\AssetLib::getSaleVatRateCashAccounting($data->eStructure, $data->e, $date)
			: NULL;

		if($vatRateSale === NULL and POST('vatRate') !== '') {
			$vatRateSale = POST('vatRate', 'float');
		}

		// L'indemnité d'un bien détruit ou volé est hors du champ de la TVA (BOI-TVA-BASE-10-10-50 § 310)
		if($disposalReason === \asset\Asset::LOSS) {
			$vatRateSale = NULL;
		}

		$data->isVatRateAsked = (
			$disposalReason === \asset\Asset::SALE and
			$data->hasSaleVat and
			$data->cOperationSold->empty() and
			\asset\AssetLib::isSaleVatRateAsked($data->eAsset, $date)
		);

		$data->vatRateSale = $vatRateSale;
		$data->vatRateDefault = \asset\AssetLib::getSaleVatRateDefault($data->eStructure, $data->e, $date);
		$data->vatRateRender = \asset\AssetLib::isSaleVatRateRender($_POST, $data->vatRateDefault);
		$data->isSaleWithoutDefaultVat = \asset\AssetLib::isSaleWithoutDefaultVat($data->e);

		$data->isSaleExemptionClosed = \asset\AssetLib::isSaleExemptionClosed($data->e, $date);

		// L'exercice de l'indemnité : celui de la date d'accord quand la sortie l'écrit, une fois la date saisie, et
		// sinon celui de la sortie, l'écriture se saisissant alors depuis l'opération bancaire
		if($data->isIndemnityDateAsked) {
			$eFinancialYearIndemnity = \util\DateLib::isValid(POST('indemnityDate'))
				? \financialYear\FinancialYearLib::getOpenFinancialYearByDate(POST('indemnityDate'))
				: new \financialYear\FinancialYear();
		} else {
			$eFinancialYearIndemnity = $eFinancialYearSale->empty() ? $data->eStructure['eFinancialYear'] : $eFinancialYearSale;
		}

		$data->isCashReceipts = ($eFinancialYearSale->empty() ? $data->eStructure['eFinancialYear'] : $eFinancialYearSale)->isCashReceipts();

		// Le produit déjà comptabilisé : plus d'écritures à proposer à la saisie, ce serait le
		// dupliquer, et plus de consigne à afficher.
		if(
			$amountSold and $data->cOperationSold->empty() and
			(
				($disposalReason === \asset\Asset::SALE and ($data->isSaleOnDisposal === FALSE or $data->saleOperation)) or
				$data->isDisposalInKindWritten
			) and
			($data->hasSaleVat === FALSE or $vatRateSale !== NULL)
		) {

			$saleOperations = \asset\AssetLib::getSaleOperations(
				$eFinancialYearSale->empty() ? $data->eStructure['eFinancialYear'] : $eFinancialYearSale,
				var_filter($amountSold, 'float'),
				$data->hasSaleVat ? $vatRateSale : NULL,
				new \asset\AssetUi()->getTranslation($disposalReason).' '.$data->e['description'],
				$isChargeableOnDelivery,
				$disposalReason,
				// Le compte saisi, que la sortie refusera hors des 26 et 27 (`AssetLib::buildTitles()`)
				(POST('titlesAccount') !== '') ? POST('titlesAccount') : \account\AccountSetting::PARTICIPATING_INTERESTS_CLASS,
				$data->productClass
			);

			$data->cOperationSell = $saleOperations['sale'];
			$data->cOperationSettlement = $saleOperations['settlement'];

		} else if(
			$data->isIndemnityEntered and
			$data->cOperationSold->empty() and
			$data->eAsset->hasSaleOperation() and
			$eFinancialYearIndemnity->notEmpty()
		) {

			// À l'engagement, l'écriture que la sortie créera, à la date d'accord de l'assureur. Sinon, celle à saisir
			// depuis l'opération bancaire, en 512 / 757 : l'indemnité n'a pas de TVA, donc rien d'exigible à la sortie.
			$saleOperations = \asset\AssetLib::getSaleOperations(
				$eFinancialYearIndemnity,
				var_filter($amountSold, 'float'),
				NULL,
				new \asset\AssetUi()->getSaleDocument($disposalReason).' '.$data->e['description'],
				FALSE,
				$disposalReason
			);

			$data->cOperationSell = $saleOperations['sale'];
			$data->cOperationSettlement = $saleOperations['settlement'];

		} else {

			$data->cOperationSell = new Collection();
			$data->cOperationSettlement = new Collection();

		}

		$data->disposalReason = $disposalReason;

		throw new ViewAction($data);

	})
	->write('doDispose', function($data) {

		$fw = new FailWatch();

		if(\util\DateLib::isValid(POST('endedDate'))) {
			\financialYear\HasVatLib::check($data->eStructure, \financialYear\FinancialYearLib::getByDate(POST('endedDate')));
		}

		$fw->validate();

		$data->eAsset['cOperationSold'] = \asset\AssetLib::getDisposalProducts($data->eAsset);
		$data->eAsset['eFinancialYearSale'] = \util\DateLib::isValid(POST('endedDate'))
			? \financialYear\FinancialYearLib::getOpenFinancialYearByDate(POST('endedDate'))
			: new \financialYear\FinancialYear();
		$data->eAsset['isSaleChargeableOnDelivery'] = (
			\util\DateLib::isValid(POST('endedDate')) and
			\asset\AssetLib::isSaleChargeableOnDelivery($data->eAsset, $data->eAsset['eFinancialYearSale'], POST('endedDate'))
		);

		$sale = (POST('saleOperation', 'bool') and $data->eAsset->acceptSaleOnDisposal(\asset\AssetLib::buildDisposalReason($data->eAsset, $_POST)));

		$disposedValue = \asset\AssetLib::disposeFromInput($data->eAsset, $_POST, $sale);

		// La sortie est journalisée ici plutôt que dans AssetLib : dispose() sert aussi à la simulation
		// du panneau (simulate: TRUE), qui n'écrit rien et n'a rien à raconter.
		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_DISPOSE,
			['asset' => $data->eAsset, 'partial' => $disposedValue !== NULL]
		);

		if($sale and $data->eAsset['disposalReason'] === \asset\Asset::SALE) {
			\securing\LogLib::createByValues(\securing\LogSetting::ASSET_SALE, ['asset' => $data->eAsset]);
		}

		$success = '&success=asset\\'.($disposedValue === NULL ? 'Asset::disposed' : 'Asset::disposedPartially');

		// Ouverte depuis le contrôle de clôture, la cession y rend la main : l'utilisateur y traite une
		// liste, et l'envoyer sur la fiche du bien lui fait perdre les points qui restent.
		if(POST('origin') === 'closing' and POST('originFinancialYear', 'int')) {

			throw new RedirectAction(
				\structure\StructureUi::urlConnected('/financialYear/:close', $data->eStructure)
				.'&id='.POST('originFinancialYear', 'int')
				.'&tab='.\financialYear\ClosingLib::PHASE_INVENTORY
				.$success
			);

		}

		// Pas un ReloadAction : il recharge l'URL courante, qui est celle de ce panneau quand on y arrive
		// depuis une écriture. Le bien étant sorti, acceptDispose() la refuse et on tombe sur une 404
		// juste après avoir réussi. La fiche est de toute façon le bon endroit où atterrir.
		throw new RedirectAction(
			\structure\StructureUi::urlConnected('/immobilisation/'.$data->eAsset['id'], $data->eStructure)
			.$success
		);

	}, addValidate: ['acceptDispose'])
	->write('unattach', function($data) {

		$eOperation = \journal\OperationLib::getById(POST('operation'));

		if($eOperation->isNotLinkedToAsset()) {
			throw new NotExpectedAction('Unable to dissociate an operation not linked to asset');
		}

		$eOperationAsset = \journal\OperationAssetLib::getByOperationAndAsset($eOperation, $data->e);

		if($eOperationAsset->empty()) {
			throw new NotExpectedAction('Unable to dissociate an operation not linked to this asset');
		}

		$eOperationAsset->validate('acceptUnattach');

		$fw = new FailWatch();

		\asset\AssetLib::unattach($eOperation, $data->e);

		$fw->validate();

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UNATTACH,
			['operation' => $eOperation, 'asset' => $data->e]
		);

		if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {
			$success = 'Asset::grantUnattached';
		} else {
			$success = 'Asset::unattached';
		}

		throw new ReloadAction('asset', $success);

	});

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->post('getRecommendedDuration', function($data) {

		$data->cAmortizationDuration = \company\AmortizationDurationLib::getAll();
		$data->isAmortizable = \asset\AmortizationLib::isAmortizableAccount(POST('accountLabel'));

		throw new ViewAction($data);

	})
;

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
	// Recalculée depuis la base, comme l'enregistrement la recalculera : le formulaire d'affectation ne
	// transmet que la cession désignée et le montant de chaque ligne 462.
	->post('calculateVatFlip', function($data) {

		$data->cAsset = \asset\AssetLib::getVatFlipsFromInput($_POST);

		throw new ViewAction($data);

	})
	->post('calculateSaleFromCashflow', function($data) {

		$eCashflow = \bank\CashflowLib::getById(POST('id'));

		if($eCashflow->empty()) {
			throw new VoidAction();
		}

		$data->cOperation = \asset\AssetLib::getSaleFromCashflowInput($eCashflow, $data->eStructure['eFinancialYear'], $_POST);
		$data->isIndemnity = \asset\AssetLib::isIndemnityFromCashflowInput($data->eStructure['eFinancialYear'], $_POST);

		throw new ViewAction($data);

	})
;

new \journal\OperationPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
	->read('attach', function($data) {

		$data->e = \journal\OperationLib::getByIdWithElements($data->e['id']);

		// La fiche appariée par le contrôle de clôture, quand le panneau s'ouvre depuis lui : une
		// suggestion, jamais un rattachement fait — le formulaire reste à valider.
		$data->eAssetSuggested = GET('asset') ? \asset\AssetLib::getById(GET('asset')) : new \asset\Asset();

		// La date d'accord de l'assureur, que le choix d'une fiche sinistrée montre ensuite (`selectAsset`)
		$data->e['isIndemnityDateAsked'] = ($data->eAssetSuggested->notEmpty() and \asset\AssetLib::isIndemnityDateAsked($data->eAssetSuggested, $data->e['date']));
		$data->e['indemnityDate'] = $data->eAssetSuggested->empty() ? $data->e['date'] : ($data->eAssetSuggested['indemnityDate'] ?? $data->e['date']);

		throw new ViewAction($data);

	}, addValidate: ['acceptAttachAsset'])
	->read('selectAsset', function($data) {

		$eAsset = \asset\AssetLib::getById(GET('asset'));

		if($eAsset->empty()) {
			throw new VoidAction();
		}

		$mode = GET('mode');
		if(in_array($mode, \journal\OperationAsset::model()->getPropertyEnum('mode')) === FALSE) {
			throw new VoidAction();
		}

		$data->eAsset = $eAsset;
		$data->mode = $mode;
		$data->isIndemnityDateAsked = ($mode === \journal\OperationAsset::DISPOSAL and \asset\AssetLib::isIndemnityDateAsked($eAsset, $data->e['date']));
		$data->indemnityDate = $eAsset['indemnityDate'] ?? $data->e['date'];

		// Seule une justification est bornée par ce qui reste à justifier sur la fiche : une dépense
		// complémentaire l'augmente, un produit de cession et une dotation n'y touchent pas. Les
		// plafonner par un reste toujours nul posait un montant de zéro sur une cession.
		$data->amountMax = ($mode === \journal\OperationAsset::MATCH)
			? min($data->e->amountLeftToAttachToAsset(), $eAsset->amountLeftToAttach())
			: $data->e->amountLeftToAttachToAsset();

		throw new ViewAction($data);

	})
	->write('doAttach', function($data) {

		$fw = new FailWatch();

		// Pas de court-circuit sur une immobilisation absente : le VoidAction qui s'y trouvait renvoyait
		// une réponse muette, et valider le formulaire sans choisir de fiche ne montrait rien. build()
		// lève asset.empty, dont le message existe déjà et que le nom rattache au champ.
		$eOperationAsset = new \journal\OperationAsset();
		$eOperationAsset->build(['mode', 'asset', 'operation', 'amount'], \journal\OperationAssetLib::getAttachInput($data->e, $_POST));

		$fw->validate();

		\asset\AssetLib::attach($eOperationAsset, $_POST);

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_ATTACH,
			['operation' => $data->e]
		);


		if(\asset\AssetLib::isGrant($data->e['accountLabel'])) {
			throw new ReloadAction('asset', 'Asset::grantAttached');
		}

		throw new ReloadAction('asset', 'Asset::attached');

	}, addValidate: ['acceptAttachAsset'])
?>
