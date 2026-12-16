<?php
$getProof = function(mixed $id): \proof\Proof {

	$eProof = \proof\ProofLib::getById($id, \proof\Proof::getSelection());

	if($eProof->empty()) {
		throw new NotExistsAction('Proof');
	}

	\proof\ProofLib::fillLinks(new Collection([$eProof]));
	\proof\ProofLib::fillVatRequired(new Collection([$eProof]));
	\proof\ProofLib::fillDocumented(new Collection([$eProof]));
	\proof\SuggestionLib::fillProofs(new Collection([$eProof]));
	\proof\ProofLib::fillFolders(new Collection([$eProof]), \proof\FolderLib::getAll());

	return $eProof;

};

$prepareRead = function(\stdClass $data): void {

	\proof\ProofLib::fillLinks(new Collection([$data->e]));
	\proof\ProofLib::fillVatRequired(new Collection([$data->e]));
	\proof\ProofLib::fillDocumented(new Collection([$data->e]));
	\proof\ProofLib::fillSales(new Collection([$data->e]));
	\proof\BankStatementLib::fillProof($data->e, $data->eStructure->canManageAccounting());

	$data->e['installmentsWithSettled'] = \proof\SuggestionLib::getInstallmentsWithSettled($data->e);
	$data->e['installmentsSettled'] = ($data->e['installmentsWithSettled'] === NULL) ? 0 : count(array_filter(array_column($data->e['installmentsWithSettled'], 'settled')));

	$data->e['tab'] = \proof\ProofLib::getTab($data->e);
	$data->e['coverage'] = \proof\CandidateLib::getCoverage($data->e);
	\proof\ProofLib::fillPurgeDates(new Collection([$data->e]));
	\proof\SuggestionLib::fillProofs(new Collection([$data->e]));
	\proof\ProofLib::fillLoans(new Collection([$data->e]));
	\proof\ProofLib::fillAssociate($data->e);

	if($data->e['duplicateOf']->notEmpty()) {
		$data->e['duplicateOf'] = \proof\ProofLib::getById($data->e['duplicateOf']['id'], \proof\Proof::getSelection());
	}

	if($data->e['invoicing']->notEmpty()) {
		$data->e['invoicing'] = \invoicing\InvoicingLib::getById($data->e['invoicing']['id'], ['id', 'number', 'createdAt', 'seller' => ['name']]);
	}

	if($data->e['email']->notEmpty()) {
		$data->e['email'] = \proof\EmailLib::getById($data->e['email']['id'], ['fromName', 'fromEmail', 'subject', 'createdAt']);
	}

	$data->e['vat'] = \proof\ProofLib::getVat($data->e);
	$data->e['autoLiquidationDue'] = \proof\WritingLib::getAutoLiquidationDue($data->e);
	$data->e['eOperationCharge'] = ($data->e['attached'] and $data->e['isVatRequired'] and $data->e['vat'] !== 0.0) ? \proof\WithoutProofLib::getChargeOperation($data->e) : new \journal\Operation();

	$data->e['eThirdPartyRetained'] = $data->e->assertCorrectProperty('thirdParty') ? \proof\ProofLib::getThirdPartyRetained($data->e) : new \thirdParty\ThirdParty();

	// Les écritures d'une opération rattachée changent après le rattachement : leur désaccord avec le tiers
	// de la pièce se relit à chaque affichage
	$cThirdPartyCashflow = $data->e['attached'] ? \proof\WritingLib::getThirdPartiesByCashflow($data->e) : new Collection();

	$data->e['cThirdPartyCashflow'] = ($cThirdPartyCashflow->count() === 1 and $cThirdPartyCashflow->first()->is($data->e['thirdParty'])) ?
		new Collection() :
		$cThirdPartyCashflow;

	$eFinancialYearJournal = \proof\WritingLib::getFinancialYearForJournal($data->e, $data->eStructure['eFinancialYear']);

	$data->e['isWritable'] = \proof\WritingLib::isWritable($data->eStructure, $data->e, $eFinancialYearJournal);

	// Au livre, le rapprochement d'un justificatif n'écrit aucune écriture : seul son règlement y entre, par la banque ou par l'import du cahier
	$data->e['cashReceiptsUnmatched'] = ($eFinancialYearJournal->isCashReceipts() and $data->e['linked'] === 0);
	$data->e['eOperationDocumented'] = \proof\WritingLib::getOperationByNumber($data->e);

	$data->acceptStorage = \proof\ProofLib::acceptStorage($data->eStructure);
	$data->acceptRead = $data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ);

	// La porte de vat.p.php, qui la pose deux fois : une structure qui a cessé d'être assujettie garde ses
	// demandes, dont la page ne s'ouvre plus. Son autre garde, canObserveAccounting(), est celle de canRead()
	$data->e['isDeclarationOpen'] = (
		$data->e['cDeclarationProof']->notEmpty() and
		\structure\ConfigurationLib::getConfigurationForDate($data->eStructure, 'hasVat', $data->eStructure['eFinancialYear']['startDate']) !== FALSE
	);

};

// Les fichiers du justificatif, que disent la rangée « Fichier » de la fiche et sa fenêtre (`ProofUi::getPreviewPanel()`)
$preparePreview = function(\stdClass $data): void {

	\proof\ProofLib::fillFiles(new Collection([$data->e]));

};

/**
 * L'historique de la fiche (`HistoryLib::getByProof()`). Il ne nomme qui a fait chaque geste qu'à qui gère la
 * comptabilité, comme le journal des actions (décidé le 2026-11-29) : un accès restreint lit l'événement et sa date.
 */
$prepareHistory = function(\stdClass $data): void {

	// Les groupes d'écritures du tableau « Rapprochement » (`$prepareLinks`). Sans rapprochement à montrer, le
	// justificatif n'en a aucun, et les poser ne lit rien
	if($data->links === FALSE) {
		\proof\ProofLib::fillOperationGroups($data->e);
	}

	$data->e['history'] = \proof\HistoryLib::getByProof($data->e, $data->eStructure->canManageAccounting());

};

/**
 * Ce qui est rattaché, puis les candidates, qui ne se lisent que pour le rapprochement manuel, ouvert sur
 * la fiche d'un justificatif qu'on peut rattacher (`ProofUi::getReadLinks()`). Un justificatif déjà
 * rapproché le garde fermé, le lien sous ses rapprochements l'ouvre (`&attach=1`) : on y vient alors
 * pour un rapprochement de plus, et le bloc reste ouvert après chacun (décidé le 2026-10-31).
 */
$prepareLinks = function(\stdClass $data): void {

	\proof\ProofLib::fillOperationGroups($data->e);
	\proof\ProofLib::fillOperationsDocumented($data->e);

	// La colonne des écritures se titre comme celle de la liste des opérations bancaires (`\bank\CashflowUi`)
	$data->e['isCashReceipts'] = $data->eStructure['eFinancialYear']->isCashReceipts();

	$data->e['attachOpen'] = (
		$data->e->assertAttach() and
		($data->e['linked'] === 0 or $data->attach)
	);

	if($data->e['attachOpen'] === FALSE) {
		return;
	}

	$search = \proof\ProofLib::getSearch('');

	$data->e['ratable'] = \proof\CandidateLib::isRatable($data->e);

	$cashflowIds = \proof\SuggestionLib::getTargetIds($data->e['cSuggestion'], \proof\Suggestion::CASHFLOW);
	$cashIds = \proof\SuggestionLib::getTargetIds($data->e['cSuggestion'], \proof\Suggestion::CASH);
	$hashes = \proof\SuggestionLib::getTargetIds($data->e['cSuggestion'], \proof\Suggestion::OPERATION);

	// Une structure sans cahier de caisse ni exercice en comptabilité n'a rien à chercher dans ces cibles
	$data->e['targets'] = array_keys(array_filter([
		'cashflow' => TRUE,
		'cash' => \cash\RegisterLib::getActive()->notEmpty(),
		'operation' => \financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->isAccounting())->notEmpty(),
	]));

	// Revenue par la flèche d'un élément ouvert d'ici, la fiche reprend l'onglet, les recherches et les lignes cochées
	// qu'on y avait laissés ; un onglet absent de cette structure retombe sur Banque
	$data->e['attachState'] = \proof\CandidateLib::getAttachState();

	if(in_array($data->e['attachState']['proofTab'], $data->e['targets'], TRUE) === FALSE) {
		$data->e['attachState']['proofTab'] = 'cashflow';
	}

	$hasCash = in_array('cash', $data->e['targets']);
	$hasOperation = in_array('operation', $data->e['targets']);

	$cCashflow = \proof\CashflowLib::getCandidates($data->e, $search, $cashflowIds);
	$cCash = $hasCash ? \proof\CashLib::getCandidates($data->e, $search, $cashIds) : new Collection();
	$cOperation = $hasOperation ? \proof\OperationLib::getCandidates($data->e, $search, $hashes) : new Collection();

	$data->e['candidatesHidden'] = [
		'cashflow' => \proof\CandidateLib::hasHidden($cCashflow),
		'cash' => \proof\CandidateLib::hasHidden($cCash),
		'operation' => \proof\CandidateLib::hasHidden($cOperation),
	];

	$data->cCashflow = \proof\CandidateLib::filterUntreated($cCashflow, FALSE);

	// Les opérations bancaires se lisent comme dans la liste des opérations (`CashflowUi::getChoice()`)
	\bank\CashflowLib::fillForChoice($data->eStructure, $data->cCashflow);
	\proof\CashflowLib::fillCashflows($data->cCashflow);

	$data->cCash = \proof\CandidateLib::filterUntreated($cCash, FALSE);
	$data->cOperation = \proof\CandidateLib::filterUntreated($cOperation, FALSE);

};

