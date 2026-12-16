<?php
/**
 * La liasse fiscale du réel simplifié (formulaire 2139), en lecture seule : les feuillets 2139-A et
 * 2139-B jusqu'au résultat comptable FJ, et le détail de chaque case (incrément 1 de la liasse,
 * planche validée le 24/09/2026).
 *
 * Seul le réel simplifié en comptabilité agricole a une 2139. Au micro, la page n'existe pas (404) ;
 * au réel normal et à l'impôt sur les sociétés, elle nomme le formulaire que l'exercice demande et
 * qui n'est pas encore produit.
 *
 * L'incrément 2 ajoute le 2139-Bis et le 2139-E (planche validée le 25/09/2026), et la porte demande
 * aussi l'assujettissement à la TVA au début de l'exercice, qui choisit la colonne du cadre D (R35).
 */
$start = function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	\taxReturn\TaxReturnLib::load($data);

};

// CL-166 : un dépôt ne se lit que dans son exercice, lui-même borné par la structure connectée, et dans le formulaire
// de l'écran (CL-08). Seule la liasse en vigueur porte l'état de son envoi, celui de `DepositLib::getSend()`
$getDepositShown = function($data, int $depositId, \taxReturn\Deposit $eDepositSend = new \taxReturn\Deposit()): \taxReturn\Deposit {

	if($depositId === 0) {
		return new \taxReturn\Deposit();
	}

	$eDeposit = \taxReturn\DepositLib::getByIdForFinancialYear($depositId, $data->eFinancialYear);

	if(
		$eDeposit->empty() or
		$eDeposit->getForm() !== $data->formShown
	) {
		throw new NotExistsAction();
	}

	$isCurrent = ($eDepositSend->notEmpty() and $eDeposit->is($data->eDeposit));

	$properties = ['hasTransmissionPending', 'transmissionSentAt', 'transmissionAnsweredAt', 'isSentTransmissionRejected'];

	$eDeposit->merge($isCurrent ?
		$eDepositSend->extracts($properties) :
		array_intersect_key(\company\TeletransmissionLib::getTaxReturnTransmissionsEmpty(), array_flip($properties)));

	return $eDeposit;

};

// R122 : le détail d'une case lit la comptabilité du jour, qu'une liasse déposée ne montre plus
$acceptDetail = function($data) {

	new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited])->validate('canRead', 'acceptRead');

};

// Ce que renvoie tout geste sur les lignes d'un groupe : ses lignes, et les cases qu'elles font varier
$updateLines = function($data, string $group, array $taxReturnData) {

	$data->group = $group;
	$data->codes = \taxReturn\ResultLib::getLineDependents($group);
	$data->taxReturnData = $taxReturnData;
	$data->declarationCodes = \taxReturn\DeclarationLib::getResultDependents();
	$data->descriptions = \taxReturn\TaxReturnLib::getControlDescriptions($data->eFinancialYear, $taxReturnData);

	throw new ViewAction($data, ':updateLines');

};

// La 2033 n'a qu'un groupe de lignes, le cadre C du 2033-D : ses lignes, et les cases de la partie B et du cadre II qu'elles font varier
$updateLines2033 = function($data) {

	$data->group = \taxReturn\Result2033Lib::PROVISIONS;
	$data->codes = \taxReturn\Result2033Lib::getLineDependents($data->group);
	$data->taxReturnData = \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat);
	$data->descriptions = \taxReturn\TaxReturnLib::getForm2033Descriptions($data->eFinancialYear, $data->taxReturnData);

	throw new ViewAction($data, ':linesForm2033');

};

// La 2143 a deux groupes de lignes, ceux de la 2151, dont chaque panneau sert la case où se reporte la ligne touchée :
// ses lignes, et les cases de la 2151 qu'elles font varier
$updateLines2143 = function($data, string $group, ?string $key) {

	$data->group = $group;
	$data->case = \taxReturn\Result2143Lib::getLineCase($group, $key);
	$data->codes = \taxReturn\Result2143Lib::getLineDependents();
	// Le cadre des travailleurs indépendants de la 2151-ter reprend la section B, que les lignes font varier
	$data->codesDetails = [...array_keys(\taxReturn\Form2143_2026Lib::DETAILS_SOCIAL), ...\taxReturn\Form2143_2026Lib::DETAILS_SOCIAL_INCOME];
	$data->declarationCodes = \taxReturn\Declaration2143Lib::getResultDependents();
	$data->taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
	$data->descriptions = \taxReturn\TaxReturnLib::getForm2143Descriptions($data->eFinancialYear, $data->taxReturnData);

	throw new ViewAction($data, ':linesForm2143');

};

// Une cession de la 2143, son différé ou son classement, fait varier la 2152, la section B de la 2151 jusqu'au résultat,
// le cadre des travailleurs indépendants de la 2151-ter, le 2143-SD et ses parts : ce que le geste a changé se mesure
// contre l'état d'avant l'écriture, comme pour une case saisie
$updateDisposals2143 = function($data, array $taxReturnDataBefore) {

	$data->taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
	$data->descriptions = \taxReturn\TaxReturnLib::getForm2143Descriptions($data->eFinancialYear, $data->taxReturnData);
	$data->codes2151 = \taxReturn\Result2143Lib::getChanged($taxReturnDataBefore['result'], $data->taxReturnData['result']);
	$data->codesDetails = \taxReturn\Details2143Lib::getChanged($taxReturnDataBefore['details'], $data->taxReturnData['details']);
	$data->declarationCodes = \taxReturn\Declaration2143Lib::getChanged($taxReturnDataBefore['declaration'], $data->taxReturnData['declaration']);

	throw new ViewAction($data, ':updateDisposals2143');

};

// Chaque liasse n'ouvre que ses propres groupes de lignes
$acceptGroup = function($data, ?string $group): bool {

	if($group === NULL) {
		return FALSE;
	}

	return (
		($data->isGateOpen and array_key_exists($group, \taxReturn\ResultLib::PRECOMPUTED_LINES)) or
		($data->isForm2033 and array_key_exists($group, \taxReturn\Result2033Lib::LINES)) or
		($data->isForm2143 and array_key_exists($group, \taxReturn\Form2143_2026Lib::RESULT_GROUPS))
	);

};

// Ce que la liste des associés montre en plus d'eux : les comptes courants de chaque tiers, les tiers à
// proposer (W9, seulement quand la reprise R106 n'a apporté aucun associé) et l'exercice repris. Le 2033-F ne
// demande que l'identité et la détention de chaque associé (planche du lot 2065) : ni comptes, ni tiers proposés
$getAssociates = function($data, array $taxReturnData): array {

	if($data->eFinancialYear->isCompany() === FALSE) {
		return [];
	}

	$accounts = $data->isForm2033 ? [] : \taxReturn\AssociateLib::getAccountsByThirdParty($data->eStructure, $data->eFinancialYear);
	$eFinancialYearCopied = \taxReturn\AssociateLib::getCopiedFrom($data->eFinancialYear);

	return [
		'accounts' => $accounts,
		'cThirdPartyProposed' => \taxReturn\AssociateLib::hasCopiedAssociates($eFinancialYearCopied) ? new Collection() : \taxReturn\AssociateLib::getProposals($taxReturnData['cAssociate'], $accounts),
		'eFinancialYearCopied' => $eFinancialYearCopied,
	];

};

// Ce que renvoie tout geste sur les associés ou leurs parts : la liste, le cadre F, et ce qu'ils font varier. À la
// 2033, la liste, le 2033-F et les contrôles, que l'impôt sur les sociétés fait varier par le taux réduit. À la
// 2143, la liste, le cadre C, la 2153 et la 2151, dont l'abattement jeune agriculteur recopie les fiches (XJ)
$updateAssociates = function($data) use($getAssociates) {

	if($data->isForm2143) {

		$data->taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		$data->associates = $getAssociates($data, $data->taxReturnData);
		$data->declarationCodes = \taxReturn\Declaration2143Lib::getResultDependents();
		$data->descriptions = \taxReturn\TaxReturnLib::getForm2143Descriptions($data->eFinancialYear, $data->taxReturnData);

		throw new ViewAction($data, ':updateAssociates2143');

	}

	if($data->isForm2033) {

		$data->taxReturnData = \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat);
		$data->associates = $getAssociates($data, $data->taxReturnData);
		$data->descriptions = \taxReturn\TaxReturnLib::getForm2033Descriptions($data->eFinancialYear, $data->taxReturnData);

		throw new ViewAction($data, ':updateAssociates2033');

	}

	$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
	$data->associates = $getAssociates($data, $data->taxReturnData);
	$data->descriptions = \taxReturn\TaxReturnLib::getControlDescriptions($data->eFinancialYear, $data->taxReturnData);

	throw new ViewAction($data, ':updateAssociates');

};

// Ce que renvoie tout geste sur une filiale : la liste de la 2139-D. À la 2033, aussi les contrôles, qu'une filiale
// saisie fait varier (subsidiaryMissing)
$updateSubsidiaries = function($data) {

	$data->cSubsidiary = \taxReturn\SubsidiaryLib::getByFinancialYear($data->eFinancialYear);

	if($data->isForm2033) {
		$data->taxReturnData = \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat);
		$data->descriptions = \taxReturn\TaxReturnLib::getForm2033Descriptions($data->eFinancialYear, $data->taxReturnData);
	}

	throw new ViewAction($data, ':updateSubsidiaries');

};

// L'entreprise individuelle répond pour l'activité annexe avec le droit d'écrire la liasse, tant que ses seuils
// ne la font pas déclarer à part de droit
$isAncillaryWritable = function($data): bool {

	return (
		$data->ancillary['isChosen'] and
		$data->eFinancialYear->acceptUpdateAncillaryAttached() and
		new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited])->assertWrite()
	);

};

