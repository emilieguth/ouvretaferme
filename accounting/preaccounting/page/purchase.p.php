<?php

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	// L'adresse de l'écran des achats d'avant la synthèse commune, que portent encore des favoris et des
	// liens déjà envoyés : un mois demandé ouvre ce mois, sinon la synthèse.
	->get('/@/import/achats:synthese', function($data) {

		$from = GET('from', '?string');

		if($from === NULL) {
			throw new RedirectAction(\structure\StructureUi::urlBase($data->eStructure).'/import/ventes:synthese');
		}

		throw new RedirectAction(\structure\StructureUi::urlBase($data->eStructure).'/import/achats?from='.urlencode($from));

	})
	// Le mois des factures reçues, second niveau de la synthèse comme l'écran d'une source de vente
	->get('/@/import/achats', function($data) {

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], GET('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$data->from, $to] = $month;

		$data->hasVatGate = \financialYear\HasVatLib::prepare($data, $data->eStructure['eFinancialYear'], 'purchaseImport');

		$data->isAccrual = $data->eStructure['eFinancialYear']->isAccrualEnabled();

		[$data->cDocument, $data->cOperation] = \preaccounting\PurchaseLib::getMonthOperations($data->eStructure, $data->from, $to);

		// Le livre des recettes écrit tout achat au 60 (`RatioTransactionLib::getAccountFromItem()`) : le compte d'une
		// ligne n'y change aucune écriture, et aucune n'entre en classe 2. Ni l'étape des comptes ni les biens à
		// immobiliser n'ont donc de geste à offrir.
		$data->isCashReceipts = $data->eStructure['eFinancialYear']->isCashReceipts();

		// Les biens que l'import a écrits et qui attendent leur fiche. Le bloc n'est fait que de gestes d'écriture :
		// qui ne fait qu'observer la comptabilité les retrouve au journal filtré.
		if(
			$data->isCashReceipts === FALSE and
			$data->eStructure->canManageAccounting()
		) {
			$data->cOperationWithoutAsset = \preaccounting\PurchaseLib::getAssetsByMonth($data->eStructure, $data->eStructure['eFinancialYear'], $data->from, $to);
		} else {
			$data->cOperationWithoutAsset = new Collection();
		}

		// Une écriture d'achat porte la TVA dans sa charge chez une structure qui ne la récupère pas
		// (`RatioTransactionLib::includeVatInCharge()`) : le montant du bien n'est alors pas hors taxe. Sans
		// bien à proposer, l'en-tête ne s'affiche pas et la question ne se pose pas.
		$data->hasVat = (
			$data->cOperationWithoutAsset->notEmpty() and
			\structure\ConfigurationLib::getHasVatByDate($data->eStructure, $data->from)
		);

		$data->nImportable = \preaccounting\ImportLib::countImportable($data->cDocument, $data->cOperation);
		$data->sections = \preaccounting\ImportLib::getSectionsBlocked($data->cDocument, $data->cOperation);

		// Les comptes manquants ne sont pas une exception ici : une facture reçue n'a pas d'article
		// vendu derrière elle, donc aucune ligne ne tient son compte d'ailleurs. La liste est le
		// contenu de l'écran, pas son incident.
		// withSettled : les lignes déjà réglées restent dans le tableau et ne sortent que par le filtre.
		// Les retirer d'office escamoterait, avant l'import, une partie de ce que l'import va écrire.
		if($data->isCashReceipts) {
			$data->cItemMissingAccount = new Collection();
		} else {
			$data->cItemMissingAccount = \preaccounting\ResumeLib::getMissingAccounts(
				$data->eStructure, 'invoicing', $data->from, $to,
				\invoicing\Invoicing::IN,
				withSettled: TRUE
			);
		}

		// Pour écrire un numéro en toutes lettres : un numéro seul ne se vérifie pas
		$data->accountLabels = \account\AccountLib::getLabels($data->eStructure, $data->eStructure['eFinancialYear']);

		// Le filtre est un geste de lecture : il ne change pas ce que l'import prendra, seulement ce que
		// l'écran montre. Éteint à l'arrivée — masquer des lignes que personne n'a encore décidées
		// cacherait ce qu'on n'a pas regardé.
		$data->filtered = (GET('decision') === '1');

		// La même lecture que celle qui équipe chaque rang d'un bouton, et sur la même liste : l'étape
		// est là tant qu'une ligne porte un geste. Deux chemins pour la même question finiraient par
		// diverger, et l'écran dirait « Tous les articles ont un compte » au-dessus d'un « Accepter ».
		$data->hasMissingAccount = \preaccounting\PurchaseLib::getWithoutAccount($data->cItemMissingAccount)->notEmpty();

		// La bêta des natures lit l'étape en deux blocs, répartis ici et non dans la vue
		$data->isNature = \company\CompanySetting::isNatureActive($data->eStructure);

		if($data->isNature) {
			$data->blocks = \preaccounting\PurchaseLib::getBlocks($data->cItemMissingAccount);
		} else {
			\preaccounting\PurchaseLib::applyAmounts($data->cItemMissingAccount);
		}

		throw new ViewAction($data);

	})
	->post('doImport', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			throw new NotExpectedAction('Financial year is closed');
		}

		$from = POST('from');
		$months = \preaccounting\PreaccountingLib::extractMonths($data->eStructure['eFinancialYear']['startDate'], $data->eStructure['eFinancialYear']['endDate']);

		if(
			mb_strlen($from) !== 10 or
			\util\DateLib::isValid($from) === FALSE or
			in_array(mb_substr($from, 0, 7), $months) === FALSE
		) {
			throw new NotExistsAction();
		}

		$fw = new FailWatch();

		\financialYear\HasVatLib::check($data->eStructure, $data->eStructure['eFinancialYear']);

		$fw->validate();

		// Un achat n'entre que par une facture reçue : le type ne se lit pas dans l'URL, il est celui
		// de cet écran. Et le sens se passe explicitement, sans quoi l'import irait chercher les ventes.
		$hasIgnored = \preaccounting\ImportLib::do(
			$data->eStructure, 'invoicing', $from, new \cash\Register(),
			\invoicing\Invoicing::IN
		);

		$fw->validate();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IMPORT, $from);

		if($hasIgnored) {
			throw new ReloadAction('preaccounting', 'Preaccounting::importedWithIgnored');
		}

		$eFinancialYearImported = \financialYear\FinancialYearLib::getByDate($from);

		throw new RedirectAction(\structure\StructureUi::urlFinancialYear($eFinancialYearImported, $data->eStructure).'/import/achats?from='.$from.'&success=preaccounting\\Preaccounting::imported');

	})
	// Les gestes de l'étape des comptes se gardent par l'exercice de l'écran, comme l'étape elle-même
	// (`isCashReceipts`, plus haut) : au livre elle est vide, et seul un envoi direct les atteindrait.
	// Les routes de `invoicing/line` n'ont pas d'exercice dans leur adresse : elles le lisent dans la facture et ses
	// règlements (`Line::acceptAccountNumberByPayments()`), dont chacun peut ouvrir l'écran d'un exercice au réel.
	->post('doAcceptAccount', function($data) {

		$data->eStructure->validate('canManageAccounting');
		if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			throw new NotExpectedAction('Financial year is closed');
		}

		if($data->eStructure['eFinancialYear']->isCashReceipts()) {
			throw new NotExpectedAction('Cash receipts book has no account step');
		}

		// Le vendeur avec la ligne : c'est la moitié de la clé du couple, et il évite de relire la
		// facture pour le seul SIREN.
		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId(POST('line', 'int'))
			->get();

		if($eLine->empty()) {
			throw new NotExpectedAction('Unknown line');
		}

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], POST('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$from, $to] = $month;

		// withSettled : la même liste que celle de l'écran, donc la même découpe des couples mixtes. Sans
		// elle, la portée écrite serait celle d'un couple entier là où le rang cliqué ne montre qu'une
		// ligne.
		$cItemMissing = \preaccounting\ResumeLib::getMissingAccounts(
			$data->eStructure, 'invoicing', $from, $to,
			\invoicing\Invoicing::IN,
			withSettled: TRUE
		);

		// Le rang que le clic désigne, retrouvé par sa ligne : un couple mixte se dédouble en un rang par
		// ligne, donc la clé du couple ne désigne plus un rang unique.
		//
		// ⚠️ Filtré par getWithoutAccount() d'abord : un rang déjà réglé porte lui aussi une proposition
		// dès qu'il existe un repli fournisseur, et l'accepter écraserait un compte délibéré. Le geste
		// emprunte la même lecture que le bouton qui le déclenche, sans quoi il agit là où l'écran
		// n'offre rien. Et un rang qui porte un compte : sous les natures, celui qui attend une réponse n'en
		// a pas.
		$cItemMissingRow = \preaccounting\PurchaseLib::getWithoutAccount($cItemMissing)->find(
			fn($eRow) => $eRow['cLineCouple']->offsetExists(\preaccounting\ResumeLib::getCoupleKey($eLine)) and \preaccounting\PurchaseLib::hasProposedAccount($eRow)
		);

		$fw = new FailWatch();

		// ⚠️ Le compte vient de la liste relue et jamais du POST : le client n'envoie que l'intention
		// d'accepter, le serveur repart de la base. Une proposition affichée avant qu'une règle du même
		// fournisseur ne soit oubliée est périmée, et la poster l'écrirait sur tout le couple.
		//
		// ⚠️ Le nom est préfixé du paquet : Fail::log() le déduit sinon du backtrace, et cette route vit
		// sous un `new Page(` nu — le message partirait chercher un `\AlertUi` qui n'existe pas et
		// l'échec s'afficherait sans un mot.
		if($cItemMissingRow->empty()) {
			Fail::log('preaccounting\Purchase::proposalGone');
		}

		$fw->validate();

		$eItemMissing = $cItemMissingRow->first();

		$sectionsBefore = preaccountingPurchaseGetSections($data->eStructure, $from, $to);

		// La décision vaut pour le couple, pas pour la ligne : un article acheté sept fois chez le même
		// fournisseur se règle d'un clic. Bornée au mois affiché, parce qu'écrire au-delà serait une
		// action de masse que l'écran ne montre pas.
		$cLine = $eItemMissing['cLineCouple'];

		$eLine->build(['accountNumber'], ['accountNumber' => \preaccounting\PurchaseLib::getAccountNumberProposed($eItemMissing)]);

		$fw->validate();

		\preaccounting\PurchaseLib::applyAcceptedProposal($data->eStructure, $eLine, $eItemMissing);

		// Un seul UPDATE et un seul apprentissage : la transaction et la règle vivent dans le Lib, la
		// page n'a pas à les rouvrir.
		\invoicing\LineLib::updateCollection($cLine, $eLine, \preaccounting\PurchaseLib::getPropertiesAccept($data->eStructure));

		// Relue après l'écriture plutôt que corrigée en mémoire : la ligne ne sort plus de la liste
		// quand elle est réglée, elle y change d'état, et l'exemplaire lu avant l'écriture porterait
		// encore son compte vide.
		$cItemMissing = \preaccounting\ResumeLib::getMissingAccounts(
			$data->eStructure, 'invoicing', $from, $to,
			\invoicing\Invoicing::IN,
			withSettled: TRUE
		);

		// Le dernier compte posé retire l'étape entière : la repeinture ne touche que trois fragments et
		// laisserait la tête de tableau, le filtre et la note d'import au-dessus d'un tableau qui n'a
		// plus lieu d'être. Un seul rechargement, et le message porte la trace du geste.
		if(\preaccounting\PurchaseLib::getWithoutAccount($cItemMissing)->empty()) {
			throw new RedirectAction(
				\structure\StructureUi::urlBase($data->eStructure).'/import/achats?from='.$from
				.'&success=preaccounting\\Line::accountsAccepted'
			);
		}

		$data->accountLabels = \account\AccountLib::getLabels($data->eStructure, $data->eStructure['eFinancialYear']);
		$data->cItemMissingAccount = $cItemMissing;
		$data->from = $from;
		$data->filtered = (POST('decision') === '1');
		$data->isNature = \company\CompanySetting::isNatureActive($data->eStructure);

		$data->import = preaccountingPurchaseGetImport($data->eStructure, $from, $to, $sectionsBefore, \preaccounting\PurchaseLib::getInvoicingsByRows(new Collection([$eItemMissing])));

		// Sous les natures, le rang se relit sur la liste, qui seule porte sa proposition, et la réponse repeint
		// aussi le titre du bloc, dont le compteur dit ce qui reste. Ailleurs, il se relit en base : l'écriture a
		// porté sur le lot, sans repasser par les objets.
		if($data->isNature) {
			$data->blocks = \preaccounting\PurchaseLib::getBlocks($data->cItemMissingAccount);
			$data->eLine = \preaccounting\PurchaseLib::getRow($data->cItemMissingAccount, $eLine);
			$data->isFold = FALSE;
		} else {
			$data->eLine = \preaccounting\ResumeLib::reloadMissingAccount($data->eStructure, $eLine);
		}

		throw new ViewAction($data);

	})
	/**
	 * Le compte qu'un rang reçoit, tapé dans le champ posé sur sa cellule ou, sous les natures, cliqué sous lui.
	 *
	 * Même portée et même relecture que l'acceptation : le rang se retrouve par sa ligne sur la liste
	 * relue, et l'écriture couvre tout son couple. Ce qui change est l'origine de la valeur, le POST ici,
	 * la proposition là-bas, donc `build()` la construit, et le référentiel des bornes reste le `.yml`.
	 */
	->post('doChooseAccount', function($data) {

		$data->eStructure->validate('canManageAccounting');

		if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			throw new NotExpectedAction('Financial year is closed');
		}

		if($data->eStructure['eFinancialYear']->isCashReceipts()) {
			throw new NotExpectedAction('Cash receipts book has no account step');
		}

		// Le vendeur avec la ligne : c'est la moitié de la clé du couple, et il évite de relire la
		// facture pour le seul SIREN.
		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId(POST('line', 'int'))
			->get();

		if($eLine->empty()) {
			throw new NotExpectedAction('Unknown line');
		}

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], POST('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$from, $to] = $month;

		$data->isNature = \company\CompanySetting::isNatureActive($data->eStructure);

		// withSettled : la même liste que celle de l'écran, donc la même découpe des couples mixtes.
		$eItemMissing = \preaccounting\PurchaseLib::getRow(\preaccounting\PurchaseLib::getRowsByMonth($data->eStructure, $from, $to), $eLine);

		$fw = new FailWatch();

		// ⚠️ Hors des natures, le champ n'existe que sur un rang qui attend un compte, et écrire sur un rang
		// déjà réglé écraserait une décision prise ailleurs. Sous les natures, chaque rang garde son champ,
		// qui montre le compte écrit et le change.
		//
		// ⚠️ Le nom est préfixé du paquet : Fail::log() le déduit sinon du backtrace, et cette route vit
		// sous un `new Page(` nu, donc le message partirait chercher un `\AlertUi` qui n'existe pas et
		// l'échec s'afficherait sans un mot.
		if(
			$eItemMissing->empty() or
			($data->isNature === FALSE and \preaccounting\PurchaseLib::getState($eItemMissing) === \preaccounting\PurchaseLib::SETTLED)
		) {
			Fail::log('preaccounting\Purchase::rowGone');
		}

		$fw->validate();

		$sectionsBefore = preaccountingPurchaseGetSections($data->eStructure, $from, $to);

		if($data->isNature) {

			\preaccounting\PurchaseLib::chooseAccount($data->eStructure, $eLine, $eItemMissing, POST('accountNumber'));

		} else {

			// `PropertyList('update')` comme au panneau : la valeur vient du POST, donc la construction se
			// borne à ce que `LineLib::getPropertiesUpdate()` autorise.
			$eLine->build(['accountNumber'], $_POST, new PropertyList('update'));

			$fw->validate();

			// La décision vaut pour le couple, comme celle qu'on accepte : un article acheté sept fois chez
			// le même fournisseur se règle d'un geste. Bornée au mois affiché.
			\invoicing\LineLib::updateCollection($eItemMissing['cLineCouple'], $eLine, ['accountNumber']);

		}

		// Relue après l'écriture : la ligne ne sort pas de la liste quand elle est réglée, elle y change
		// d'état, et l'exemplaire lu avant porterait encore son compte vide.
		$cItemMissing = \preaccounting\PurchaseLib::getRowsByMonth($data->eStructure, $from, $to);

		// Le dernier compte posé retire l'étape entière : la repeinture ne touche que trois fragments et
		// laisserait la tête de tableau, le filtre et la note d'import au-dessus d'un tableau qui n'a
		// plus lieu d'être.
		if(\preaccounting\PurchaseLib::getWithoutAccount($cItemMissing)->empty()) {
			throw new RedirectAction(
				\structure\StructureUi::urlBase($data->eStructure).'/import/achats?from='.$from
				.'&success=preaccounting\\Line::accountUpdated'
			);
		}

		$data->accountLabels = \account\AccountLib::getLabels($data->eStructure, $data->eStructure['eFinancialYear']);
		$data->cItemMissingAccount = $cItemMissing;
		$data->from = $from;
		$data->filtered = (POST('decision') === '1');

		$data->import = preaccountingPurchaseGetImport($data->eStructure, $from, $to, $sectionsBefore, \preaccounting\PurchaseLib::getInvoicingsByRows(new Collection([$eItemMissing])));

		if($data->isNature) {
			$data->blocks = \preaccounting\PurchaseLib::getBlocks($data->cItemMissingAccount);
			$data->eLine = \preaccounting\PurchaseLib::getRow($data->cItemMissingAccount, $eLine);
			// Un rang de « Déjà retenus » garde la forme de son bloc, qui ne montre que le compte
			$data->isFold = (POST('fold') === '1');
		} else {
			$data->eLine = \preaccounting\ResumeLib::reloadMissingAccount($data->eStructure, $eLine);
		}

		throw new ViewAction($data);

	})
	->post('doAcceptAllAccounts', function($data) {

		$data->eStructure->validate('canManageAccounting');

		if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			throw new NotExpectedAction('Financial year is closed');
		}

		if($data->eStructure['eFinancialYear']->isCashReceipts()) {
			throw new NotExpectedAction('Cash receipts book has no account step');
		}

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], POST('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$from, $to] = $month;

		\preaccounting\PurchaseLib::acceptProposals($data->eStructure, $from, $to);

		// Relue après le commit : ce qui reste à décider commande la destination, et l'exemplaire lu
		// avant l'écriture porterait encore les comptes vides.
		$cItemMissingRemaining = \preaccounting\ResumeLib::getMissingAccounts(
			$data->eStructure, 'invoicing', $from, $to,
			\invoicing\Invoicing::IN,
			withSettled: TRUE
		);

		// Redirection et non rechargement : le geste promet « il ne resterait alors que… », donc il doit
		// allumer le filtre. Un rechargement sur place laisserait l'écran identique à ce qu'il montrait
		// avant, et un geste qui ne change rien à ce qu'on lit est un geste dont on ne saura pas s'il a
		// eu lieu.
		//
		// Le filtre ne s'allume que s'il reste quelque chose à décider : sinon l'étape disparaît, et le
		// filtre partirait avec elle en promettant un tri qui n'a plus d'objet. C'est alors le message
		// qui porte la trace du geste.
		// ⚠️ Un seul argument : le second paramètre de RedirectAction est un `string $mode`, pas le
		// `stdClass $data` que son docblock annonce (framework/core/Action.php:644). Lui passer un objet
		// lève une TypeError **après** le commit — l'écriture a lieu, l'écran affiche une pile.
		throw new RedirectAction(
			\structure\StructureUi::urlBase($data->eStructure).'/import/achats?from='.$from
			.(\preaccounting\PurchaseLib::getWithoutAccount($cItemMissingRemaining)->notEmpty() ? '&decision=1' : '')
			.'&success=preaccounting\\Line::accountsAccepted'
		);

	});