/**
 * La section des rapprochements de la fiche, quand elle existe (`ProofLib::hasReadLinks()`) : les
 * candidates, qui lisent la banque, la caisse et les écritures, ne partent que pour elle.
 */
$prepareReadLinks = function(\stdClass $data) use($prepareLinks): void {

	$data->cCashflow = new Collection();
	$data->cCash = new Collection();
	$data->cOperation = new Collection();

	$data->links = \proof\ProofLib::hasReadLinks($data->e);

	if($data->links) {
		$prepareLinks($data);
	}

};

$createElement = fn($data) => new \proof\Proof([
	'eStructure' => $data->eStructure,
]);

/**
 * La répartition des rapprochements (`ReconciliateLib::getWaitingIds()`) : les marques des lignes et le
 * bouton de la liste en dérivent. Sans le droit d'ouvrir leur page, ni marque ni bouton ne s'y rapportent.
 */
$readWaiting = fn(\structure\Structure $eStructure): array => $eStructure->canManageAccounting() ? \preaccounting\ReconciliateLib::getWaitingIds($eStructure) : \preaccounting\ReconciliateLib::WAITING_NONE;

/**
 * Un geste qui peut retirer une paire de la répartition (un justificatif rattaché, écarté, rangé ou
 * supprimé quitte la page des rapprochements, et libère l'opération qu'il occupait pour un autre
 * document) la lit avant et après son écriture : la réponse ne redessine que l'écart
 * (`ReconciliateUi::getRefresh()`).
 */
$readWaitingAfter = function(\stdClass $data) use($readWaiting): void {
	$data->waitingAfter = $readWaiting($data->eStructure);
};

/**
 * La recherche de la liste, que poste `ProofListQuery` avec chaque geste fait depuis elle. Un dépôt ne
 * poste que l'onglet qu'il montre (`$tab`), dont le tri par défaut range alors ses onglets.
 */
$getListSearch = fn(string $tab = 'todo'): \Search => \proof\ProofLib::getSearch(POST('search'), \proof\Proof::POST('nature', 'nature'), POST('sort'), POST('tab', \proof\ProofLib::VIEWS, $tab), POST('deposit', '?string'), POST('document', '?string'));

/**
 * La liste après un geste, et ses onglets recomptés quand `$tab` en nomme un. Le dépôt dit son onglet par
 * `tabs`, vide sur l'étagère des dossiers (`ProofDeposit.getShown()`), une ligne de la liste par `tab`
 * (`ProofListQuery`), qui poste aussi la recherche de la liste : les onglets et l'extrait de la ligne se
 * lisent sous elle, comme au rechargement. Le dépôt n'en poste aucune.
 */
$prepareList = function(\structure\Structure $eStructure, \proof\Proof $eProof, string $change, string $tab, array $waitingProof, ?string $recordChange) use($getListSearch): array {

	$search = $getListSearch(($tab === '') ? 'todo' : $tab);

	$position = NULL;
	$cProof = new Collection();
	$eProofRow = new \proof\Proof();
	$eProofRemoved = new \proof\Proof();

	$list = POST('list', 'bool');
	$cFolder = $list ? \proof\FolderLib::getAll() : new Collection();

	switch($change) {

		case 'create' :
			$position = $list ? \proof\DepositLib::getPosition($eProof) : NULL;
			if($position !== NULL) {
				$eProofRow = \proof\DepositLib::getRow($eProof, $search, $waitingProof);
			} else if($list) {
				$cProof = \proof\DepositLib::getList($cFolder, $waitingProof);
			}
			break;

		// Un fichier, une lecture ou un rattachement changent ce que la ligne lit en base : elle se relit
		case 'update' :
			$eProofRow = \proof\DepositLib::getRow($eProof, $search, $waitingProof);
			break;

		case 'delete' :
			if($list) {
				$cProof = \proof\DepositLib::getList($cFolder, $waitingProof);
			} else {
				$eProofRemoved = $eProof;
			}
			break;

	}

	return [
		'tab' => $tab,
		'tabShown' => \proof\ProofLib::getTabShown($tab),
		'tabs' => ($tab === '') ? [] : \proof\ProofLib::getTabs($search, $tab),
		// La fiche ne se redessine qu'au geste qui change l'un de ses faits (`ProofLib::hasRecordChanged()`) : une page
		// ajoutée ou retirée d'un fichier qui reste n'en change aucun (`$recordChange` à NULL). Elle garde son dépôt tel
		// que l'écran le montrait (`ProofDeposit.getShown()`) : la zone de dépôt qui a reçu le premier justificatif reste
		// ouverte jusqu'à « Terminé », et la fiche ne la double pas
		'record' => ($tab === '' or $recordChange === NULL or \proof\ProofLib::hasRecordChanged($recordChange) === FALSE) ? NULL : \proof\ProofLib::getRecord($eStructure, POST('recordDeposit', 'bool')),
		'position' => $position,
		'cProof' => $cProof,
		'cFolder' => $cFolder,
		'nPage' => $cProof->empty() ? 0 : $cProof->getFound() / \proof\ProofSetting::PROOFS_PER_PAGE,
		'eProofRow' => $eProofRow,
		// La liste qui montre la ligne, que `ProofListQuery` poste : le dépôt n'en poste aucune
		'rowTab' => POST('tab', \proof\ProofLib::VIEWS),
		'eProofRemoved' => $eProofRemoved,
		'search' => $search,
	];

};

/**
 * Après un rattachement ou un rejet depuis la fiche, la fiche relue telle que la vue la remplace, sans
 * l'aperçu, que ces gestes ne changent pas. Le rapprochement manuel reste ouvert même vide : qui vient
 * d'écarter une proposition cherche à la main (décidé le 2026-10-31).
 */
$prepareAttached = function(\stdClass $data, bool $attach) use($prepareRead, $prepareReadLinks): void {

	$data->e = \proof\ProofLib::getById($data->e['id'], \proof\Proof::getSelection());
	$data->attach = $attach;
	$prepareRead($data);

	$prepareReadLinks($data);

};

/**
 * Un lien par valeur cochée, chacun passé par `build()` sur le justificatif et sa cible. Une action
 * déclarée par `->post()` n'est pas liée à la page (`$this` y est indéfini) : les closures se
 * partagent par variable.
 */
$buildLinks = function(string $class, string $target, array $values, Closure $input): Collection {

	$c = new Collection();

	foreach(array_unique($values) as $value) {

		$e = new $class();
		$e->build(['proof', $target], $input($value), new \PropertyList('create'));

		$c[] = $e;

	}

	return $c;

};

/**
 * Depuis une ligne, la différence entre ses justificatifs à l'ouverture du panneau (`linked[]`, posé
 * sur chaque rattachement qui peut se détacher) et ceux cochés à la validation (`proof[]`) : un
 * rattachement décoché se détache, un justificatif coché qui n'y était pas se rattache, par le même
 * `attach()` que depuis le justificatif. Le client n'envoie que ce qu'il a vu ; le rattachement à
 * détacher est relu en base et repasse par ses droits. `$eLink` et `$cLink` portent un rattachement
 * bancaire, de caisse, d'écritures ou d'immobilisation : aucun module ne nomme les quatre, d'où un nom
 * métier, comme `$eElement` pour une vente ou une facture dans selling.
 */