// Ce que la porte demande. La TVA et l'activité annexe ne servent qu'au calcul d'une liasse : au réel normal, la
// 2143 seule en a une, depuis le plan agricole, et la 2050 n'est pas produite. À l'impôt sur les sociétés, la 2033
// porte toute la comptabilité, activité annexe comprise (D1) : la porte ne demande que la TVA
$getGateMissing = function($data): array {

	$isComputed = (
		$data->eFinancialYear->isReelNormal() === FALSE or
		($data->isAgricultural and $data->form !== \taxReturn\TaxReturnLib::FORM_2065_2050)
	);

	return [
		$data->eFinancialYear['incomeTax'] === NULL,
		($isComputed and $data->hasVat === NULL),
		($isComputed and $data->form !== \taxReturn\TaxReturnLib::FORM_2065_2033 and $data->ancillary['state'] === \taxReturn\TaxReturnLib::ANCILLARY_MISSING),
	];

};

// La réponse sur l'activité annexe s'écrit comme l'impôt sur les bénéfices : FinancialYearLib::update()
// journalise l'écart avec eOld, pris avant le build, et lit nOperation pour décider s'il peut encore toucher
// aux bornes de l'exercice
$prepareUpdate = function($data) {

	$data->eFinancialYear['eOld'] = clone $data->eFinancialYear;
	$data->eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($data->eFinancialYear);

};