/**
 * Ce que seul l'écran des natures sait faire : chercher un compte en mettant devant ceux que le rang propose,
 * et écrire d'un clic le compte d'un groupe.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
		throw new NotExpectedAction('Financial year is closed');
	}

	// Ces gestes appartiennent à l'étape des comptes, que le livre des recettes n'affiche pas
	if($data->eStructure['eFinancialYear']->isCashReceipts()) {
		throw new NotExpectedAction('Cash receipts book has no account step');
	}

	if(\company\CompanySetting::isNatureActive($data->eStructure) === FALSE) {
		throw new NotExpectedAction('Natures are not active');
	}

})
	->post('query', function($data) {

		$data->cAccount = \preaccounting\PurchaseLib::getAccountsByQuery($data->eStructure, POST('query'), POST('accounts', 'array', []));

		throw new ViewAction($data);

	})
	->post('doChooseSet', function($data) {

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], POST('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$from, $to] = $month;

		$lines = array_map(intval(...), POST('lines', 'array', []));

		$sectionsBefore = preaccountingPurchaseGetSections($data->eStructure, $from, $to);

		$cItemMissingSet = \preaccounting\PurchaseLib::chooseSet($data->eStructure, $from, $to, $lines, POST('accountNumber'));

		$data->cItemMissingAccount = \preaccounting\PurchaseLib::getRowsByMonth($data->eStructure, $from, $to);

		if(\preaccounting\PurchaseLib::getWithoutAccount($data->cItemMissingAccount)->empty()) {
			throw new RedirectAction(
				\structure\StructureUi::urlBase($data->eStructure).'/import/achats?from='.$from
				.'&success=preaccounting\\Line::accountUpdated'
			);
		}

		$data->blocks = \preaccounting\PurchaseLib::getBlocks($data->cItemMissingAccount);

		// Les rangs relus et non ceux du geste : l'état et la proposition d'un rang ne se calculent qu'à la lecture
		$linesWritten = $cItemMissingSet->getIds();
		$data->cLineSet = $data->cItemMissingAccount->find(fn(\invoicing\Line $eItemMissing) => in_array($eItemMissing['id'], $linesWritten, TRUE));

		// La tête dit ce qu'elle vient d'écrire : les lignes postées, celles que l'écran garde dans le groupe.
		// Elle se prend sur un rang lu avant l'écriture, parce qu'une ligne écrite ne porte plus de groupe.
		$data->set = \preaccounting\PurchaseLib::getSetHead(
			$cItemMissingSet->first(),
			array_sum($data->cLineSet->makeArray(fn(\invoicing\Line $eItemMissing) => $eItemMissing['amount'])),
			$data->cLineSet->count(),
			POST('accountNumber')
		);

		$data->import = preaccountingPurchaseGetImport($data->eStructure, $from, $to, $sectionsBefore, \preaccounting\PurchaseLib::getInvoicingsByRows($cItemMissingSet));

		$data->accountLabels = \account\AccountLib::getLabels($data->eStructure, $data->eStructure['eFinancialYear']);
		$data->from = $from;

		throw new ViewAction($data);

	})
	->post('doLeaveSet', function($data) {

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], POST('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$from, $to] = $month;

		$lines = array_map(intval(...), POST('lines', 'array', []));

		$sectionsBefore = preaccountingPurchaseGetSections($data->eStructure, $from, $to);

		$cItemMissingLeft = \preaccounting\PurchaseLib::leaveSet($data->eStructure, $from, $to, $lines);
		$linesLeft = $cItemMissingLeft->getIds();

		$data->cItemMissingAccount = \preaccounting\PurchaseLib::getRowsByMonth($data->eStructure, $from, $to);
		$data->blocks = \preaccounting\PurchaseLib::getBlocks($data->cItemMissingAccount);

		// Les rangs relus et non ceux du geste : la proposition d'un rang ne se calcule qu'à la lecture
		$data->cLineLeft = $data->cItemMissingAccount->find(fn(\invoicing\Line $eItemMissing) => in_array($eItemMissing['id'], $linesLeft, TRUE));

		$data->import = preaccountingPurchaseGetImport($data->eStructure, $from, $to, $sectionsBefore, \preaccounting\PurchaseLib::getInvoicingsByRows($cItemMissingLeft));

		$data->accountLabels = \account\AccountLib::getLabels($data->eStructure, $data->eStructure['eFinancialYear']);
		$data->from = $from;

		throw new ViewAction($data);

	})
	/**
	 * La répartition d'une ligne de frais entre les biens de sa facture (Q2 A, I4) : un bien cliqué, « Répartir
	 * entre les biens », une part saisie dans le tableau, ou la répartition défaite. Le rang se retrouve par
	 * sa ligne sur la liste relue, comme pour `doChooseAccount`, et c'est la liste qui dit ses biens : le
	 * POST ne porte que l'intention et les montants.
	 */
	->post('doShareLine', function($data) {

		// Le vendeur avec la ligne : c'est la moitié de la clé du couple
		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId(POST('line', 'int'))
			->get();

		if($eLine->empty()) {
			throw new NotExpectedAction('Unknown line');
		}

		$month = \preaccounting\PurchaseLib::getMonthInFinancialYear($data->eStructure['eFinancialYear'], POST('from', '?string'));

		if($month === NULL) {
			throw new NotExistsAction();
		}

		[$from, $to] = $month;

		// La liste que l'écran montrait : elle dit les biens de la ligne
		$cItemMissing = \preaccounting\PurchaseLib::getRowsByMonth($data->eStructure, $from, $to);

		// Avant le rang : sa répartition se pose sur chaque rang de la liste
		\preaccounting\PurchaseLib::applyShares($cItemMissing);

		$eItemMissing = \preaccounting\PurchaseLib::getRow($cItemMissing, $eLine);

		// Lue avant d'écrire : un écran périmé ne fait rien
		$data->places = \preaccounting\PurchaseLib::getPlacesPosted(\preaccounting\PurchaseLib::getRowsByInvoicing($cItemMissing, $eLine['invoicing']), $_POST);

		$sectionsBefore = preaccountingPurchaseGetSections($data->eStructure, $from, $to);

		\preaccounting\PurchaseLib::shareLine($data->eStructure, $cItemMissing, $eItemMissing, $_POST);

		// La forme que la cellule avait : un tableau qui le reste ne remplace que ses valeurs, sans retirer le
		// champ où l'on est passé
		$data->modeBefore = $eItemMissing['share']['mode'];

		$data->cItemMissingAccount = \preaccounting\PurchaseLib::getRowsByMonth($data->eStructure, $from, $to);

		// Une répartition qui accepte le dernier bien proposé retire l'étape entière (CL-I4-08), comme le
		// dernier compte accepté
		if(\preaccounting\PurchaseLib::getWithoutAccount($data->cItemMissingAccount)->empty()) {
			throw new RedirectAction(
				\structure\StructureUi::urlBase($data->eStructure).'/import/achats?from='.$from
				.'&success=preaccounting\\Line::accountUpdated'
			);
		}

		$data->blocks = \preaccounting\PurchaseLib::getBlocks($data->cItemMissingAccount);
		$data->cItemMissingInvoicing = \preaccounting\PurchaseLib::getRowsByInvoicing($data->cItemMissingAccount, $eLine['invoicing']);
		$data->places = \preaccounting\PurchaseLib::getPlacesWritten($data->places, $data->cItemMissingInvoicing);

		if($data->places === NULL) {
			throw new ReloadAction();
		}

		$data->eLine = \preaccounting\PurchaseLib::getRow($data->cItemMissingAccount, $eLine);

		// L'aperçu de l'import se repeint avec : c'est lui qui montre où la ligne de frais s'écrira, et
		// combien d'opérations le bouton d'import écrira
		$data->import = preaccountingPurchaseGetImport($data->eStructure, $from, $to, $sectionsBefore, new Collection([$eLine['invoicing']]));

		$data->accountLabels = \account\AccountLib::getLabels($data->eStructure, $data->eStructure['eFinancialYear']);
		$data->from = $from;

		throw new ViewAction($data);

	});