$createLinks = function(\proof\Cashflow|\proof\Cash|\proof\Operation|\proof\Asset $eLink, string $target) use($buildLinks): void {

	$checked = POST('proof', 'array');
	$detached = array_diff(POST('linked', 'array'), $checked);

	$fw = new FailWatch();

	$targetValue = ($eLink instanceof \proof\Operation) ? $eLink['hash'] : $eLink[$target]['id'];

	$cLink = $buildLinks($eLink::class, $target, array_diff($checked, POST('linked', 'array')), fn($value) => ['proof' => $value, $target => $targetValue]);

	$cProofCashflowDetach = new Collection();
	$cProofCashDetach = new Collection();
	$cProofOperationDetach = new Collection();
	$cProofAssetDetach = new Collection();

	if($eLink instanceof \proof\Cashflow) {
		$cProofCashflowDetach = \proof\CashflowLib::getByCashflow($eLink['cashflow'])->find(fn($eProofCashflow) => in_array($eProofCashflow['proof']['id'], $detached));
	} else if($eLink instanceof \proof\Cash) {
		$cProofCashDetach = \proof\CashLib::getByCash($eLink['cash'])->find(fn($eProofCash) => in_array($eProofCash['proof']['id'], $detached));
	} else if($eLink instanceof \proof\Operation) {
		$cProofOperationDetach = \proof\OperationLib::getByHash($eLink['hash'])->find(fn($eProofOperation) => in_array($eProofOperation['proof']['id'], $detached));
	} else {
		$cProofAssetDetach = \proof\AssetLib::getByAsset($eLink['asset'])->find(fn($eProofAsset) => in_array($eProofAsset['proof']['id'], $detached));
	}

	$detachedCount = $cProofCashflowDetach->count() + $cProofCashDetach->count() + $cProofOperationDetach->count() + $cProofAssetDetach->count();

	// Les rattachements cochés dès l'ouverture : valider sans rien changer referme le panneau.
	if($cLink->empty() and $detachedCount === 0) {

		if($checked !== [] or POST('linked', 'array') !== []) {
			throw new ReloadAction();
		}

		\proof\Proof::fail('attach.empty');

	}

	$fw->validate();

	foreach($cProofCashflowDetach as $eProofCashflow) {
		$eProofCashflow->validate('canDelete', 'acceptDelete');
	}

	foreach($cProofCashDetach as $eProofCash) {
		$eProofCash->validate('canDelete', 'acceptDelete');
	}

	foreach($cProofOperationDetach as $eProofOperation) {
		$eProofOperation->validate('canDelete', 'acceptDelete');
	}

	foreach($cProofAssetDetach as $eProofAsset) {
		$eProofAsset->validate('canDelete', 'acceptDelete');
	}

	if($eLink instanceof \proof\Asset) {
		\proof\AssetLib::attach($cLink, $cProofAssetDetach);
	} else {
		\proof\ProofLib::attach(
			($eLink instanceof \proof\Cashflow) ? $cLink : new Collection(),
			($eLink instanceof \proof\Cash) ? $cLink : new Collection(),
			($eLink instanceof \proof\Operation) ? $cLink : new Collection(),
			$cProofCashflowDetach,
			$cProofCashDetach,
			$cProofOperationDetach
		);
	}

	$fw->validate();

	if($detachedCount === 0) {
		throw new ReloadAction('proof', 'Proof::attached', ['count' => $cLink->count()]);
	} else if($cLink->empty()) {
		throw new ReloadAction('proof', 'Proof::detached', ['count' => $detachedCount]);
	} else {
		throw new ReloadAction('proof', 'Proof::updated');
	}

};

/**
 * La réponse à une suppression, à la corbeille ou définitive, et à une proposition rattachée depuis la
 * liste quand le justificatif sort de l'onglet. La corbeille recharge l'écran d'où elle part, la fiche
 * comme la liste : la fiche montre le justificatif à la corbeille et sa restauration. Supprimé
 * définitivement depuis sa fiche, le justificatif n'existe plus, et on retourne à la liste. Depuis la
 * liste, la ligne s'efface sans recharger la page quand l'onglet tient sur une seule page : sinon une
 * ligne remonterait de la page suivante, et la liste vidée change l'en-tête. Une suppression définitive
 * sous une recherche change aussi le compte de l'omnibox. Un dossier, titré par année et non par mois,
 * se recharge, comme la vue « Immobilisations », titrée par bien. L'intertitre qui se vide est celui du tri posté
 * (`Proof::getPeriod()`), et rien ne se retire sous un tri sans intertitre.
 */
$remove = function(\stdClass $data, string $fqn, array $options = []) use($getListSearch): void {

	// Depuis la comparaison, rechargée elle se refuserait : le doublon qu'elle montre n'existe plus. Supprimé sans
	// corbeille, le justificatif comparé n'a plus de fiche, et la liste la remplace
	if(POST('origin') === 'compare') {

		$eProofCompared = new \proof\Proof(['id' => POST('compare', 'int')]);

		if($fqn === 'Proof::deleted' and $eProofCompared->is($data->e)) {
			throw new RedirectAction(\structure\StructureUi::urlProofs().'?success=proof\\'.$fqn);
		}

		throw new RedirectAction(\proof\ProofUi::url($eProofCompared).'&success=proof\\'.$fqn);

	}

	if($fqn === 'Proof::trashed') {
		throw new ReloadAction('proof', $fqn, $options);
	}

	if(POST('origin') === 'proof') {
		throw new RedirectAction(\structure\StructureUi::urlProofs().'?success=proof\\'.$fqn);
	}

	if(POST('origin') === 'list') {

		$data->tab = POST('tab', \proof\ProofLib::VIEWS, 'todo');
		$data->tabShown = \proof\ProofLib::getTabShown($data->tab);
		$search = $getListSearch();
		$data->search = $search;
		$eFolder = \proof\FolderLib::getListed($data->tab, POST('customFolder', 'int'));

		$cProof = (POST('page', 'int') === 0 and $data->tabShown !== 'folders') ? \proof\ProofLib::getByTab($data->tab, 0, $search, $eFolder) : new Collection();

		// La corbeille ou les rattachés vidés restent ouverts sur leur état vide, qui dit que le geste a
		// porté : rechargé, l'onglet disparaîtrait sous une adresse qui le nomme encore
		$data->emptied = (
			$cProof->empty() and
			POST('page', 'int') === 0 and
			$search->empty() and
			in_array($data->tab, \proof\ProofLib::TABS_HIDDEN_EMPTY, TRUE)
		);

		if(
			$data->emptied or (
				$cProof->notEmpty() and
				$cProof->getFound() <= \proof\ProofSetting::PROOFS_PER_PAGE and
				($data->tab !== 'trash' or $search->empty())
			)
		) {

			$data->fqn = $fqn;
			$data->fqnOptions = $options;
			$data->period = $data->e->getPeriod($search->getSort(), FALSE);
			$data->periodEmptied = (
				$data->period !== NULL and
				$cProof->find(fn(\proof\Proof $eProof) => $eProof->getPeriod($search->getSort(), FALSE) === $data->period)->empty()
			);
			$data->tabs = \proof\ProofLib::getTabs($search, $data->tab);

			// Un rangement ne change aucun fait de la fiche
			$recordChange = match($fqn) {
				'Proof::deleted' => 'delete',
				'Proof::purged' => 'purge',
				default => NULL,
			};
			// La liste qu'un geste vide n'a pas de zone de dépôt (`proof.v.php`) : la fiche dépose, sauf dans un dossier ouvert
			$data->record = ($recordChange === NULL or \proof\ProofLib::hasRecordChanged($recordChange) === FALSE) ? NULL : \proof\ProofLib::getRecord($data->eStructure, (new \proof\Proof()->acceptCreate() and \proof\ProofLib::isFolder($data->tab) === FALSE));

			throw new ViewAction($data);

		}

	}

	throw new ReloadAction('proof', $fqn, $options);

};