new Page($start)
	->get('/@/liasse-fiscale', function($data) use($getAssociates, $isAncillaryWritable, $getGateMissing, $getDepositShown) {

		if($data->isForm2033) {

			// R106 : la première ouverture reprend les associés et les filiales de l'exercice précédent, comme à la 2139
			if(new \taxReturn\Associate(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited])->assertCreate()) {
				\taxReturn\AssociateLib::copyFromPrevious($data->eFinancialYear);
			}

			$data->eDepositSend = \taxReturn\DepositLib::getSend($data->eFinancialYear, $data->formShown, $data->eDeposit);
			$data->cDeposit = \taxReturn\DepositLib::getByFinancialYear($data->eFinancialYear, $data->formShown);
			$data->eDepositShown = $getDepositShown($data, GET('deposit', 'int', $data->isDeposited ? $data->eDeposit['id'] : 0), $data->eDepositSend);
			$data->eFinancialYear['eDepositShown'] = $data->eDepositShown;

			// R122 : une liasse déposée se relit depuis sa photo, jamais depuis la comptabilité
			if($data->eDepositShown->notEmpty()) {

				$photo = \taxReturn\DepositLib::getFromPhoto($data->eDepositShown);

				$data->taxReturnData = $photo['taxReturnData'];
				$data->descriptions = $photo['descriptions'];
				$data->isWritable = FALSE;
				$data->associates = [
					'accounts' => [],
					'cThirdPartyProposed' => new Collection(),
					'eFinancialYearCopied' => new \financialYear\FinancialYear(),
				];

				// R123 : seule la liasse en vigueur se compare à la comptabilité du jour
				// L'impôt sur les sociétés ne connaît pas le passage au micro-BA (TaxSystemChangeLib::isLastReal())
				$data->eDepositShown['isLastRealChange'] = FALSE;
				$data->eDepositShown['changes'] = $data->eDepositShown->isWithdrawn() ?
					\taxReturn\TaxReturnLib::NO_CHANGES :
					\taxReturn\TaxReturnLib::getChanges2033($data->taxReturnData, \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat));
				$data->versionGap = $photo['versionGap'];

			} else {

				$data->taxReturnData = \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat);
				$data->descriptions = \taxReturn\TaxReturnLib::getForm2033Descriptions($data->eFinancialYear, $data->taxReturnData);
				$data->isWritable = new \taxReturn\Entry(['isDeposited' => $data->isDeposited])->assertWrite();
				$data->associates = $getAssociates($data, $data->taxReturnData);
				$data->versionGap = \taxReturn\TaxReturnLib::getVersionGap($data->eFinancialYear, $data->formShown);

			}

			// Le bandeau de version, l'exercice ouvert et les durées, comme à la 2139 et à la 2143 (audit du 08/12/2026, n° 8).
			// La photo d'une 2033 ne garde pas les durées, que les dates de l'exercice ne changent pas. getData2033() ne lit
			// pas l'activité annexe : l'écran n'en dit rien
			$data->ancillaryShown = ['state' => \taxReturn\TaxReturnLib::ANCILLARY_NONE];
			$data->versionYear = \taxReturn\TaxReturnLib::getYear($data->eFinancialYear['endDate']);
			$data->months = \taxReturn\TaxReturnLib::getMonths($data->eFinancialYear);

			$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eFinancialYear);
			$data->monthsPrevious = $eFinancialYearPrevious->notEmpty() ? \taxReturn\TaxReturnLib::getMonths($eFinancialYearPrevious) : NULL;

			throw new ViewAction($data, ':form2033');

		}

		if($data->isForm2143) {

			// R106 : la première ouverture reprend les associés et les filiales de l'exercice précédent, comme à la 2139
			if(new \taxReturn\Associate(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited])->assertCreate()) {
				\taxReturn\AssociateLib::copyFromPrevious($data->eFinancialYear);
			}

			$data->eDepositSend = \taxReturn\DepositLib::getSend($data->eFinancialYear, $data->formShown, $data->eDeposit);
			$data->cDeposit = \taxReturn\DepositLib::getByFinancialYear($data->eFinancialYear, $data->formShown);
			$data->eDepositShown = $getDepositShown($data, GET('deposit', 'int', $data->isDeposited ? $data->eDeposit['id'] : 0), $data->eDepositSend);
			$data->eFinancialYear['eDepositShown'] = $data->eDepositShown;

			// R122 : une liasse déposée se relit depuis sa photo, jamais depuis la comptabilité
			if($data->eDepositShown->notEmpty()) {

				$photo = \taxReturn\DepositLib::getFromPhoto($data->eDepositShown);

				$data->taxReturnData = $photo['taxReturnData'];
				$data->descriptions = $photo['descriptions'];
				$data->isWritable = FALSE;
				$data->isAncillaryWritable = FALSE;
				$data->associates = [
					'accounts' => $photo['accounts'],
					'cThirdPartyProposed' => new Collection(),
					'eFinancialYearCopied' => new \financialYear\FinancialYear(),
				];
				$data->versionGap = $photo['versionGap'];
				$data->versionYear = \taxReturn\TaxReturnLib::getYear($data->eFinancialYear['endDate']);
				$data->months = $photo['months'];
				$data->monthsPrevious = $photo['monthsPrevious'];

				// R123 : seule la liasse en vigueur se compare à la comptabilité du jour
				if($data->eDepositShown->isWithdrawn()) {
					$data->eDepositShown['changes'] = \taxReturn\TaxReturnLib::NO_CHANGES;
					$data->eDepositShown['isLastRealChange'] = FALSE;
				} else {
					$taxReturnDataToday = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
					$data->eDepositShown['changes'] = \taxReturn\TaxReturnLib::getChanges2143($data->taxReturnData, $taxReturnDataToday);
					$data->eDepositShown['isLastRealChange'] = \taxReturn\TaxReturnLib::isLastRealChange($data->taxReturnData, $taxReturnDataToday);
				}

			} else {

				$data->taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
				$data->descriptions = \taxReturn\TaxReturnLib::getForm2143Descriptions($data->eFinancialYear, $data->taxReturnData);
				$data->isWritable = new \taxReturn\Entry(['isDeposited' => $data->isDeposited])->assertWrite();
				$data->isAncillaryWritable = $isAncillaryWritable($data);
				$data->associates = $getAssociates($data, $data->taxReturnData);
				$data->versionGap = \taxReturn\TaxReturnLib::getVersionGap($data->eFinancialYear, $data->formShown);
				$data->versionYear = \taxReturn\TaxReturnLib::getYear($data->eFinancialYear['endDate']);
				$data->months = \taxReturn\TaxReturnLib::getMonths($data->eFinancialYear);

				$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eFinancialYear);
				$data->monthsPrevious = $eFinancialYearPrevious->notEmpty() ? \taxReturn\TaxReturnLib::getMonths($eFinancialYearPrevious) : NULL;

			}

			throw new ViewAction($data, ':form2143');

		}

		if($data->isGateOpen === FALSE) {

			switch($data->screen) {

				case \taxReturn\TaxReturnLib::SCREEN_MICRO_CORPORATE :
					$data->canUpdate = $data->eFinancialYear->assertUpdate();
					throw new ViewAction($data, ':microCorporate');

				case \taxReturn\TaxReturnLib::SCREEN_NOT_PRODUCED :
					throw new ViewAction($data, ':notProduced');

				case \taxReturn\TaxReturnLib::SCREEN_NO_RETURN :
					$data->canUpdate = $data->eFinancialYear->assertUpdate();
					throw new ViewAction($data, ':noReturn');

				case \taxReturn\TaxReturnLib::SCREEN_PLAN :
					throw new ViewAction($data, ':plan');

				case \taxReturn\TaxReturnLib::SCREEN_ANCILLARY_CORPORATE :
					$data->formCorporate = \taxReturn\TaxReturnLib::getForm($data->eFinancialYear, $data->ancillary);
					throw new ViewAction($data, ':ancillaryCorporate');

				case \taxReturn\TaxReturnLib::SCREEN_ANCILLARY_INCOMPLETE :
					$data->threshold = $data->article75[\overview\ThresholdLib::ARTICLE_75];
					$data->canWriteIncome = new \financialYear\Income()->assertWrite();
					$data->canUpdateAssociates = $data->eFinancialYear->assertUpdate();
					throw new ViewAction($data, ':ancillaryIncomplete');

			}

			[$data->isIncomeTaxMissing, $data->isHasVatMissing, $data->isAncillaryMissing] = $getGateMissing($data);

			$data->eConfiguration = $data->eStructure->conf();

			// Chaque réponse manquante demande le droit de modifier ce qui la porte : l'exercice pour
			// l'impôt, la configuration de la structure pour la TVA, la liasse pour l'activité annexe
			$data->isGateWritable = (
				($data->isIncomeTaxMissing === FALSE or $data->eFinancialYear->assertUpdate()) and
				($data->isHasVatMissing === FALSE or ($data->eConfiguration->canUpdate() and $data->eConfiguration->acceptUpdateVat())) and
				($data->isAncillaryMissing === FALSE or $isAncillaryWritable($data))
			);

			\financialYear\FinancialYearLib::proposeIncomeTax($data->eFinancialYear);

			throw new ViewAction($data, ':gate');

		}

		// R106 : la première ouverture reprend l'exercice précédent, mais seulement pour qui a le droit d'écrire
		// la liasse, sans quoi un observateur écrirait sous son nom
		if(new \taxReturn\Associate(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited])->assertCreate()) {
			\taxReturn\AssociateLib::copyFromPrevious($data->eFinancialYear);
		}

		$data->cDeposit = \taxReturn\DepositLib::getByFinancialYear($data->eFinancialYear, $data->formShown);
		$data->eDepositShown = $getDepositShown($data, GET('deposit', 'int', $data->isDeposited ? $data->eDeposit['id'] : 0));

		$data->eFinancialYear['eDepositShown'] = $data->eDepositShown;

		// R122 : une liasse déposée se relit depuis sa photo, jamais depuis la comptabilité
		if($data->eDepositShown->notEmpty()) {

			$photo = \taxReturn\DepositLib::getFromPhoto($data->eDepositShown);

			$data->taxReturnData = $photo['taxReturnData'];
			$data->isWritable = FALSE;
			$data->isAncillaryWritable = FALSE;
			$data->associates = [
				'accounts' => $photo['accounts'],
				'cThirdPartyProposed' => new Collection(),
				'eFinancialYearCopied' => new \financialYear\FinancialYear(),
			];
			$data->versionGap = $photo['versionGap'];
			$data->versionYear = \taxReturn\TaxReturnLib::getYear($data->eFinancialYear['endDate']);
			$data->months = $photo['months'];
			$data->monthsPrevious = $photo['monthsPrevious'];
			$data->descriptions = $photo['descriptions'];

			// R123 : seule la liasse en vigueur se compare à la comptabilité du jour
			if($data->eDepositShown->isWithdrawn()) {
				$data->eDepositShown['changes'] = \taxReturn\TaxReturnLib::NO_CHANGES;
				$data->eDepositShown['isLastRealChange'] = FALSE;
			} else {
				$taxReturnDataToday = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
				$data->eDepositShown['changes'] = \taxReturn\TaxReturnLib::getChanges(
					$data->taxReturnData,
					$data->descriptions,
					$taxReturnDataToday,
					\taxReturn\TaxReturnLib::getDescriptions($data->eFinancialYear, array_keys($taxReturnDataToday['fixedAssets']['rows']))
				);
				$data->eDepositShown['isLastRealChange'] = \taxReturn\TaxReturnLib::isLastRealChange($data->taxReturnData, $taxReturnDataToday);
			}

			throw new ViewAction($data);

		}

		$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		$data->isWritable = new \taxReturn\Entry(['isDeposited' => $data->isDeposited])->assertWrite();
		$data->isAncillaryWritable = $isAncillaryWritable($data);

		$data->associates = $getAssociates($data, $data->taxReturnData);

		$data->versionGap = \taxReturn\TaxReturnLib::getVersionGap($data->eFinancialYear, $data->formShown);
		$data->versionYear = \taxReturn\TaxReturnLib::getYear($data->eFinancialYear['endDate']);

		$data->months = \taxReturn\TaxReturnLib::getMonths($data->eFinancialYear);

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eFinancialYear);
		$data->monthsPrevious = $eFinancialYearPrevious->notEmpty() ? \taxReturn\TaxReturnLib::getMonths($eFinancialYearPrevious) : NULL;

		$data->descriptions = \taxReturn\TaxReturnLib::getSheetDescriptions($data->eFinancialYear, $data->taxReturnData);

		throw new ViewAction($data);

	})
	->get('/@/liasse-fiscale:pdf', function($data) use($getDepositShown) {

		if(
			$data->isGateOpen === FALSE and
			$data->isForm2033 === FALSE and
			$data->isForm2143 === FALSE
		) {
			throw new NotExistsAction();
		}

		$data->cDeposit = \taxReturn\DepositLib::getByFinancialYear($data->eFinancialYear, $data->formShown);

		$eDepositShown = $getDepositShown($data, GET('deposit', 'int', 0), \taxReturn\DepositLib::getSend($data->eFinancialYear, $data->formShown, $data->eDeposit));

		// Puppeteer imprime la page d'erreur que la page distante renverrait : une liasse sans écriture se refuse ici
		if(
			$eDepositShown->empty() and
			\taxReturn\TaxReturnLib::getBalances($data->eFinancialYear) === []
		) {
			throw new NotExistsAction();
		}

		$uiPdf = new \taxReturn\PdfUi();

		$content = \taxReturn\PdfLib::build(
			$data->eStructure,
			$data->eFinancialYear,
			$data->formShown,
			$eDepositShown,
			$uiPdf->getTitle($data->eFinancialYear, $data->formShown),
			$uiPdf->getHeader(\taxReturn\DepositLib::getHeaderStructure($data->eStructure, $data->eFinancialYear, $eDepositShown), $data->eFinancialYear, $data->formShown, $eDepositShown, $data->cDeposit, \Clock::datetime())
		);

		throw new PdfAction($content, $uiPdf->getFilename($data->eFinancialYear, $data->formShown, $eDepositShown));

	})
	->post('/@/liasse-fiscale:doUpdateGate', function($data) use($isAncillaryWritable, $prepareUpdate, $getGateMissing) {

		// La porte se remplit avant que la liasse s'ouvre : elle connaît la 2139 et la 2143 au plan agricole, la 2033
		// que l'impôt ou l'activité annexe donne, au plan général compris, et l'impôt pas encore saisi
		$isForm2033 = (\taxReturn\TaxReturnLib::getForm($data->eFinancialYear, $data->ancillary) === \taxReturn\TaxReturnLib::FORM_2065_2033);

		if(
			$isForm2033 === FALSE and
			(
				in_array($data->form, [NULL, \taxReturn\TaxReturnLib::FORM_2139, \taxReturn\TaxReturnLib::FORM_2143], TRUE) === FALSE or
				(
					$data->isAgricultural === FALSE and
					($data->form !== NULL or $data->eFinancialYear->isReelNormal() === FALSE)
				)
			)
		) {
			throw new NotExistsAction();
		}

		$eConfiguration = $data->eStructure->conf();

		[$isIncomeTaxMissing, $isHasVatMissing, $isAncillaryMissing] = $getGateMissing($data);

		if($isIncomeTaxMissing) {
			$data->eFinancialYear->validate('canUpdate', 'acceptUpdate');
		}

		if($isAncillaryMissing and $isAncillaryWritable($data) === FALSE) {
			throw new NotAllowedAction();
		}

		if($isIncomeTaxMissing or $isAncillaryMissing) {
			$prepareUpdate($data);
		}

		if($isHasVatMissing) {
			$eConfiguration->validate('canUpdate', 'acceptUpdateVat');
		}

		$properties = array_keys(array_filter([
			'incomeTax' => $isIncomeTaxMissing,
			'ancillaryAttached' => $isAncillaryMissing,
		]));

		$fw = new FailWatch();

		if($properties !== []) {
			$data->eFinancialYear->build($properties, $_POST);
		}

		if($isHasVatMissing) {
			$eConfiguration->build(['hasVat'], $_POST);
		}

		$fw->validate();

		if($properties !== []) {
			\financialYear\FinancialYearLib::update($data->eFinancialYear, $properties);
		}

		// La réponse vaut pour l'exercice de la liasse, et ne devient celle de la structure que si cet
		// exercice est en cours et qu'elle n'avait jamais répondu : une réponse du jour déjà donnée peut
		// venir d'un changement en cours d'exercice. Pour un autre exercice, l'historique la borne au
		// lendemain de sa fin
		if($isHasVatMissing) {
			\structure\ConfigurationLib::updateHasVatForPeriod($eConfiguration, $data->eFinancialYear['startDate'], $data->eFinancialYear['endDate']);
		}

		throw new RedirectAction(\taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear));

	})
	->get('/@/liasse-fiscale:updateAncillary', function($data) use($isAncillaryWritable) {

		if(
			($data->isGateOpen === FALSE and $data->isForm2143 === FALSE) or
			$isAncillaryWritable($data) === FALSE
		) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	})
	->post('/@/liasse-fiscale:doUpdateAncillary', function($data) use($isAncillaryWritable, $prepareUpdate) {

		if(
			($data->isGateOpen === FALSE and $data->isForm2143 === FALSE) or
			$isAncillaryWritable($data) === FALSE
		) {
			throw new NotExistsAction();
		}

		$prepareUpdate($data);

		$fw = new FailWatch();

		$data->eFinancialYear->build(['ancillaryAttached'], $_POST);

		$fw->validate();

		\financialYear\FinancialYearLib::update($data->eFinancialYear, ['ancillaryAttached']);

		throw new RedirectAction(\taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear));

	})
	->post('/@/liasse-fiscale:doUpdateCase', function($data) {

		if(
			$data->isGateOpen === FALSE and
			$data->isForm2033 === FALSE and
			$data->isForm2143 === FALSE
		) {
			throw new NotExistsAction();
		}

		$eEntry = new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited]);
		$eEntry->validate('canWrite', 'acceptWrite');

		$code = POST('code');

		// La 2079-BIO et la 2069-RCI ne se préparent que pour une liasse à l'impôt sur le revenu, et leurs cases ne
		// changent qu'elles : leur saisie ne relit ni la comptabilité ni les autres feuillets
		if(\taxReturn\CreditLib::isCase($code)) {

			if($data->isForm2033) {
				throw new NotExistsAction();
			}

			$receipts = \taxReturn\CreditLib::getKeptReceipts($data->eFinancialYear);

			// Une case vidée, ou la certification HVE décochée, n'a rien à garder ; la ligne 1 vidée revient à son calcul
			if(\taxReturn\CreditLib::getKind($code) === \taxReturn\DeclarationLib::CHECK) {
				$isEmpty = ((int)POST('value') === 0);
			} else {
				$isEmpty = (POST('value') === '');
			}

			if($isEmpty) {
				\taxReturn\EntryLib::reset($data->eFinancialYear, $code);
			} else {

				$fw = new FailWatch();

				$eEntry->build(['code', 'value'], $_POST);

				$fw->validate();

				\taxReturn\EntryLib::saveCase($eEntry, ($code === \taxReturn\CreditLib::RECEIPTS) ? $receipts : NULL);

			}

			$data->credit = \taxReturn\TaxReturnLib::getCredit($data->eFinancialYear, \taxReturn\EntryLib::getByFinancialYear($data->eFinancialYear)['entries'], \taxReturn\AssociateLib::getByFinancialYear($data->eFinancialYear), $receipts, \taxReturn\EntryLib::getCreditHistory($data->eFinancialYear));

			throw new ViewAction($data, ':caseCredit');

		}

		// Vider une case de la 2033 ou de la 2065 la rend à renseigner, ou à son calcul pour une case pré-calculée (R66, R70)
		if($data->isForm2033) {

			$taxReturnData = \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat);

			$isForm2065 = \taxReturn\Form2065_2026Lib::isEditable($code);

			if($isForm2065) {
				$case = $taxReturnData['form2065']['cases'][$code];
			} else if(array_key_exists($code, $taxReturnData['toFill'])) {
				$case = $taxReturnData['toFill'][$code];
			} else {
				throw new NotExistsAction();
			}

			$property = \taxReturn\Form2065_2026Lib::isText($code) ? 'text' : 'value';

			// Un interrupteur remis à son calcul, décoché pour une case saisie, n'a rien à garder (R66, R70)
			if(\taxReturn\Form2065_2026Lib::isSwitch($code)) {
				$isEmpty = ((int)POST('value') === (int)$case['computed']);
			} else {
				$isEmpty = (POST($property) === '');
			}

			if($isEmpty) {
				\taxReturn\EntryLib::reset($data->eFinancialYear, $code);
			} else {

				$fw = new FailWatch();

				$eEntry->build(['code', $property], $_POST);

				$fw->validate();

				// Le calcul d'avant l'enregistrement est celui que la saisie garde (R67) ; 982 ne se pré-calcule que depuis
				// la 2033 déposée de l'exercice précédent (CL-03)
				\taxReturn\EntryLib::saveCase($eEntry, ($case['nature'] === \taxReturn\ResultLib::PRECOMPUTED) ? $case['computed'] : NULL);

			}

			// Les cases de l'impôt sur les sociétés ont leur propre onglet, qui se redessine en entier : la saisie d'une
			// d'elles y change aussi sa présentation, barrée ou non, même quand le calcul reste le même
			$isCorporateTax = in_array($code, \taxReturn\CorporateTaxLib::ENTERED, TRUE);

			$data->codes = ($isForm2065 or $isCorporateTax) ? [] : \taxReturn\Result2033Lib::getDependents($code);
			$data->taxReturnData = \taxReturn\TaxReturnLib::refreshEntries2033($data->eFinancialYear, $taxReturnData);
			$data->isCorporateTaxChanged = ($isCorporateTax or $taxReturnData['corporateTax'] !== $data->taxReturnData['corporateTax']);

			// Une saisie du 2033 fait varier le résultat que la 2065 recopie, et une saisie de la 2065 ne change qu'elle
			$data->codes2065 = $isForm2065 ?
				\taxReturn\Form2065_2026Lib::getDependents($code) :
				\taxReturn\Form2065_2026Lib::getChanged($taxReturnData['form2065'], $data->taxReturnData['form2065']);
			$data->descriptions = \taxReturn\TaxReturnLib::getForm2033Descriptions($data->eFinancialYear, $data->taxReturnData);

			throw new ViewAction($data, ':caseForm2033');

		}

		// Les cases de la 2143 sont des « dont », des montants qui précisent la comptabilité, des détails écrits ou les
		// cases du 2143-SD, et vider une case efface sa saisie, ou la rend à son calcul
		if($data->isForm2143) {

			$isResult = in_array($code, \taxReturn\Form2143_2026Lib::getResultEntered(), TRUE);
			$isNature = in_array($code, \taxReturn\Form2143_2026Lib::RESULT_PROVISIONS_NATURES, TRUE);
			$isDetails = in_array($code, \taxReturn\Form2143_2026Lib::getDetailsEntered(), TRUE);
			$isShared = in_array($code, \taxReturn\Form2143_2026Lib::SHARED, TRUE);
			$isDeclaration = ($isShared or in_array($code, \taxReturn\Form2143_2026Lib::getDeclarationEntered(), TRUE));

			if(\taxReturn\Form2143_2026Lib::acceptCase($code) === FALSE) {
				throw new NotExistsAction();
			}

			$taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);

			// Le cadre D n'est demandé qu'à une entreprise individuelle : une société relève ses frais généraux sur le relevé n° 2067
			if(
				$isShared and
				$taxReturnData['declaration']['isCompany']
			) {
				throw new NotExistsAction();
			}

			if(\taxReturn\EntryLib::isText($code)) {
				$property = 'text';
			} else if(in_array($code, \taxReturn\ResultLib::WORKFORCES, TRUE)) {
				$property = 'workforce';
			} else {
				$property = 'value';
			}

			$declarationKind = $isDeclaration ? \taxReturn\Form2143_2026Lib::getDeclarationKind($code) : NULL;

			// Une case à cocher remise à son calcul, décochée pour une case saisie, n'a rien à garder (R66, R70)
			if(in_array($code, \taxReturn\ResultLib::AREAS, TRUE)) {
				$isEmpty = (POST('hectares') === '' and POST('ares') === '');
			} else if(in_array($declarationKind, [\taxReturn\DeclarationLib::CHECK, \taxReturn\DeclarationLib::YES_NO], TRUE)) {
				$isEmpty = ((int)POST('value') === (int)$taxReturnData['declaration']['cases'][$code]['computed']);
			} else {
				$isEmpty = (POST($property) === '');
			}

			// Une case qui se calcule garde le calcul d'avant l'enregistrement, comme à la 2139 (R67)
			if($isDeclaration) {
				$computed = $taxReturnData['declaration']['cases'][$code]['computed'];
			} else if($isResult) {
				$computed = $taxReturnData['result']['cases'][substr($code, strlen('2143-'))]['computed'];
			} else if(in_array($code, \taxReturn\Form2143_2026Lib::getDetailsPrecomputed(), TRUE)) {
				$computed = $taxReturnData['details']['cases'][substr($code, strlen('2143-'))]['computed'];
			} else {
				$computed = NULL;
			}

			if($isEmpty) {
				\taxReturn\EntryLib::reset($data->eFinancialYear, $code);
			} else {

				$fw = new FailWatch();

				$eEntry->build(['code', $property], $_POST);

				$fw->validate();

				\taxReturn\EntryLib::saveCase($eEntry, $computed);

			}

			$data->code = $code;
			$data->taxReturnData = \taxReturn\TaxReturnLib::refreshEntries2143($data->eFinancialYear, $taxReturnData);
			$data->descriptions = \taxReturn\TaxReturnLib::getForm2143Descriptions($data->eFinancialYear, $data->taxReturnData);

			// Une saisie de la 2151 fait varier ses totaux et son résultat, et la case saisie se redessine même inchangée,
			// pour refermer sa saisie
			$data->codes2151 = \taxReturn\Result2143Lib::getChanged($taxReturnData['result'], $data->taxReturnData['result']);

			if($isResult) {
				$data->codes2151 = array_values(array_unique(array_merge([substr($code, strlen('2143-'))], $data->codes2151)));
			}

			// La nature d'une ligne du cadre II n'est pas une case : elle se redessine avec le cadre, par sa ligne
			if($isNature) {
				$data->codes2151 = array_values(array_unique(array_merge([array_search($code, \taxReturn\Form2143_2026Lib::RESULT_PROVISIONS_NATURES, TRUE)], $data->codes2151)));
			}

			$data->isResult = ($isResult or $isNature);

			// Une saisie de la 2151-ter, comme de la 2151 qui en fait varier le cadre des travailleurs indépendants, change
			// les cases qu'elle touche, et la case saisie se redessine même inchangée, pour refermer sa saisie
			$data->codesDetails = \taxReturn\Details2143Lib::getChanged($taxReturnData['details'], $data->taxReturnData['details']);

			if($isDetails) {
				$data->codesDetails = array_values(array_unique(array_merge([substr($code, strlen('2143-'))], $data->codesDetails)));
			}

			$data->isDetails = $isDetails;

			// Une case du 2143-SD fait varier ses totaux et les parts des associés, et se redessine même inchangée
			$data->declarationCodes = \taxReturn\Declaration2143Lib::getChanged($taxReturnData['declaration'], $data->taxReturnData['declaration']);

			if($isDeclaration) {
				$data->declarationCodes = array_values(array_unique(array_merge([$code], $data->declarationCodes)));
			}

			$data->isDeclaration = $isDeclaration;

			throw new ViewAction($data, ':caseForm2143');

		}

		if(\taxReturn\TaxReturnLib::acceptCase2139($code) === FALSE) {
			throw new NotExistsAction();
		}

		$taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);

		$isDeclaration = \taxReturn\DeclarationLib::isCase($code);

		// La ligne e d'une société recopie les fiches de ses associés : la nature calculée le dit, pas celle de la case
		if(
			$isDeclaration and
			$taxReturnData['declaration']['cases'][$code]['nature'] === \taxReturn\ResultLib::COPIED
		) {
			throw new NotExistsAction();
		}

		// Le capital versé n'est demandé qu'à une société (Y17) : une entreprise individuelle n'a pas la case
		if(
			$code === \taxReturn\TaxReturnLib::PAID_CAPITAL and
			$taxReturnData['declaration']['isCompany'] === FALSE
		) {
			throw new NotExistsAction();
		}

		// Y18 : le motif d'une cessation ne se saisit que sous sa case cochée, la date que sous un motif
		if(
			$isDeclaration and
			in_array($code, $taxReturnData['declaration']['hidden'], TRUE)
		) {
			throw new NotExistsAction();
		}

		if(\taxReturn\DeclarationLib::isText($code)) {
			$property = 'text';
		} else if(in_array($code, \taxReturn\ResultLib::WORKFORCES, TRUE)) {
			$property = 'workforce';
		} else {
			$property = 'value';
		}

		// Une case à cocher remise à son calcul, décochée pour une case saisie, n'a rien à garder (R66, R70)
		if(in_array($code, \taxReturn\ResultLib::AREAS, TRUE)) {
			$isEmpty = (POST('hectares') === '' and POST('ares') === '');
		} else if(\taxReturn\DeclarationLib::isSwitch($code)) {
			$isEmpty = ((int)POST('value') === (int)$taxReturnData['declaration']['cases'][$code]['computed']);
		} else {
			$isEmpty = (POST($property) === '');
		}

		// Vider une case la rend à renseigner, ou au calcul (R66, R70)
		if($isEmpty) {

			if(in_array($code, \taxReturn\EntryLib::getCases(), TRUE) === FALSE) {
				throw new NotExistsAction();
			}

			\taxReturn\EntryLib::reset($data->eFinancialYear, $code);

		} else {

			$fw = new FailWatch();

			$eEntry->build(['code', $property], $_POST);

			$fw->validate();

			// Le calcul d'une case ne dépend pas de sa propre saisie : celui d'avant l'enregistrement est celui qu'elle garde (R67)
			if($isDeclaration) {
				$computed = $taxReturnData['declaration']['cases'][$code]['computed'];
			} else if(array_key_exists($code, \taxReturn\Form2139_2026Lib::PRECOMPUTED)) {
				$computed = $taxReturnData['toFill'][$code]['computed'];
			} else if(\taxReturn\ResultLib::getNature($code) === NULL) {
				$computed = NULL;
			} else {
				$computed = $taxReturnData['result']['cases'][$code]['computed'];
			}

			\taxReturn\EntryLib::saveCase($eEntry, $computed);

		}

		$data->code = $code;

		if($isDeclaration) {
			// La plus-value à court terme exonérée de la ligne 7 fait une ligne de FR
			$data->codes = ($code === \taxReturn\DeclarationLib::SHORT_EXEMPT) ? \taxReturn\ResultLib::getDependents(\taxReturn\ResultLib::DEDUCTIONS) : [];
			$data->declarationCodes = \taxReturn\DeclarationLib::getDependents($code);
			$data->isResult = TRUE;
		} else {
			$data->codes = \taxReturn\ResultLib::getDependents($code);
			$data->isResult = (\taxReturn\ResultLib::getNature($code) !== NULL);
			$data->declarationCodes = $data->isResult ? \taxReturn\DeclarationLib::getResultDependents() : [];
		}

		$data->taxReturnData = \taxReturn\TaxReturnLib::refreshEntries($data->eFinancialYear, $taxReturnData);
		$data->descriptions = \taxReturn\TaxReturnLib::getControlDescriptions($data->eFinancialYear, $data->taxReturnData);

		throw new ViewAction($data, ':case');

	})
	->get('/@/liasse-fiscale:lines', function($data) use($acceptGroup) {

		// Le cadre C du 2033-D se lit dans son onglet, sans panneau
		if($data->isForm2033) {
			throw new NotExistsAction();
		}

		// Un panneau de la 2151 sert une case, celle qui a des lignes ou reçoit les lignes libres de son groupe
		if($data->isForm2143) {

			$data->taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
			$data->case = GET('case');
			$data->group = $data->taxReturnData['result']['groups'][$data->case] ?? NULL;

		} else {

			$data->case = NULL;
			$data->group = GET('group');

		}

		if($acceptGroup($data, $data->group) === FALSE) {
			throw new NotExistsAction();
		}

		if($data->isForm2143 === FALSE) {
			$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		}

		$data->isWritable = new \taxReturn\Entry(['isDeposited' => $data->isDeposited])->assertWrite();

		throw new ViewAction($data);

	})
	->post('/@/liasse-fiscale:doUpdatePrecomputedLine', function($data) use($updateLines, $updateLines2033, $updateLines2143, $acceptGroup) {

		if(
			$data->isGateOpen === FALSE and
			$data->isForm2033 === FALSE and
			$data->isForm2143 === FALSE
		) {
			throw new NotExistsAction();
		}

		$eEntry = new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited]);
		$eEntry->validate('canWrite', 'acceptWrite');

		if($data->isForm2143) {
			$taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		} else if($data->isForm2033) {
			$taxReturnData = \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat);
		} else {
			$taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		}

		// Vider une ligne pré-calculée la rend au calcul (R66)
		if(POST('value') === '') {

			$code = POST('code');
			$key = POST('key');

			if(
				$acceptGroup($data, $code) === FALSE or
				in_array($key, \taxReturn\EntryLib::getLineGroups()[$code], TRUE) === FALSE
			) {
				throw new NotExistsAction();
			}

			\taxReturn\EntryLib::reset($data->eFinancialYear, $code, $key);

		} else {

			$fw = new FailWatch();

			$eEntry->build(['code', 'key', 'value'], $_POST);

			$fw->validate();

			$code = $eEntry['code'];
			$key = $eEntry['key'];

			if($acceptGroup($data, $code) === FALSE) {
				throw new NotExistsAction();
			}

			// Une ligne pré-calculée sans calcul ni saisie ne s'affiche pas, et n'a donc rien à remplacer. La 2151 range ses
			// lignes sous la case où elles se reportent, la 2033 son cadre C hors de toute section de résultat
			if($data->isForm2143) {
				$line = \taxReturn\ResultLib::getPrecomputedLine($taxReturnData['result'], \taxReturn\Result2143Lib::getLineCase($code, $key), $key);
			} else if($data->isForm2033) {
				$line = \taxReturn\ResultLib::getPrecomputedLine($taxReturnData, $code, $key);
			} else {
				$line = \taxReturn\ResultLib::getPrecomputedLine($taxReturnData['result'], $code, $key);
			}

			if($line === NULL) {
				throw new NotExistsAction();
			}

			\taxReturn\EntryLib::saveLine($eEntry, $line['computed']);

		}

		if($data->isForm2143) {
			$updateLines2143($data, $code, $key);
		}

		if($data->isForm2033) {
			$updateLines2033($data);
		}

		$updateLines($data, $code, \taxReturn\TaxReturnLib::refreshEntries($data->eFinancialYear, $taxReturnData));

	})
	->get('/@/liasse-fiscale:detailLine', function($data) use($acceptDetail) {

		$acceptDetail($data);

		$data->key = GET('key', [\taxReturn\ResultLib::LONG_LOSS, \taxReturn\ResultLib::LONG_GAIN, \taxReturn\ResultLib::DISPOSAL_DEFERRED, \taxReturn\ResultLib::LOSS_REINTEGRATED, \taxReturn\ResultLib::LOSS_DEDUCTED, \taxReturn\ResultLib::OPERATOR_DEBIT, \taxReturn\ResultLib::ENTRY_RECEIVABLES, \taxReturn\ResultLib::MICRO_GRANTS, \taxReturn\ResultLib::GRANTS_LEFT]);

		// Les cessions de la 2143 se lisent au 2152, où mène l'origine de leurs lignes
		if(
			($data->isGateOpen === FALSE and $data->isForm2143 === FALSE) or
			($data->isForm2143 and in_array($data->key, [\taxReturn\ResultLib::OPERATOR_DEBIT, \taxReturn\ResultLib::ENTRY_RECEIVABLES, \taxReturn\ResultLib::MICRO_GRANTS, \taxReturn\ResultLib::GRANTS_LEFT], TRUE) === FALSE) or
			$data->key === NULL
		) {
			throw new NotExistsAction();
		}

		if($data->key === \taxReturn\ResultLib::OPERATOR_DEBIT) {

			if($data->eFinancialYear->isIndividual() === FALSE) {
				throw new NotExistsAction();
			}

			$data->operatorDebit = \taxReturn\OperatorDebitLib::getByFinancialYear($data->eFinancialYear);
			$data->descriptions = \taxReturn\TaxReturnLib::getDescriptions($data->eFinancialYear, array_keys($data->operatorDebit['accounts']));

			throw new ViewAction($data, ':detailOperatorDebit');

		}

		// Hors du changement de régime, il n'y a rien à détailler
		if($data->key === \taxReturn\ResultLib::ENTRY_RECEIVABLES) {

			$data->receivables = \taxReturn\TaxSystemChangeLib::getReceivables($data->eFinancialYear);

			if($data->receivables === NULL) {
				throw new NotExistsAction();
			}

			$data->descriptions = \taxReturn\TaxReturnLib::getDescriptions($data->eFinancialYear, array_unique(array_merge(
				array_column($data->receivables['receivables'], 'accountLabel'),
				array_column($data->receivables['depreciations'], 'accountLabel')
			)));

			throw new ViewAction($data, ':detailEntryReceivables');

		}

		if($data->key === \taxReturn\ResultLib::MICRO_GRANTS) {

			$data->grants = \taxReturn\TaxSystemChangeLib::getGrants($data->eFinancialYear);

			if($data->grants === NULL) {
				throw new NotExistsAction();
			}

			throw new ViewAction($data, ':detailMicroGrants');

		}

		// Hors du dernier exercice au réel, il n'y a rien à détailler
		if($data->key === \taxReturn\ResultLib::GRANTS_LEFT) {

			$data->grantsLeft = \taxReturn\TaxSystemChangeLib::getGrantsLeft($data->eFinancialYear);

			if($data->grantsLeft === NULL) {
				throw new NotExistsAction();
			}

			$data->grantsLeftGap = \taxReturn\TaxReturnLib::getGrantsLeftGaps($data->eFinancialYear, \taxReturn\TaxReturnLib::getBalances($data->eFinancialYear), $data->grantsLeft)['grantsAccounts'];

			throw new ViewAction($data, ':detailGrantsLeft');

		}

		$data->disposals = \taxReturn\FixedAssetLib::getDisposals($data->eFinancialYear, \asset\AmortizationLib::getByFinancialYear($data->eFinancialYear, 'asset'));
		$data->disposalTotals = \taxReturn\FixedAssetLib::getDisposalTotals($data->disposals);

		if($data->key === \taxReturn\ResultLib::DISPOSAL_DEFERRED) {
			throw new ViewAction($data, ':detailDeferred');
		}

		if(in_array($data->key, [\taxReturn\ResultLib::LOSS_REINTEGRATED, \taxReturn\ResultLib::LOSS_DEDUCTED], TRUE)) {
			throw new ViewAction($data, ':detailLoss');
		}

		throw new ViewAction($data);

	})
	->get('/@/liasse-fiscale:detailResult', function($data) use($acceptDetail) {

		$acceptDetail($data);

		$data->code = GET('code', array_merge(['FM', 'FN'], \taxReturn\ResultLib::TOTALS));

		if(
			$data->isGateOpen === FALSE or
			$data->code === NULL
		) {
			throw new NotExistsAction();
		}

		$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		$data->descriptions = \taxReturn\TaxReturnLib::getDescriptions($data->eFinancialYear, array_keys($data->taxReturnData['result']['accounts']['FM']));

		throw new ViewAction($data);

	})
	->get('/@/liasse-fiscale:detailExemption', function($data) use($acceptDetail) {

		$acceptDetail($data);

		if($data->isGateOpen === FALSE) {
			throw new NotExistsAction();
		}

		$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);

		$exemption = $data->taxReturnData['exemption'];

		if($exemption === []) {
			throw new NotExistsAction();
		}

		$exemption = \taxReturn\ExemptionLib::applyLinks($exemption, $data->eStructure, $data->eFinancialYear);
		$exemption['taxed'] = \taxReturn\ExemptionLib::getTaxed($exemption, $data->taxReturnData['disposalTotals']);

		$data->exemption = $exemption;
		$data->isWritable = new \taxReturn\Entry(['isDeposited' => $data->isDeposited])->assertWrite();

		throw new ViewAction($data);

	})
	->get('/@/liasse-fiscale:detail', function($data) use($acceptDetail) {

		$acceptDetail($data);

		$data->code = GET('code');

		if($data->formShown === NULL) {
			throw new NotExistsAction();
		}

		$formClass = \taxReturn\TaxReturnLib::getFormClass($data->formShown);

		$precomputed = array_key_exists($data->code, $formClass::PRECOMPUTED);

		if(\taxReturn\TaxReturnLib::isCase($data->code, $formClass) === FALSE and $precomputed === FALSE) {
			throw new NotExistsAction();
		}

		$balances = \taxReturn\TaxReturnLib::getBalances($data->eFinancialYear);
		$thirdPartyBalances = \taxReturn\TaxReturnLib::getThirdPartyBalances($data->eFinancialYear, $balances);

		// D1 : la 2033 porte toute la comptabilité, activité annexe comprise
		$data->taxReturn = match($data->formShown) {
			\taxReturn\TaxReturnLib::FORM_2065_2033 => \taxReturn\TaxReturnLib::compute($balances, $data->hasVat, [], $formClass, $data->eFinancialYear->isAgriculturalPlan(), thirdPartyBalances: $thirdPartyBalances),
			\taxReturn\TaxReturnLib::FORM_2139, \taxReturn\TaxReturnLib::FORM_2143 => \taxReturn\TaxReturnLib::compute($balances, $data->hasVat, $data->ancillary['balances'], $formClass, hasExceptionalClassesClosed: $data->eFinancialYear->hasExceptionalClassesClosed(), thirdPartyBalances: $thirdPartyBalances),
		};
		$data->isCredit = \taxReturn\TaxReturnLib::isCredit($data->code, $formClass);

		$data->entry = NULL;

		if($precomputed) {

			$cases = \taxReturn\TaxReturnLib::getPrecomputed($balances, $data->eFinancialYear->isCompany(), $formClass);

			if(array_key_exists($data->code, $cases) === FALSE) {
				throw new NotExistsAction();
			}

			$data->taxReturn['accounts'][$data->code] = \taxReturn\TaxReturnLib::getPrecomputedAccounts($balances, $data->code, $formClass);
			$data->taxReturn['cases'][$data->code] = $cases[$data->code];

			$case = \taxReturn\ResultLib::getPrecomputedEntries([$data->code => $cases[$data->code]], \taxReturn\EntryLib::getByFinancialYear($data->eFinancialYear)['entries'])[$data->code];

			if($case['isManual']) {
				$data->entry = $case;
			}

		}

		// Une case totalisée ne lit aucun compte, elle additionne des cases
		if(array_key_exists($data->code, $formClass::TOTALS)) {
			$data->descriptions = [];
			$data->sums = [];
		} else {
			$data->descriptions = \taxReturn\TaxReturnLib::getDescriptions($data->eFinancialYear, array_keys($data->taxReturn['accounts'][$data->code]));
			$data->sums = \taxReturn\TaxReturnLib::getSums($data->taxReturn['accounts'][$data->code]);
		}

		throw new ViewAction($data);

	})
	->get('/@/liasse-fiscale:detailFixedAsset', function($data) use($acceptDetail) {

		$acceptDetail($data);

		if($data->isGateOpen === FALSE) {
			throw new NotExistsAction();
		}

		$balances = \taxReturn\TaxReturnLib::getBalances($data->eFinancialYear);
		$fixedAssets = \taxReturn\FixedAssetLib::computeFixedAssets($balances, \taxReturn\TaxReturnLib::getMovements($data->eFinancialYear), $data->hasVat);

		$data->accountLabel = GET('account');

		if(array_key_exists($data->accountLabel, $fixedAssets['rows']) === FALSE) {
			throw new NotExistsAction();
		}

		$data->row = $fixedAssets['rows'][$data->accountLabel];
		$data->column = $fixedAssets['column'];
		// Le détail lit des soldes débit moins crédit, la ligne porte l'amortissement en positif
		$data->balances = $data->row['assets'] + array_map(fn($amortization) => -$amortization['balance'], $data->row['amortizations']);
		$data->descriptions = \taxReturn\TaxReturnLib::getDescriptions($data->eFinancialYear, array_merge([$data->accountLabel], array_keys($data->balances)));

		$data->cAsset = \asset\AssetLib::getAssetsByFinancialYear($data->eFinancialYear)->find(fn($eAsset) => array_key_exists($eAsset['accountLabel'], $data->row['assets']));

		throw new ViewAction($data);

	})
	->get('/@/liasse-fiscale:detailDisposal', function($data) use($acceptDetail) {

		$acceptDetail($data);

		if(
			$data->isGateOpen === FALSE and
			$data->isForm2143 === FALSE
		) {
			throw new NotExistsAction();
		}

		$disposals = \taxReturn\FixedAssetLib::getDisposals($data->eFinancialYear, \asset\AmortizationLib::getByFinancialYear($data->eFinancialYear, 'asset'));

		$type = GET('type', ['asset', 'operation', 'title']);
		$id = GET('id', 'int');

		$found = array_values(array_filter($disposals, fn($disposal) => $disposal['type'] === $type and $disposal[$type] === $id));

		if($found === []) {
			throw new NotExistsAction();
		}

		$data->disposal = $found[0];
		$data->isWritable = new \taxReturn\Entry(['isDeposited' => $data->isDeposited])->assertWrite();

		if(
			$data->isForm2143 and
			$data->disposal['isClassified']
		) {
			$data->disposal['terms2152'] = \taxReturn\FixedAsset2143Lib::getDisposalTerms($data->disposal['amounts'], $data->disposal['deferred']);
		}

		throw new ViewAction($data);

	})
	->post('/@/liasse-fiscale:doUpdateDeferred', function($data) use($updateDisposals2143) {

		if(
			$data->isGateOpen === FALSE and
			$data->isForm2143 === FALSE
		) {
			throw new NotExistsAction();
		}

		$eEntry = new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited]);
		$eEntry->validate('canWrite', 'acceptWrite');

		$isEmpty = (POST('value') === '');

		$fw = new FailWatch();

		$eEntry->build($isEmpty ? ['code', 'key'] : ['code', 'key', 'value'], $_POST);

		$fw->validate();

		$disposals = \taxReturn\FixedAssetLib::getDisposals($data->eFinancialYear, \asset\AmortizationLib::getByFinancialYear($data->eFinancialYear, 'asset'));

		if(
			$eEntry['code'] !== \taxReturn\FixedAssetLib::DEFERRED or
			array_any($disposals, fn($disposal) => $disposal['type'] === 'asset' and $disposal['lossDate'] === NULL and (string)$disposal['asset'] === $eEntry['key']) === FALSE
		) {
			throw new NotExistsAction();
		}

		$taxReturnDataBefore = $data->isForm2143 ? \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary) : [];

		if(
			$isEmpty or
			$eEntry['value'] === 0
		) {
			\taxReturn\EntryLib::reset($data->eFinancialYear, $eEntry['code'], $eEntry['key']);
		} else {
			\taxReturn\EntryLib::saveLine($eEntry, NULL);
		}

		if($data->isForm2143) {
			$updateDisposals2143($data, $taxReturnDataBefore);
		}

		// Le classement d'une cession fait les lignes à long terme de FP et de FR, son différé la ligne
		// des amortissements différés de FP, et ce qui en dépend
		$data->codes = array_values(array_unique(array_merge(
			\taxReturn\ResultLib::getDependents(\taxReturn\ResultLib::REINTEGRATIONS),
			\taxReturn\ResultLib::getDependents(\taxReturn\ResultLib::DEDUCTIONS)
		)));
		$data->declarationCodes = \taxReturn\DeclarationLib::getResultDependents();
		$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		$data->descriptions = \taxReturn\TaxReturnLib::getControlDescriptions($data->eFinancialYear, $data->taxReturnData);

		throw new ViewAction($data, ':updateDisposals');

	})
	->post('/@/liasse-fiscale:doUpdateTitleEntry', function($data) use($updateDisposals2143) {

		if(
			$data->isGateOpen === FALSE and
			$data->isForm2143 === FALSE
		) {
			throw new NotExistsAction();
		}

		$eEntry = new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited]);
		$eEntry->validate('canWrite', 'acceptWrite');

		$isEmpty = (POST('text') === '');

		$fw = new FailWatch();

		$eEntry->build($isEmpty ? ['code', 'key'] : ['code', 'key', 'text'], $_POST);

		$fw->validate();

		$disposals = \taxReturn\FixedAssetLib::getDisposals($data->eFinancialYear, \asset\AmortizationLib::getByFinancialYear($data->eFinancialYear, 'asset'));

		$found = array_values(array_filter($disposals, fn($disposal) => $disposal['type'] === 'title' and (string)$disposal['title'] === $eEntry['key']));

		if(
			$eEntry['code'] !== \taxReturn\FixedAssetLib::TITLE_ENTRY or
			$found === []
		) {
			throw new NotExistsAction();
		}

		$taxReturnDataBefore = $data->isForm2143 ? \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary) : [];

		if($isEmpty) {
			\taxReturn\EntryLib::reset($data->eFinancialYear, $eEntry['code'], $eEntry['key']);
		} else {

			// La cession est ce que build() ne connaît pas : c'est elle qui borne la date d'acquisition
			if($eEntry['text'] > $found[0]['date']) {
				\taxReturn\Entry::fail('text.afterDisposal');
			}

			$fw->validate();

			\taxReturn\EntryLib::saveLineText($eEntry);

		}

		if($data->isForm2143) {
			$updateDisposals2143($data, $taxReturnDataBefore);
		}

		// Comme les différés, le classement d'une cession fait les lignes à long terme de FP et de FR
		$data->codes = array_values(array_unique(array_merge(
			\taxReturn\ResultLib::getDependents(\taxReturn\ResultLib::REINTEGRATIONS),
			\taxReturn\ResultLib::getDependents(\taxReturn\ResultLib::DEDUCTIONS)
		)));
		$data->declarationCodes = \taxReturn\DeclarationLib::getResultDependents();
		$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		$data->descriptions = \taxReturn\TaxReturnLib::getControlDescriptions($data->eFinancialYear, $data->taxReturnData);

		throw new ViewAction($data, ':updateDisposals');

	})
	->get('/@/liasse-fiscale:detailProvision', function($data) use($acceptDetail) {

		$acceptDetail($data);

		if(
			$data->isGateOpen === FALSE and
			$data->isForm2033 === FALSE
		) {
			throw new NotExistsAction();
		}

		$data->line = GET('line', array_keys(\taxReturn\ProvisionLib::LINES));

		if(
			$data->line === NULL or
			($data->isForm2033 and $data->line === \taxReturn\ProvisionLib::COWS)
		) {
			throw new NotExistsAction();
		}

		// Le 2033-D n'a pas de ligne pour la provision de l'article 73 A, qui reste avec les autres provisions réglementées
		$provisions = \taxReturn\ProvisionLib::withCows(
			\taxReturn\ProvisionLib::computeProvisions(\taxReturn\TaxReturnLib::getMovements($data->eFinancialYear)),
			$data->isForm2033 ? [] : \taxReturn\EntryLib::getCows($data->eFinancialYear)
		);

		$data->accounts = $provisions['lines'][$data->line]['accounts'];
		$data->cases = $provisions['lines'][$data->line]['cases'];
		$data->cows = $provisions['lines'][\taxReturn\ProvisionLib::COWS]['cases'];
		$data->descriptions = \taxReturn\TaxReturnLib::getDescriptions($data->eFinancialYear, array_keys($data->accounts));

		throw new ViewAction($data);

	})
	->post('/@/liasse-fiscale:doUpdateProvision', function($data) {

		if($data->isGateOpen === FALSE) {
			throw new NotExistsAction();
		}

		$eEntry = new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited]);
		$eEntry->validate('canWrite', 'acceptWrite');

		$isEmpty = (POST('value') === '');

		$fw = new FailWatch();

		$eEntry->build($isEmpty ? ['code', 'key'] : ['code', 'key', 'value'], $_POST);

		$fw->validate();

		if($eEntry['code'] !== \taxReturn\ProvisionLib::COWS) {
			throw new NotExistsAction();
		}

		if($isEmpty) {
			\taxReturn\EntryLib::reset($data->eFinancialYear, $eEntry['code'], $eEntry['key']);
		} else {
			\taxReturn\EntryLib::saveLine($eEntry, NULL);
		}

		$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
		$data->descriptions = \taxReturn\TaxReturnLib::getControlDescriptions($data->eFinancialYear, $data->taxReturnData);

		throw new ViewAction($data, ':updateProvisions');

	})
	->post('/@/liasse-fiscale:doUpdateShare', function($data) {

		if(
			($data->isGateOpen === FALSE and $data->isForm2143 === FALSE) or
			$data->eFinancialYear->isCompany() === FALSE
		) {
			throw new NotExistsAction();
		}

		$eEntry = new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited]);
		$eEntry->validate('canWrite', 'acceptWrite');

		$isEmpty = (POST('value') === '');

		$fw = new FailWatch();

		$eEntry->build($isEmpty ? ['associate', 'code'] : ['associate', 'code', 'value'], $_POST);

		$fw->validate();

		// Entry admet aussi avec un associé les montants du cadre H de la 2065 bis, qui ne sont pas des parts
		if(array_key_exists($eEntry['code'], \taxReturn\ShareLib::CODES) === FALSE) {
			throw new NotExistsAction();
		}

		// Vider une part la rend au calcul (R66)
		if($isEmpty) {
			\taxReturn\EntryLib::reset($data->eFinancialYear, $eEntry['code'], NULL, $eEntry['associate']);
		} else {

			$taxReturnData = $data->isForm2143 ?
				\taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary) :
				\taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);

			// Le calcul d'une part ne dépend pas de sa propre saisie : celui d'avant l'enregistrement est celui qu'elle garde (R67)
			\taxReturn\EntryLib::saveShare($eEntry, \taxReturn\ShareLib::getComputed($taxReturnData['shares'], $eEntry['associate'], $eEntry['code']));

		}

		$data->eAssociate = $eEntry['associate'];
		$data->code = $eEntry['code'];

		if($data->isForm2143) {
			$data->taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
			$data->descriptions = \taxReturn\TaxReturnLib::getForm2143Descriptions($data->eFinancialYear, $data->taxReturnData);
		} else {
			$data->taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
			$data->descriptions = \taxReturn\TaxReturnLib::getControlDescriptions($data->eFinancialYear, $data->taxReturnData);
		}

		throw new ViewAction($data, ':updateShares');

	})
	->post('/@/liasse-fiscale:doUpdatePartner', function($data) {

		// Le cadre H de la 2065 bis ne se sert que pour les formes qu'il vise (Form2065_2026Lib::PARTNERS_LEGAL_CATEGORIES)
		if(
			$data->isForm2033 === FALSE or
			in_array($data->eFinancialYear['legalCategory'], \taxReturn\Form2065_2026Lib::PARTNERS_LEGAL_CATEGORIES, TRUE) === FALSE
		) {
			throw new NotExistsAction();
		}

		$eEntry = new \taxReturn\Entry(['financialYear' => $data->eFinancialYear, 'isDeposited' => $data->isDeposited]);
		$eEntry->validate('canWrite', 'acceptWrite');

		$isEmpty = (POST('value') === '');

		$fw = new FailWatch();

		$eEntry->build($isEmpty ? ['associate', 'code'] : ['associate', 'code', 'value'], $_POST);

		$fw->validate();

		if(in_array($eEntry['code'], \taxReturn\Form2065_2026Lib::PARTNER_CODES, TRUE) === FALSE) {
			throw new NotExistsAction();
		}

		if($isEmpty) {
			\taxReturn\EntryLib::reset($data->eFinancialYear, $eEntry['code'], NULL, $eEntry['associate']);
		} else {
			\taxReturn\EntryLib::savePartner($eEntry);
		}

		$data->eAssociate = $eEntry['associate'];
		$data->code = $eEntry['code'];
		$data->taxReturnData = \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat);

		throw new ViewAction($data, ':updatePartner');

	})
	->get('/@/liasse-fiscale:detailShare', function($data) use($acceptDetail) {

		$acceptDetail($data);

		$data->code = GET('code', array_keys(\taxReturn\ShareLib::CODES));

		if(
			($data->isGateOpen === FALSE and $data->isForm2143 === FALSE) or
			$data->code === NULL
		) {
			throw new NotExistsAction();
		}

		$data->taxReturnData = $data->isForm2143 ?
			\taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary) :
			\taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);

		$associate = GET('associate', 'int');

		if(
			$data->taxReturnData['declaration']['isCompany'] === FALSE or
			$data->taxReturnData['cAssociate']->offsetExists($associate) === FALSE
		) {
			throw new NotExistsAction();
		}

		$data->eAssociate = $data->taxReturnData['cAssociate'][$associate];

		throw new ViewAction($data);

	});