// Ce que les sections de l'aperçu disent avant un geste, pour que sa réponse ne repeigne que celles qu'il
// fait changer d'état
function preaccountingPurchaseGetSections(\structure\Structure $eStructure, string $from, string $to): array {

	[$cDocument, $cOperation] = \preaccounting\PurchaseLib::getMonthOperations($eStructure, $from, $to);

	return \preaccounting\ImportLib::getSectionsBlocked($cDocument, $cOperation);

}

/**
 * L'aperçu de l'import après un geste qui change des comptes : les rangs des factures touchées, le pied, le
 * bouton d'import, et les sections que le geste a fait changer d'état. Le reste de l'aperçu garde ce que
 * l'écran montrait jusqu'au rechargement.
 */
function preaccountingPurchaseGetImport(\structure\Structure $eStructure, string $from, string $to, array $sectionsBefore, \Collection $cInvoicing): array {

	[$cDocument, $cOperation] = \preaccounting\PurchaseLib::getMonthOperations($eStructure, $from, $to);

	$sections = \preaccounting\ImportLib::getSectionsBlocked($cDocument, $cOperation);

	return [
		'cDocument' => $cDocument,
		'cOperation' => $cOperation,
		'cOperationInvoicing' => \preaccounting\PurchaseLib::getMonthOperationsByInvoicing($cDocument, $cOperation, $cInvoicing),
		'nImportable' => \preaccounting\ImportLib::countImportable($cDocument, $cOperation),
		'sections' => $sections,
		'sectionsChanged' => \preaccounting\ImportLib::getSectionsChanged($sectionsBefore, $sections),
	];

}
?>