new \proof\ProofPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	->applyElement(function($data, \proof\Proof $e) use($readWaiting) {

		// Une correction se journalise avec ce qu'elle remplace (`ProofLib::logCorrect()`), que `build()` écrase
		$data->eOld = clone $e;

		\proof\ProofLib::fillLinks(new Collection([$e]));
		\proof\ProofLib::fillVatRequired(new Collection([$e]));
		\proof\ProofLib::fillDocumented(new Collection([$e]));

		// `doQuick` écrit avant d'appeler son action (`Module.php`) : la répartition d'avant le rangement
		// depuis la liste ne se lit qu'ici
		if(POST('property') === 'folder' and POST('origin') === 'list') {
			$data->waitingBefore = $readWaiting($data->eStructure);
		}

		// `acceptPayer()` lit le tiers de l'associé, et la validation passe avant les callbacks du quick
		if(POST('property') === 'payer') {
			\proof\ProofLib::fillAssociate($e);
		}

	})
	->getCreateElement($createElement)
	->create(function($data) {

		$data->acceptStorage = \proof\ProofLib::acceptStorage($data->eStructure);
		// `folder` porte la valeur d'un dossier fixe ou l'id d'un dossier libre (DL-2), `purchase` la vue
		// « Achats », qui donne le sens et ne range rien (AC-4)
		$data->eFolder = \proof\FolderLib::getById(GET('folder', 'int'));

		if(GET('purchase', 'bool')) {
			$data->folder = 'purchases';
		} else {
			$data->folder = $data->eFolder->empty() ? GET('folder', \proof\ProofLib::FOLDERS, '') : 'customFolder';
		}

		$data->readLocked = ($data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ) === FALSE);
		// Les CGU que le dépôt annonce nomment la lecture : un dépôt qui ne part pas à la lecture ne les montre pas
		$data->tosFeature = ($data->readLocked === FALSE and \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline()));
		// Une vente se dépose par erreur avec les achats, jamais dans un dossier
		$data->salesImport = (
			in_array($data->folder, ['', 'purchases'], TRUE) and
			\proof\ProofLib::hasSalesImport($data->eStructure)
		);

		throw new ViewAction($data);

	})
	/**
	 * Un fichier par requête (`ProofDeposit`) : un refus ne retient pas les autres (CL-33), et la
	 * réponse ne remplace que la ligne de ce fichier, désignée par `row`.
	 *
	 * `doCreate()` du cadriciel ne construit que sur `$_POST`, alors que le fichier arrive par
	 * `$_FILES` : `ProofLib::createDeposit()` construit l'un et l'autre, comme le dépôt de
	 * « Mes justificatifs ».
	 */
	->post('doCreate', function($data) use($createElement, $getProof, $prepareList, $readWaiting) {

		$data->row = POST('row', 'int');
		$data->page = POST('page', 'int');
		$data->attach = POST('attach', 'bool');

		// La cible se lit avant la création : un justificatif ne se crée pas pour une cible qui n'existe pas
		if($data->attach) {

			$data->target = POST('target', ['cashflow', 'cash', 'hash', 'asset'], fn() => throw new NotExpectedAction('Target'));
			$data->value = POST('value');

			if($data->target === 'cashflow') {

				$eCashflow = \bank\CashflowLib::getById(POST('value', 'int'));

				if($eCashflow->empty()) {
					throw new NotExistsAction('Cashflow');
				}

				$sign = \proof\CandidateLib::getCashflowSign($eCashflow);
				$data->operationAmount = $eCashflow['amount'];

			} else if($data->target === 'cash') {

				$eCash = \cash\CashLib::getById(POST('value', 'int'));

				if($eCash->empty()) {
					throw new NotExistsAction('Cash');
				}

				$sign = \proof\CandidateLib::getCashSign($eCash);
				$data->operationAmount = $eCash->getSignedAmountIncludingVat();

			} else if($data->target === 'asset') {

				if(\asset\AssetLib::getById(POST('value', 'int'))->empty()) {
					throw new NotExistsAction('Asset');
				}

				$sign = NULL;
				$data->operationAmount = NULL;

			} else {
				$sign = NULL;
				$data->operationAmount = NULL;
			}

		}

		$eProof = $createElement($data);
		$eProof->validate('canCreate', 'acceptCreate');

		$content = \proof\FileLib::getUploaded('content');

		$data->converted = \proof\FileLib::isHeif($content);

		$read = \proof\ProofLib::isReadAtDeposit($data->attach);

		$data->name = \proof\ProofLib::createDeposit($eProof, $content, $_POST, readDelay: POST('capture', 'bool') ? \proof\ProofSetting::READ_DELAY : 0, read: $read, purchase: POST('purchase', 'bool'));

		// Le dépôt qui part à la lecture accepte la dernière version des CGU, que la zone annonçait ; rangé
		// dans un dossier fixe, il ne se lit pas (`ProofLib::create()`), et sans l'offre qui la donne, il est
		// gardé sans être lu (`ReadLib::push()`)
		if(
			$read and
			$eProof['folder'] === NULL and
			$data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ)
		) {
			\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::PROOF);
		}

		if($data->page > 0) {
			$eProof->merge($getProof($eProof['id']));
			\proof\ProofLib::fillFiles(new Collection([$eProof]));
		}

		$data->e = $eProof;

		if($data->attach) {

			$cProof = new Collection([$getProof($eProof['id'])]);

			\proof\ProofLib::fillFiles($cProof);
			\proof\ProofLib::fillExcerpts($cProof, \proof\ProofLib::getSearch(''));
			\proof\CandidateLib::fillProofs($cProof, $sign);

			$data->e = $cProof->first();

			throw new ViewAction($data, path: ':doCreateAttach');

		}

		$data->list = $prepareList($data->eStructure, $eProof, $eProof['givenBack'] ? 'update' : 'create', POST('tabs', \proof\ProofLib::TABS, ''), $readWaiting($data->eStructure)['proof'], recordChange: 'create');

		throw new ViewAction($data);

	})
	/**
	 * La recherche d'un onglet : elle porte sur toutes les lignes candidates de la cible, et ne
	 * remplace que le corps de sa table.
	 */
	->read('candidates', function($data) {

		$data->target = GET('target', ['cashflow', 'cash', 'operation']);
		$data->expanded = GET('expanded', 'bool');

		$search = \proof\ProofLib::getSearch(GET('search'));
		$data->searching = ($search->get('text') !== '');

		\proof\SuggestionLib::fillProofs(new Collection([$data->e]));

		$data->e['ratable'] = \proof\CandidateLib::isRatable($data->e);

		$cashflowIds = \proof\SuggestionLib::getTargetIds($data->e['cSuggestion'], \proof\Suggestion::CASHFLOW);
		$cashIds = \proof\SuggestionLib::getTargetIds($data->e['cSuggestion'], \proof\Suggestion::CASH);
		$hashes = \proof\SuggestionLib::getTargetIds($data->e['cSuggestion'], \proof\Suggestion::OPERATION);

		// Les lignes cochées que la fiche reprend au retour d'un élément ouvert d'ici restent dans la recherche rejouée
		// (`ProofAttach.restore()`), si elles sont encore proposées
		$kept = GET('kept', ($data->target === 'operation') ? 'string[]' : 'int[]');

		$cTarget = match($data->target) {
			'cashflow' => \proof\CashflowLib::getCandidates($data->e, $search, $cashflowIds, $kept),
			'cash' => \proof\CashLib::getCandidates($data->e, $search, $cashIds, $kept),
			'operation' => \proof\OperationLib::getCandidates($data->e, $search, $hashes, $kept),
		};

		// La recherche porte sur tout et coupe elle-même sa liste : rien n'y est caché
		if($data->searching) {
			$data->cCandidate = $cTarget;
			$data->hidden = FALSE;
		} else {
			$data->cCandidate = \proof\CandidateLib::filterUntreated($cTarget, $data->expanded);
			$data->hidden = ($data->expanded === FALSE and \proof\CandidateLib::hasHidden($cTarget));
		}

		if($data->target === 'cashflow') {
			\bank\CashflowLib::fillForChoice($data->eStructure, $data->cCandidate);
			\proof\CashflowLib::fillCashflows($data->cCandidate);
		}

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptAttach'])
	/**
	 * Chaque ligne cochée devient un lien, construit par `build()` comme depuis l'autre sens, puis
	 * tout est écrit en une fois.
	 */
	->write('doAttach', function($data) use($buildLinks, $prepareAttached, $prepareHistory, $readWaiting, $readWaitingAfter) {

		$fw = new FailWatch();

		$cProofCashflow = $buildLinks(\proof\Cashflow::class, 'cashflow', POST('cashflow', 'array'), fn($value) => ['proof' => $data->e['id'], 'cashflow' => $value]);
		$cProofCash = $buildLinks(\proof\Cash::class, 'cash', POST('cash', 'array'), fn($value) => ['proof' => $data->e['id'], 'cash' => $value]);
		$cProofOperation = $buildLinks(\proof\Operation::class, 'hash', POST('hash', 'array'), fn($value) => ['proof' => $data->e['id'], 'hash' => $value]);

		if($cProofCashflow->empty() and $cProofCash->empty() and $cProofOperation->empty()) {
			\proof\Proof::fail('attach.empty');
		}

		$fw->validate();

		$data->waitingBefore = $readWaiting($data->eStructure);

		\proof\ProofLib::attach($cProofCashflow, $cProofCash, $cProofOperation);

		$fw->validate();

		$readWaitingAfter($data);
		$prepareAttached($data, TRUE);
		$prepareHistory($data);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptAttach'])
	/**
	 * « Rattacher » sur une ligne des opérations proposées : la proposition, relue en base tant
	 * qu'elle est ouverte, rattache sa seule opération, comme le bouton d'une ligne dans `doAttach`.
	 * Depuis la page des rapprochements, la page se recharge, comme après ses autres gestes : chacun y change le classement
	 * des autres paires.
	 */
	->write('doAccept', function($data) use($prepareAttached, $prepareHistory, $readWaiting, $readWaitingAfter) {

		$data->origin = POST('origin', ['read', 'reconciliate'], fn() => throw new NotExpectedAction('Origin'));

		$eSuggestion = \proof\SuggestionLib::getProposedById($data->e, POST('suggestion', 'int'));

		if($eSuggestion->empty()) {
			throw new NotExistsAction('Suggestion');
		}

		$fw = new FailWatch();

		[$cProofCashflow, $cProofCash, $cProofOperation] = \proof\SuggestionLib::buildLinks(new Collection([$eSuggestion]));

		$fw->validate();

		if($data->origin === 'reconciliate') {
			\proof\ProofLib::attach($cProofCashflow, $cProofCash, $cProofOperation);
			$fw->validate();
			throw new ReloadAction('proof', 'Proof::attached', ['count' => 1]);
		}

		$data->waitingBefore = $readWaiting($data->eStructure);

		\proof\ProofLib::attach($cProofCashflow, $cProofCash, $cProofOperation);

		$fw->validate();

		$readWaitingAfter($data);
		$prepareAttached($data, FALSE);
		$prepareHistory($data);

		throw new ViewAction($data, ':doAttach');

	}, validate: ['canWrite', 'acceptAttach'])
	->write('doReject', function($data) use($prepareAttached, $readWaiting, $readWaitingAfter) {

		$data->origin = POST('origin', ['read', 'reconciliate', \proof\Suggestion::CASHFLOW, \proof\Suggestion::CASH], fn() => throw new NotExpectedAction('Origin'));

		$data->eSuggestion = \proof\SuggestionLib::getProposedById($data->e, POST('suggestion', 'int'));

		if($data->eSuggestion->empty()) {
			throw new NotExistsAction('Suggestion');
		}

		if(
			in_array($data->origin, ['read', 'reconciliate'], TRUE) === FALSE and
			$data->origin !== $data->eSuggestion['source']
		) {
			throw new NotExpectedAction('Origin');
		}

		if($data->origin === 'reconciliate') {
			\proof\SuggestionLib::reject($data->eSuggestion);
			throw new ReloadAction('proof', 'Proof::rejected');
		}

		$data->waitingBefore = $readWaiting($data->eStructure);

		\proof\SuggestionLib::reject($data->eSuggestion);

		$readWaitingAfter($data);

		if($data->origin === 'read') {

			$prepareAttached($data, FALSE);

		} else {

			$data->eElement = match($data->origin) {
				\proof\Suggestion::CASHFLOW => \bank\CashflowLib::getById($data->eSuggestion['cashflow']['id']),
				\proof\Suggestion::CASH => \cash\CashLib::getById($data->eSuggestion['cash']['id']),
			};

			$data->remaining = match($data->origin) {
				\proof\Suggestion::CASHFLOW => \proof\SuggestionLib::getProposedByCashflow($data->eElement)->count(),
				\proof\Suggestion::CASH => \proof\SuggestionLib::getProposedByCash($data->eElement)->count(),
			};

		}

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptAttach'])
	->write('doDistinct', function($data) {

		$eDistinct = new \proof\Distinct([
			'proof' => $data->e,
		]);

		$fw = new FailWatch();

		$eDistinct->build(\proof\DistinctLib::getPropertiesCreate(), $_POST);

		$fw->validate();

		\proof\DistinctLib::createByProof($eDistinct);

		$fw->validate();

		throw new ReloadAction('proof', match($eDistinct['source']) {
			\proof\Distinct::PROOF => 'Distinct::createdProof',
			\proof\Distinct::INVOICING => 'Distinct::createdInvoicing',
		});

	}, validate: ['canWrite', 'acceptDistinct'])
	/**
	 * Le compte où part un relevé bancaire que l'envoi n'a pas su placer : plusieurs comptes actifs, aucun ne portant
	 * son IBAN, ou un refus de l'import à renvoyer. Un refus de l'import se lit sur le formulaire, avec ses mots.
	 */
	->write('doBankStatement', function($data) {

		$data->eStructure->validate('canManageAccounting');

		// Un relevé déjà parti dans un import que la banque n'a pas refusé ne repart pas
		if(\proof\BankStatementLib::isSent($data->e)) {
			throw new NotExpectedAction('Sent');
		}

		$cBankAccount = \bank\BankAccountLib::getAll('id');
		$bankAccountId = POST('bankAccount', 'int');

		$fw = new FailWatch();

		if($cBankAccount->offsetExists($bankAccountId) === FALSE) {
			\Fail::log('Proof::bankAccount.check');
		}

		$fw->validate();

		\proof\BankStatementLib::send($data->eStructure, $data->e, $cBankAccount[$bankAccountId]);

		// Un refus de l'import reste sur le justificatif (`bankImportRefusal`), que la fiche rechargée montre
		if(\proof\BankStatementLib::isSent(\proof\ProofLib::getById($data->e['id']))) {
			throw new ReloadAction('proof', 'Proof::bankStatementSent');
		}

		throw new ReloadAction();

	}, validate: ['canWrite', 'acceptBankStatement'])
	->write('doRestore', function($data) {

		\proof\ProofLib::restore($data->e);

		throw new ReloadAction('proof', 'Proof::restored');

	}, validate: ['canWrite', 'acceptRestore'])
	->write('doRead', function($data) {

		\proof\ReadLib::request($data->e);

		// La relance part à la lecture comme le dépôt, sous la zone qui annonçait les CGU ; sans l'offre qui la
		// donne, elle n'envoie rien
		if($data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ)) {
			\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::PROOF);
		}

		throw new VoidAction();

	}, validate: ['canCreate', 'acceptReading'])
	// L'ancienne adresse du panneau de rattachement, qui vit désormais dans la section des rapprochements de la fiche
	->read('link', function($data) {

		throw new RedirectAction(\proof\ProofUi::url($data->e));

	}, validate: ['canRead'])
	->read('complete', function($data) {

		\proof\ProofLib::fillFiles(new Collection([$data->e]));
		$data->e['isAccrual'] = \proof\WritingLib::getFinancialYearForJournal($data->e, $data->eStructure['eFinancialYear'])->isAccrualEnabled();
		$data->properties = \proof\ProofLib::getPropertiesEditable($data->e, $data->e['isAccrual']);
		$data->propertiesFilled = \proof\ProofLib::getPropertiesFilled($data->e, $data->properties);

		// L'écran compare le SIREN du tiers à celui du justificatif. Sans id, `get()` rendrait le premier tiers venu
		if($data->e['thirdParty']->notEmpty()) {
			\thirdParty\ThirdParty::model()
				->select(['siren', 'siret'])
				->get($data->e['thirdParty']);
		}

		$data->origin = GET('origin', ['proof', 'reconciliate'], 'proof');

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptEdit'])
	/**
	 * Les tiers que propose le SIREN tapé dans « Corriger le justificatif », ceux dont le SIREN commence par
	 * les chiffres tapés, sans rien écrire. Un numéro complet à clé fausse, ou celui de la structure, ne
	 * propose aucun tiers : l'enregistrement refuse le premier, et le second ne désigne personne, pas plus
	 * qu'à la lecture (`MatchLib::isSirenOfStructure()`).
	 */
	->read('querySiren', function($data) {

		$data->siren = \thirdParty\ThirdParty::normalizeSiret(POST('query'));

		$isComplete = (strlen($data->siren) === 9 and ctype_digit($data->siren));

		$data->isSirenKeyWrong = ($isComplete and \taxReturn\TaxReturnLib::checkSirenKey($data->siren) === FALSE);
		$data->isSirenStructure = ($isComplete and $data->isSirenKeyWrong === FALSE and \proof\MatchLib::isSirenOfStructure($data->siren, $data->eStructure));

		$data->cThirdParty = (ctype_digit($data->siren) and $data->isSirenKeyWrong === FALSE and $data->isSirenStructure === FALSE) ?
			\thirdParty\ThirdPartyLib::getBySirenStart($data->siren) :
			new Collection();

		throw new ViewAction($data);

	}, method: 'post', validate: ['canWrite', 'acceptEdit'])
	->write('doComplete', function($data) use($prepareRead) {

		$fw = new FailWatch();

		$isAccrual = \proof\WritingLib::getFinancialYearForJournal($data->e, $data->eStructure['eFinancialYear'])->isAccrualEnabled();

		$properties = new \PropertyList('update');
		$data->e->build(\proof\ProofLib::getPropertiesComplete($data->e, $_POST, $isAccrual), $_POST, $properties);

		$fw->validate();

		\proof\ProofLib::update($data->e, $properties->getBuilt());

		if(in_array('thirdParty', $properties->getBuilt())) {
			\proof\ProofLib::propagateThirdParty($data->e);
		}

		\proof\ProofLib::logCorrect($data->eOld, $data->e, $properties->getBuilt());

		$data->e = \proof\ProofLib::getById($data->e['id'], \proof\Proof::getSelection());
		$prepareRead($data);

		$data->origin = POST('origin', ['proof', 'reconciliate'], 'proof');

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptEdit'])
	->read('updateName', fn($data) => throw new ViewAction($data), validate: ['canWrite', 'acceptRename'])
	->doUpdateProperties('doUpdateName', ['name'], fn($data) => throw new ReloadAction('proof', 'Proof::renamed'), validate: ['canWrite', 'acceptRename'])
	->quick(
		['direction', 'thirdParty', 'siren', 'date', 'number', 'nature', 'amount' => ['amount', 'currency', 'vatAutoLiquidation', 'vatByRate'], 'vatByRate' => ['vatAutoLiquidation', 'vatByRate'], 'paymentMethod', 'folder', 'payer'],
		// Rangé depuis la colonne Dossier, le justificatif reste dans son onglet ou en sort, comme un
		// rejet : la réponse remplace sa ligne ou la retire
		action: function($data) use($getListSearch, $remove, $readWaitingAfter) {

			\proof\ProofLib::completeCorrect($data->eOld, $data->e, POST('property'), retained: post_exists('retained'));

			if(POST('property') !== 'folder' or POST('origin') !== 'list') {
				throw new ReloadLayerAction();
			}

			$readWaitingAfter($data);

			$tab = POST('tab', \proof\ProofLib::VIEWS, 'todo');
			$eFolder = \proof\FolderLib::getListed($tab, POST('customFolder', 'int'));

			if(\proof\ProofLib::applyTab(new \proof\ProofModel(), $tab, $eFolder)->whereId($data->e)->exists()) {

				// Le rangement ne change que le dossier, que `build()` pose sur l'élément : les liens lus par
				// `applyElement` restent ceux de la ligne
				\proof\ProofLib::fillListAfterLinks(new Collection([$data->e]), $getListSearch(), \proof\FolderLib::getAll(), $data->waitingAfter['proof']);

				$data->eProofRow = $data->e;
				$data->tab = $tab;

				throw new ViewAction($data, ':doQuickRow');

			}

			$remove($data, 'Proof::folderUpdated');

		},
		callbacks: [
			'folder' => fn($data) => \proof\ProofLib::fillFolders(new Collection([$data->e]), \proof\FolderLib::getAll()),
		],
		validate: fn(string $property) => match($property) {
			'folder' => ['canWrite', 'acceptFolder'],
			'payer' => ['canWrite', 'acceptPayer'],
			default => ['canWrite', fn(\proof\Proof $e) => $e->acceptCorrectProperty($property)],
		}
	)
	/**
	 * Le `doDelete()` du cadriciel supprime avant d'appeler son action : la répartition d'avant la
	 * suppression ne s'y lit pas.
	 */
	->write('doDelete', function($data) use($remove, $readWaiting, $readWaitingAfter) {

		$data->waitingBefore = $readWaiting($data->eStructure);

		$fw = new FailWatch();

		\proof\ProofLib::delete($data->e);

		$fw->validate();

		$readWaitingAfter($data);

		$remove($data, ($data->e['status'] === \proof\Proof::DELETED) ? 'Proof::trashed' : 'Proof::deleted');

	}, validate: ['canDelete', 'acceptDelete'])
	->write('doPurge', function($data) use($remove) {

		$fw = new FailWatch();

		\proof\ProofLib::purge($data->e, \securing\LogSetting::EVENT_PROOF_DELETE);

		$fw->validate();

		// Un justificatif de la corbeille n'est sur aucune paire de la répartition
		$data->waitingBefore = \preaccounting\ReconciliateLib::WAITING_NONE;
		$data->waitingAfter = \preaccounting\ReconciliateLib::WAITING_NONE;

		$remove($data, 'Proof::purged');

	}, validate: ['canWrite', 'acceptPurge']);

new \proof\ProofPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);

	$data->eStructure->validate('canProof');

})
	/**
	 * La première page, montrée dans le navigateur. Le droit de voir suffit, sans l'offre : une
	 * structure qui l'a perdue garde ses justificatifs consultables (CL-44). Le type vient de la page,
	 * et `nosniff` interdit au navigateur d'en deviner un autre sur le contenu : un PDF fabriqué pour
	 * ressembler à du HTML ne s'exécuterait pas sous l'adresse du site. Le cadriciel n'a pas d'API
	 * d'en-têtes, d'où `header()`.
	 */
	->read('content', function($data) {

		$eFile = \proof\FileLib::getByProof($data->e)->first() ?? throw new NotExistsAction('Proof file');
		$content = \proof\FileLib::getContent($eFile) ?? throw new NotExistsAction('Proof content');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, $eFile->getMimeType());

	}, validate: ['canRead'])
	/**
	 * La fiche d'un justificatif en lecture demande toutes les 5 secondes si la lecture est finie, et
	 * se recharge alors, lu ou illisible : la lecture change sa présentation, ses onglets et ses
	 * suggestions, donc la fiche entière (FL-2). Elle s'ouvre comme la fiche, sans l'offre : fermée,
	 * elle remplacerait par l'écran de l'offre la fiche qu'une structure sans offre garde en lecture.
	 */
	->read('checkReading', function($data) {

		if($data->e->isReading()) {
			throw new VoidAction();
		}

		throw new ViewAction($data);

	})
	/**
	 * Le justificatif entier, ses pages assemblées en un PDF quand il en a plusieurs (T1). Le fichier
	 * s'écrit sur le disque et s'envoie par `readfile()` : `HttpRoute` ouvre un tampon de sortie sans
	 * borne, qu'il faut vider avant.
	 */
	->read('download', function($data) {

		$data->e['cFile'] = \proof\FileLib::getByProof($data->e);

		$file = tempnam(sys_get_temp_dir(), 'proof');

		try {

			if(\proof\FileLib::write($data->e, $file) === FALSE) {
				throw new NotExistsAction('Proof content');
			}

			while(ob_get_level() > 0) {
				ob_end_clean();
			}

			header('X-Content-Type-Options: nosniff');
			header('Content-Type: '.$data->e->getMimeType());
			header('Content-Length: '.filesize($file));
			header('Content-Disposition: '.Action::getContentDisposition($data->e->getDownloadName()));

			readfile($file);

		} finally {
			unlink($file);
		}

		throw new VoidAction();

	}, validate: ['canRead'])
	/**
	 * La fenêtre du document, ouverte depuis « Voir le justificatif » : le PDF dans la visionneuse du navigateur, ou les
	 * pages d'une photo, qu'on y retire et qu'on y ajoute. Un fichier effacé n'a plus rien à montrer.
	 */
	->read('preview', function($data) use($preparePreview) {

		if($data->e->isErased()) {
			throw new NotExistsAction('Proof content');
		}

		// Le sous-titre dit la nature et son sens, qui se lisent avec les rapprochements (`Proof::getNatureDirection()`), et
		// une page se retire selon ce que la comptabilité tient déjà (`Proof::acceptDelete()`)
		\proof\ProofLib::fillLinks(new Collection([$data->e]));
		\proof\ProofLib::fillDocumented(new Collection([$data->e]));
		$preparePreview($data);

		throw new ViewAction($data);

	}, validate: ['canRead'])
	/**
	 * Les deux documents côte à côte, celui-ci et son doublon probable ou la facture électronique déjà reçue,
	 * avec leurs valeurs face à face. L'autre document se lit sur le justificatif, jamais sur ce qui est posté :
	 * `source` dit seulement lequel des deux on compare.
	 */
	->read('compare', function($data) use($preparePreview) {

		$data->source = GET('source', [\proof\Distinct::PROOF, \proof\Distinct::INVOICING], fn() => throw new NotExpectedAction('Source'));

		\proof\ProofLib::fillLinks(new Collection([$data->e]));
		\proof\ProofLib::fillDocumented(new Collection([$data->e]));

		if($data->source === \proof\Distinct::PROOF) {

			if($data->e['duplicateOf']->empty()) {
				throw new NotExistsAction('Proof duplicate');
			}

			// Relu, le doublon peut avoir été supprimé depuis que la fiche s'est ouverte
			$data->e['duplicateOf'] = \proof\ProofLib::getById($data->e['duplicateOf']['id'], \proof\Proof::getSelection());

			if($data->e['duplicateOf']->empty()) {
				throw new NotExistsAction('Proof duplicate');
			}

			\proof\ProofLib::fillFiles(new Collection([$data->e['duplicateOf']]));

			// Chacun des deux a sa corbeille sous son document, ou ce qui la refuse (`ProofUi::getCompareDelete()`)
			\proof\ProofLib::fillLinks(new Collection([$data->e['duplicateOf']]));
			\proof\ProofLib::fillDocumented(new Collection([$data->e['duplicateOf']]));

		} else {

			if($data->e['invoicing']->empty()) {
				throw new NotExistsAction('Proof invoicing');
			}

			$data->e['invoicing'] = \invoicing\InvoicingLib::getById($data->e['invoicing']['id'], ['id', 'number', 'createdAt', 'date', 'priceIncludingVat', 'type', 'direction', 'invoice', 'status', 'seller' => ['name'], 'buyer' => ['name']]);

			if($data->e['invoicing']->empty()) {
				throw new NotExistsAction('Proof invoicing');
			}

		}

		if($data->e->isErased() === FALSE) {
			$preparePreview($data);
		}

		$data->acceptStorage = \proof\ProofLib::acceptStorage($data->eStructure);

		throw new ViewAction($data);

	}, validate: ['canRead'])
	->read('index', function($data) use($prepareRead, $preparePreview, $prepareReadLinks, $prepareHistory) {

		$prepareRead($data);

		$data->attach = GET('attach', 'bool');

		$preparePreview($data);
		$prepareReadLinks($data);
		$prepareHistory($data);

		throw new ViewAction($data);

	});

$createFileElement = fn() => new \proof\File([
	'proof' => $getProof(INPUT('proof')),
]);

new \proof\FilePage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	/**
	 * Le nom que prend le justificatif quand la page 1 est retirée pendant le dépôt se valide ici,
	 * avant toute écriture, et `FileLib::delete()` l'écrit dans sa transaction, comme le type.
	 */
	->applyElement(function($data, \proof\File $e) use($getProof) {

		$e['proof'] = $getProof($e['proof']['id']);

		if(
			POST('origin') === 'deposit' and
			$e['position'] === 1 and
			$e['proof']['files'] > 1
		) {

			$fw = new FailWatch();

			$e['proof']->build(\proof\ProofLib::getPropertiesUpdate(), $_POST, new \PropertyList('update'));

			$fw->validate();

		}

	})
	/**
	 * Une page par requête, comme le dépôt : le fichier arrive par `$_FILES`, que `doCreate()` du
	 * cadriciel ne lit pas.
	 */
	->post('doCreateFile', function($data) use($createFileElement, $getProof, $prepareList, $readWaiting) {

		$data->origin = POST('origin', ['deposit', 'read'], fn() => throw new NotExpectedAction('Origin'));
		$data->row = POST('row', 'int');
		$data->page = POST('page', 'int');

		$data->e = $createFileElement();
		$data->e->validate('canCreate', 'acceptCreate');

		$content = \proof\FileLib::getUploaded('content');

		$data->converted = \proof\FileLib::isHeif($content);

		$fw = new FailWatch();

		$data->e->build(['content'], ['content' => $content], new \PropertyList('create', 'page'));

		$fw->validate();

		\proof\FileLib::create($data->e);

		// Seule la zone de dépôt annonce les CGU, que la page n'accepte que si elle part à la lecture
		if($data->origin === 'deposit') {
			\proof\FileLib::acceptTosByPage($data->e['proof']);
		}

		$eProof = $getProof($data->e['proof']['id']);
		\proof\ProofLib::fillFiles(new Collection([$eProof]));

		$data->e = $eProof['cFile'][$data->e['id']];

		if($data->origin === 'deposit') {
			$data->list = $prepareList($data->eStructure, $eProof, 'update', POST('tabs', \proof\ProofLib::TABS, ''), $readWaiting($data->eStructure)['proof'], recordChange: NULL);
		}

		throw new ViewAction($data);

	})
	->write('doDeleteFile', function($data) use($getProof, $prepareList, $readWaiting) {

		$data->origin = POST('origin', ['deposit', 'read'], fn() => throw new NotExpectedAction('Origin'));

		$fw = new FailWatch();

		\proof\FileLib::delete($data->e, cancel: ($data->origin === 'deposit'));

		$fw->validate();

		if($data->e['proof']['files'] === 1) {

			if($data->origin === 'read') {
				throw new ReloadAction('proof', ($data->e['proof']['status'] === \proof\Proof::DELETED) ? 'Proof::trashed' : 'Proof::deleted');
			}

			$data->eProof = new \proof\Proof();
			$data->trashed = ($data->e['proof']['status'] === \proof\Proof::DELETED);

		} else {
			$data->eProof = $getProof($data->e['proof']['id']);
			\proof\ProofLib::fillFiles(new Collection([$data->eProof]));
		}

		if($data->origin === 'deposit') {
			$data->list = $prepareList($data->eStructure, $data->e['proof'], $data->eProof->empty() ? 'delete' : 'update', POST('tabs', \proof\ProofLib::TABS, ''), $readWaiting($data->eStructure)['proof'], recordChange: $data->eProof->empty() ? 'delete' : NULL);
		}

		throw new ViewAction($data);

	}, validate: ['canDelete', 'acceptDelete']);

new \proof\FilePage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);

	$data->eStructure->validate('canProof');

})
	/**
	 * Une page seule, montrée ou téléchargée telle qu'elle a été déposée (T2). Mêmes règles que le
	 * fichier du justificatif.
	 */
	->applyElement(function($data, \proof\File $e) {
		$e['proof'] = \proof\ProofLib::getById($e['proof']['id'], ['fileName', 'type', 'files']);
	})
	->read('contentFile', function($data) {

		$content = \proof\FileLib::getContent($data->e) ?? throw new NotExistsAction('Proof content');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, $data->e->getMimeType());

	}, validate: ['canRead'])
	->read('downloadFile', function($data) {

		$content = \proof\FileLib::getContent($data->e) ?? throw new NotExistsAction('Proof content');

		header('X-Content-Type-Options: nosniff');

		throw new DataAction($content, $data->e->getMimeType(), new \proof\ProofUi()->getFileName($data->e));

	}, validate: ['canRead']);