/**
 * Les associés de la 2139-Ter (R93 à R106) et du 2033-F, qui s'ajoutent, se corrigent et se retirent dans un
 * panneau. Chaque geste renvoie la liste, le cadre F ou le 2033-F, et ce que leurs parts font varier. Le
 * formulaire de l'écran, posé en `form`, dit ce que l'associé demande (AssociateLib::getPropertiesCreate()).
 */
new \taxReturn\AssociatePage($start)
	->getCreateElement(function($data) {

		if(
			($data->isGateOpen === FALSE and $data->isForm2033 === FALSE and $data->isForm2143 === FALSE) or
			$data->eFinancialYear->isCompany() === FALSE
		) {
			throw new NotExistsAction();
		}

		return new \taxReturn\Associate([
			'financialYear' => $data->eFinancialYear,
			'thirdParty' => \thirdParty\ThirdPartyLib::getById(GET('thirdParty', 'int'), ['id', 'name']),
			'type' => \taxReturn\Associate::NATURAL,
			'title' => NULL,
			'birthCountry' => new \user\Country(),
			'isDeposited' => $data->isDeposited,
			'form' => $data->formShown,
		]);

	})
	->getElement(function($data) {
		return \taxReturn\AssociateLib::getById(REQUEST('id', 'int'), \taxReturn\Associate::getSelection() + ['thirdParty' => ['name']]);
	})
	->applyElement(function($data, \taxReturn\Associate $e) {

		if(
			($data->isGateOpen === FALSE and $data->isForm2033 === FALSE and $data->isForm2143 === FALSE) or
			$data->eFinancialYear->isCompany() === FALSE or
			$e['financialYear']['id'] !== $data->eFinancialYear['id']
		) {
			throw new NotExistsAction();
		}

		$e['isDeposited'] = $data->isDeposited;
		$e['form'] = $data->formShown;

	})
	->create(function($data) {

		$data->accounts = \taxReturn\AssociateLib::getAccountsByThirdParty($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data, ':createAssociate');

	}, page: '/@/liasse-fiscale:createAssociate')
	->doCreate($updateAssociates, page: '/@/liasse-fiscale:doCreateAssociate')
	->update(function($data) {

		$data->accounts = \taxReturn\AssociateLib::getAccountsByThirdParty($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data, ':updateAssociate');

	}, page: '/@/liasse-fiscale:updateAssociate')
	->doUpdate($updateAssociates, page: '/@/liasse-fiscale:doUpdateAssociate')
	->doDelete($updateAssociates, page: '/@/liasse-fiscale:doDeleteAssociate');