/**
 * Le rattachement depuis une opération bancaire ou une ligne de caisse (CL-16) : la cible est posée
 * par l'élément à créer, les justificatifs cochés arrivent dans `proof[]`.
 */
$showCashflow = function($data) {

	$search = \proof\ProofLib::getSearch(GET('search'));
	$data->expanded = GET('expanded', 'bool');
	$data->searching = ($search->get('text') !== '');
	$data->cSuggestion = \proof\SuggestionLib::getProposedByCashflow($data->e['cashflow']);
	$data->cSuggestionChecked = \proof\SuggestionLib::getChecked($data->cSuggestion);

	$excluded = $data->cSuggestion->getColumnCollection('proof')->getIds();

	$data->cProof = \proof\CashflowLib::getProofs($data->e['cashflow'], $search, $excluded, $data->expanded);
	$data->operationAmount = $data->e['cashflow']['amount'];
	$data->none = ($data->searching and $data->cProof->empty());
	$data->hidden = ($data->searching and $data->expanded === FALSE and \proof\CandidateLib::hasHiddenProofs(\proof\CashflowLib::getLinkedSql($data->e['cashflow']), $search, $excluded, \proof\CandidateLib::getCashflowSign($data->e['cashflow'])));

	\proof\ProofLib::fillFiles($data->cProof);
	\proof\ProofLib::fillExcerpts($data->cProof, $search);
	\proof\ProofLib::fillFiles($data->cSuggestion->getColumnCollection('proof'));
	\proof\CashflowLib::fillCommissionChange($data->e['cashflow'], $data->cProof);
	\proof\CashflowLib::fillCommissionChange($data->e['cashflow'], $data->cSuggestion->getColumnCollection('proof'));

	throw new ViewAction($data);

};

new \proof\CashflowPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	->getCreateElement(function($data) {

		$eCashflow = \bank\CashflowLib::getById(INPUT('cashflow'));

		if(\proof\CashflowLib::isAttachable($eCashflow) === FALSE) {
			throw new NotExpectedAction('Cashflow not attachable');
		}

		return new \proof\Cashflow([
			'cashflow' => $eCashflow,
		]);

	})
	->create(function($data) use($showCashflow) {

		$data->cLink = \proof\CashflowLib::getByCashflow($data->e['cashflow']);
		$data->cLinkDetachable = $data->cLink->find(fn($eLink) => $eLink->assertDelete());

		\proof\ProofLib::fillFiles($data->cLink->getColumnCollection('proof'));
		$data->e['eFinancialYear'] = \proof\ProofLib::getFinancialYear($data->e['cashflow']['date']);

		$showCashflow($data);

	}, page: 'attachCashflow')
	->create($showCashflow, page: 'searchCashflow')
	->create(function($data) use($createLinks) {

		$createLinks($data->e, 'cashflow');

	}, method: 'post', page: 'doAttachCashflow')
	->read('detachCashflow', function($data) {

		\proof\ProofLib::fillLinks(new Collection([$data->e['proof']]));

		$data->e['remainsJustified'] = \proof\CashflowLib::remainsJustified($data->e);
		$data->cOperation = \proof\OperationLib::getGroupsByCashflow($data->e['cashflow']);
		$data->e['cOperationDocumentKept'] = \proof\CashflowLib::getDocumentKept($data->e, $data->cOperation->getKeys());

		$data->e['commissionChange'] = \proof\CashflowLib::getCommissionDetach($data->e);

		throw new ViewAction($data);

	}, validate: ['canDelete', 'acceptDelete'])
	->doDelete(function($data) {

		throw new ReloadAction('proof', 'Cashflow::deleted');

	}, page: 'doDetachCashflow');