/**
 * Les filiales de la 2139-D (R104, R105) et du 2033-G, qui s'ajoutent, se corrigent et se retirent dans un
 * panneau. Chaque geste renvoie la liste des filiales, et à la 2033 les contrôles, dont l'un les compte.
 */
new \taxReturn\SubsidiaryPage($start)
	->getCreateElement(function($data) {

		// Le 2033-G ne se sert que pour une société, alors qu'une entreprise individuelle déclare ses filiales à la 2139-D
		// ou à la 2154 : l'exploitant au réel répond aux obligations déclaratives de l'article 53 A du CGI quelle que
		// soit sa forme (article 38 sexdecies Q de l'annexe III au CGI)
		if(
			($data->isGateOpen === FALSE and $data->isForm2033 === FALSE and $data->isForm2143 === FALSE) or
			($data->isForm2033 and $data->eFinancialYear->isCompany() === FALSE)
		) {
			throw new NotExistsAction();
		}

		return new \taxReturn\Subsidiary([
			'financialYear' => $data->eFinancialYear,
			'country' => new \user\Country(),
			'isDeposited' => $data->isDeposited,
		]);

	})
	->applyElement(function($data, \taxReturn\Subsidiary $e) {

		if(
			($data->isGateOpen === FALSE and $data->isForm2033 === FALSE and $data->isForm2143 === FALSE) or
			($data->isForm2033 and $data->eFinancialYear->isCompany() === FALSE) or
			$e['financialYear']['id'] !== $data->eFinancialYear['id']
		) {
			throw new NotExistsAction();
		}

		$e['isDeposited'] = $data->isDeposited;

	})
	->create(function($data) {

		throw new ViewAction($data, ':createSubsidiary');

	}, page: '/@/liasse-fiscale:createSubsidiary')
	->doCreate($updateSubsidiaries, page: '/@/liasse-fiscale:doCreateSubsidiary')
	->update(function($data) {

		throw new ViewAction($data, ':updateSubsidiary');

	}, page: '/@/liasse-fiscale:updateSubsidiary')
	->doUpdate($updateSubsidiaries, page: '/@/liasse-fiscale:doUpdateSubsidiary')
	->doDelete($updateSubsidiaries, page: '/@/liasse-fiscale:doDeleteSubsidiary');