$showCash = function($data) {

	$search = \proof\ProofLib::getSearch(GET('search'));
	$data->expanded = GET('expanded', 'bool');
	$data->searching = ($search->get('text') !== '');
	$data->cSuggestion = \proof\SuggestionLib::getProposedByCash($data->e['cash']);
	$data->cSuggestionChecked = \proof\SuggestionLib::getChecked($data->cSuggestion);

	$excluded = $data->cSuggestion->getColumnCollection('proof')->getIds();

	$data->cProof = \proof\CashLib::getProofs($data->e['cash'], $search, $excluded, $data->expanded);
	$data->operationAmount = $data->e['cash']->getSignedAmountIncludingVat();
	$data->none = ($data->searching and $data->cProof->empty());
	$data->hidden = ($data->searching and $data->expanded === FALSE and \proof\CandidateLib::hasHiddenProofs(\proof\CashLib::getLinkedSql($data->e['cash']), $search, $excluded, \proof\CandidateLib::getCashSign($data->e['cash'])));

	\proof\ProofLib::fillFiles($data->cProof);
	\proof\ProofLib::fillExcerpts($data->cProof, $search);
	\proof\ProofLib::fillFiles($data->cSuggestion->getColumnCollection('proof'));

	throw new ViewAction($data);

};

new \proof\CashPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	->getCreateElement(function($data) {

		$select = \cash\Cash::getSelection();
		$select['register'] = \cash\Register::getSelection();

		$eCash = \cash\CashLib::getById(INPUT('cash'), $select);

		if(\proof\CashLib::isAttachable($eCash) === FALSE) {
			throw new NotExpectedAction('Cash not attachable');
		}

		return new \proof\Cash([
			'cash' => $eCash,
		]);

	})
	->create(function($data) use($showCash) {

		$data->cLink = \proof\CashLib::getByCash($data->e['cash']);
		$data->cLinkDetachable = $data->cLink->find(fn($eLink) => $eLink->assertDelete());

		\proof\ProofLib::fillFiles($data->cLink->getColumnCollection('proof'));
		$data->e['eFinancialYear'] = \proof\ProofLib::getFinancialYear($data->e['cash']['date']);

		$showCash($data);

	}, page: 'attachCash')
	->create($showCash, page: 'searchCash')
	->create(function($data) use($createLinks) {

		$createLinks($data->e, 'cash');

	}, method: 'post', page: 'doAttachCash')
	->read('detachCash', function($data) {

		\proof\ProofLib::fillLinks(new Collection([$data->e['proof']]));

		$data->e['remainsJustified'] = \proof\CashLib::remainsJustified($data->e);
		$data->cOperation = \proof\OperationLib::getGroupsByCash($data->e['cash']);

		throw new ViewAction($data);

	}, validate: ['canDelete', 'acceptDelete'])
	->doDelete(function($data) {

		throw new ReloadAction('proof', 'Cash::deleted');

	}, page: 'doDetachCash');