/**
 * Les lignes libres de FP, de FR et du cadre C du 2139-E (R58 à R61), qui s'ajoutent, se corrigent et se
 * retirent dans un panneau. Chaque geste renvoie les lignes du groupe et les cases qu'elles font varier.
 */
new \taxReturn\EntryPage($start)
	->getCreateElement(function($data) use($acceptGroup) {

		// Le formulaire porte le groupe en GET, son envoi en POST : le code construit à l'envoi est celui-ci
		$code = INPUT('code');

		if($acceptGroup($data, $code) === FALSE) {
			throw new NotExistsAction();
		}

		return new \taxReturn\Entry([
			'financialYear' => $data->eFinancialYear,
			'code' => $code,
			'isDeposited' => $data->isDeposited,
		]);

	})
	->applyElement(function($data, \taxReturn\Entry $e) use($acceptGroup) {

		// Une case ou une ligne pré-calculée se saisit dans sa cellule, jamais par ce formulaire
		if(
			$e['financialYear']['id'] !== $data->eFinancialYear['id'] or
			$e['label'] === NULL or
			$acceptGroup($data, $e['code']) === FALSE
		) {
			throw new NotExistsAction();
		}

		$e['isDeposited'] = $data->isDeposited;

	})
	->create(function($data) {

		throw new ViewAction($data, ':createLine');

	}, page: '/@/liasse-fiscale:createLine')
	->doCreate(function($data) use($updateLines, $updateLines2033, $updateLines2143) {

		if($data->isForm2033) {
			$updateLines2033($data);
		}

		if($data->isForm2143) {
			$updateLines2143($data, $data->e['code'], NULL);
		}

		$updateLines($data, $data->e['code'], \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary));

	}, page: '/@/liasse-fiscale:doCreateLine')
	->update(function($data) {

		throw new ViewAction($data, ':updateLine');

	}, page: '/@/liasse-fiscale:updateLine')
	->doUpdate(function($data) use($updateLines, $updateLines2033, $updateLines2143) {

		if($data->isForm2033) {
			$updateLines2033($data);
		}

		if($data->isForm2143) {
			$updateLines2143($data, $data->e['code'], NULL);
		}

		$updateLines($data, $data->e['code'], \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary));

	}, page: '/@/liasse-fiscale:doUpdateLine')
	->doDelete(function($data) use($updateLines, $updateLines2033, $updateLines2143) {

		if($data->isForm2033) {
			$updateLines2033($data);
		}

		if($data->isForm2143) {
			$updateLines2143($data, $data->e['code'], NULL);
		}

		$updateLines($data, $data->e['code'], \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary));

	}, page: '/@/liasse-fiscale:doDeleteLine');

/**
 * Le dépôt de la liasse sur impots.gouv (R117 à R125) : le marquer, en corriger la date, revenir au
 * brouillon. Chaque geste recharge la page, qui passe de la liasse calculée à sa photo ou l'inverse.
 */
new \taxReturn\DepositPage($start)
	->getCreateElement(function($data) {

		if(
			$data->isGateOpen === FALSE and
			$data->isForm2033 === FALSE and
			$data->isForm2143 === FALSE
		) {
			throw new NotExistsAction();
		}

		return new \taxReturn\Deposit([
			'financialYear' => $data->eFinancialYear,
			'form' => $data->formShown,
			'depositedOn' => \Clock::date(),
			'isConfirmed' => POST('isConfirmed', 'bool'),
		]);

	})
	->applyElement(function($data, \taxReturn\Deposit $e) {

		if(
			($data->isGateOpen === FALSE and $data->isForm2033 === FALSE and $data->isForm2143 === FALSE) or
			$e['financialYear']['id'] !== $data->eFinancialYear['id']
		) {
			throw new NotExistsAction();
		}

		$e['financialYear'] = $data->eFinancialYear;

		// Une liasse partie aux impôts ne revient pas au brouillon avant leur réponse (acceptWithdraw()), que withdraw()
		// relit sous verrou
		$e['hasTransmissionPending'] = \taxReturn\DepositLib::getSend($data->eFinancialYear, $data->formShown, $data->eDeposit)['hasTransmissionPending'];

	})
	->create(function($data) {

		if($data->isDeposited) {
			throw new RedirectAction(\taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear));
		}

		if($data->isForm2033) {
			$taxReturnData = \taxReturn\TaxReturnLib::getData2033($data->eStructure, $data->eFinancialYear, $data->hasVat);
			$data->descriptions = \taxReturn\TaxReturnLib::getForm2033Descriptions($data->eFinancialYear, $taxReturnData);
		} else if($data->isForm2143) {
			$taxReturnData = \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
			$data->descriptions = \taxReturn\TaxReturnLib::getForm2143Descriptions($data->eFinancialYear, $taxReturnData);
		} else {
			$taxReturnData = \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $data->hasVat, $data->ancillary);
			$data->descriptions = \taxReturn\TaxReturnLib::getControlDescriptions($data->eFinancialYear, $taxReturnData);
		}

		$data->controls = $taxReturnData['controls'];

		throw new ViewAction($data, ':createDeposit');

	}, page: '/@/liasse-fiscale:createDeposit')
	->doCreate(fn($data) => throw new ReloadAction('taxReturn', 'Deposit::created'), page: '/@/liasse-fiscale:doCreateDeposit')
	->update(function($data) {

		throw new ViewAction($data, ':updateDeposit');

	}, page: '/@/liasse-fiscale:updateDeposit')
	->doUpdate(fn($data) => throw new ReloadAction('taxReturn', 'Deposit::updated'), page: '/@/liasse-fiscale:doUpdateDeposit')
	->write('/@/liasse-fiscale:doWithdrawDeposit', function($data) {

		\taxReturn\DepositLib::withdraw($data->e);

		throw new ReloadAction('taxReturn', 'Deposit::withdrawn');

	}, validate: ['canUpdate', 'acceptWithdraw']);
?>