$showOperation = function($data) {

	$search = \proof\ProofLib::getSearch(GET('search'));
	$data->expanded = GET('expanded', 'bool');
	$data->searching = ($search->get('text') !== '');
	$data->cProof = \proof\OperationLib::getProofs($data->e['hash'], $search, $data->expanded);
	$data->none = ($data->searching and $data->cProof->empty());
	$data->hidden = ($data->searching and $data->expanded === FALSE and \proof\CandidateLib::hasHiddenProofs(\proof\OperationLib::getLinkedSql($data->e['hash']), $search, [], NULL));

	\proof\ProofLib::fillFiles($data->cProof);
	\proof\ProofLib::fillExcerpts($data->cProof, $search);

	throw new ViewAction($data);

};

new \proof\OperationPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	->getCreateElement(function($data) {

		$hash = INPUT('hash');

		// Un groupe qui passe `isAttachable()` ne porte aucun à-nouveau
		if(
			\proof\OperationLib::isAttachable($hash) === FALSE or
			\proof\OperationLib::isAttachableByGroup($hash, hasOpening: FALSE) === FALSE
		) {
			throw new NotExpectedAction('Operation not attachable');
		}

		return new \proof\Operation([
			'hash' => $hash,
		]);

	})
	->create(function($data) use($showOperation) {

		$data->cLink = \proof\OperationLib::getByHash($data->e['hash']);
		$data->cLinkDetachable = $data->cLink->find(fn($eLink) => $eLink->assertDelete());

		\proof\ProofLib::fillFiles($data->cLink->getColumnCollection('proof'));
		$data->e['eOperation'] = \proof\OperationLib::getGroupsByHash([$data->e['hash']])->first();
		$data->e['eFinancialYear'] = \proof\ProofLib::getFinancialYear($data->e['eOperation']['date']);

		$showOperation($data);

	}, page: 'attachOperation')
	->create($showOperation, page: 'searchOperation')
	->create(function($data) use($createLinks) {

		$createLinks($data->e, 'hash');

	}, method: 'post', page: 'doAttachOperation')
	->read('detachOperation', function($data) {

		\proof\ProofLib::fillLinks(new Collection([$data->e['proof']]));

		$data->e['remainsJustified'] = \proof\OperationLib::remainsJustified($data->e);
		$data->e['isErasableWithoutOperation'] = \proof\ProofLib::isErasableWithoutOperation($data->e);

		$data->cOperation = \proof\OperationLib::getGroupsByHash([$data->e['hash']]);

		throw new ViewAction($data);

	}, validate: ['canDelete', 'acceptDelete'])
	->doDelete(function($data) {

		throw new ReloadAction('proof', 'Operation::deleted');

	}, page: 'doDetachOperation');

$showAsset = function($data) {

	$search = \proof\ProofLib::getSearch(GET('search'));
	$data->expanded = GET('expanded', 'bool');
	$data->searching = ($search->get('text') !== '');
	$data->cProof = \proof\AssetLib::getProofs($data->e['asset'], $search, $data->expanded);
	$data->none = ($data->searching and $data->cProof->empty());
	$data->hidden = ($data->searching and $data->expanded === FALSE and \proof\CandidateLib::hasHiddenProofs(\proof\AssetLib::getLinkedSql($data->e['asset']), $search, [], NULL));

	\proof\ProofLib::fillFiles($data->cProof);
	\proof\ProofLib::fillExcerpts($data->cProof, $search);

	throw new ViewAction($data);

};

new \proof\AssetPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof');

})
	->getCreateElement(function($data) {

		$eAsset = \asset\AssetLib::getById(INPUT('asset'));

		if($eAsset->empty()) {
			throw new NotExistsAction('Asset');
		}

		return new \proof\Asset([
			'asset' => $eAsset,
		]);

	})
	->create(function($data) use($showAsset) {

		$data->cLink = \proof\AssetLib::getByAsset($data->e['asset']);
		$data->cLinkDetachable = $data->cLink->find(fn($eLink) => $eLink->assertDelete());

		\proof\ProofLib::fillFiles($data->cLink->getColumnCollection('proof'));

		$showAsset($data);

	}, page: 'attachAsset')
	->create($showAsset, page: 'searchAsset')
	->create(function($data) use($createLinks) {

		$createLinks($data->e, 'asset');

	}, method: 'post', page: 'doAttachAsset')
	->doDelete(function($data) {

		throw new ReloadAction('proof', 'Asset::deleted');

	}, page: 'doDetachAsset');
?>
