<?php

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \asset\RegisterUi()->createOrUpdate(
		$data->eStructure,
		$data->eStructure['cFinancialYear'],
		$data->e,
		$data->eOperation,
		$data->eAssetInProgress,
		$data->cAmortizationDuration,
	);

});

new AdaptativeView('attach', function($data, PanelTemplate $t) {

	return new \asset\RegisterUi()->attach($data->eStructure, $data->e, $data->eAssetSuggested);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = [];

	foreach($data->cAsset as $eAsset) {

		$result = \asset\AssetUi::getAutocomplete($data->eStructure, $eAsset);

		if($data->isSalePrefilled) {

			// Un immeuble n'a pas de taux proposé : la ligne garde ce que l'utilisateur y a saisi.
			if($eAsset['saleVatRate'] !== NULL) {
				$result['vatRule'] = $eAsset['saleVatRule'];
				$result['vatRate'] = $eAsset['saleVatRate'];
			}

			$result['isIndemnityDateAsked'] = $eAsset['isIndemnityDateAsked'];
			$result['indemnityDate'] = $eAsset['indemnityDate'];

			if($eAsset['thirdParty']->notEmpty()) {
				$result['thirdParty'] = \thirdParty\ThirdPartyUi::getAutocomplete($data->eStructure, $eAsset['thirdParty']);
			}

		}

		$results[] = $result;

	}

	if($data->cAsset->empty() and in_array(POST('mode'), \journal\OperationAsset::model()->getPropertyEnum('mode'))) {
		$results[] = [
			'type' => 'title',
			'itemHtml' => '<i>'.s("Aucune immobilisation n'est éligible !").'</i>',
			'itemText' => s("Aucune immobilisation n'est éligible !"),
		];
	}

	$t->push('results', $results);

});

new JsonView('querySettlement', function($data, AjaxTemplate $t) {

	$results = [];

	foreach($data->cAsset as $eAsset) {
		$results[] = \asset\AssetUi::getSettlementAutocomplete($data->eStructure, $eAsset);
	}

	if($data->cAsset->empty()) {
		$results[] = [
			'type' => 'title',
			'itemHtml' => '<i>'.s("Aucune cession dont la TVA est due à l'encaissement ne reste à régler.").'</i>',
			'itemText' => s("Aucune cession dont la TVA est due à l'encaissement ne reste à régler."),
		];
	}

	$t->push('results', $results);

});

new JsonView('calculateVatFlip', function($data, AjaxTemplate $t) {

	$t->qs('#operation-create-vat-flip')->innerHtml(new \asset\RegisterUi()->getVatFlip($data->cAsset));

});

new JsonView('calculateSaleFromCashflow', function($data, AjaxTemplate $t) {

	$t->qs('#operation-create-sale')->innerHtml(new \asset\RegisterUi()->getSaleFromCashflow($data->cOperation, $data->isIndemnity));

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \asset\RegisterUi()->createOrUpdate(
		$data->eStructure, $data->eStructure['cFinancialYear'], $data->e, new \journal\Operation(), $data->eAssetInProgress, $data->cAmortizationDuration, $data->isFiscal
	);

});

new AdaptativeView('/immobilisation/{id}', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'assets';

	$t->title = new \asset\AssetUi()->getDocumentTitle($data->e);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/immobilisation/'.$data->e['id'];

	$t->mainTitle = new \asset\AssetUi()->getHeader($data->e);

	echo new \asset\AssetUi()->view($data->eStructure, $data->e, $data->tab, $data->nOperation);

});

new AdaptativeView('dispose', function($data, PanelTemplate $t) {

	return new \asset\RegisterUi()->dispose($data->eStructure, $data->eAsset, $data->isSaleOnDisposal, $data->endedDateDefault, $data->cOperationSold, $data->cAssetOtherPending, $data->vatRateDefault, $data->dateSoldMin, $data->endedDateRange, $data->isVatRateAsked, $data->amountSoldDefault);

});

new AdaptativeView('disposeClosed', function($data, PanelTemplate $t) {

	return new \asset\RegisterUi()->disposeClosed($data->eStructure, $data->eAsset);

});

new AdaptativeView('sale', function($data, PanelTemplate $t) {

	return new \asset\RegisterUi()->sale($data->eStructure, $data->e, $data->vatRate, $data->saleOperations);

});

new JsonView('calculateSale', function($data, AjaxTemplate $t) {

	foreach(['sale' => '#asset-sale-table', 'settlement' => '#asset-sale-settlement'] as $type => $selector) {

		if($data->saleOperations[$type]->empty()) {
			$t->qs('#panel-asset-sale [data-wrapper="'.$type.'"]')->hide();
		} else {
			$t->qs($selector)->innerHtml(new \asset\RegisterUi()->getPanelOperationsTable($data->saleOperations[$type]));
			$t->qs('#panel-asset-sale [data-wrapper="'.$type.'"]')->removeHide();
		}

	}

});

new JsonView('calculateDispose', function($data, AjaxTemplate $t) {

	if($data->amountSoldRender) {
		$t->qs('#panel-asset-dispose [name="amountSold"]')->value($data->amountSoldDefault);
		$t->qs('#panel-asset-dispose [name="amountSoldDefault"]')->value($data->amountSoldDefault);
	}

	if($data->cOperation->empty()) {

		$t->qs('[data-wrapper="operations"]')->hide();
		$t->qs('[data-wrapper="result"]')->hide();

	} else {

		$t->qs('#asset-dispose-table')->innerHtml(new \asset\RegisterUi()->getPanelOperationsTable($data->cOperation));
		$t->qs('[data-wrapper="operations"]')->removeHide();

		$t->qs('#asset-dispose-result')->innerHtml(new \asset\RegisterUi()->getDisposeResult($data->disposal, $data->eAsset));
		$t->qs('[data-wrapper="result"]')->removeHide();

	}

	// Au livre des recettes, la sortie n'écrit rien et n'a pas de résultat comptable, mais la plus-value se déclare
	$t->qs('#panel-asset-dispose [data-wrapper="fiscal"]')->outerHtml(new \asset\RegisterUi()->getDisposeFiscalGroup($data->eStructure, $data->eAsset, $data->disposalFiscal, $data->fiscalNetValue, $data->disposalExemption, $data->fiscalNetValueCalculation));

	$t->qs('[data-wrapper="manual"]')->hide();
	$t->qs('[data-wrapper="settlement"]')->hide();

	if($data->isIndemnityDateAsked) {
		$t->qs('#panel-asset-dispose [data-wrapper="indemnityDate"]')->removeHide();
	} else {
		$t->qs('#panel-asset-dispose [data-wrapper="indemnityDate"]')->hide();
	}

	// Un apport ou un retrait s'écrit sans le oui / non de la vente, ses groupes ne le suivent donc pas. L'indemnité
	// d'un sinistre ne s'écrit à la sortie qu'à l'engagement, quelle que soit l'exigibilité qui ferait écrire une vente.
	if($data->disposalReason === \asset\Asset::LOSS) {
		$isSaleToggled = $data->isIndemnityDateAsked;
	} else {
		$isSaleToggled = ($data->isSaleOnDisposal and $data->isDisposalInKind === FALSE);
	}

	if($data->isVatExemptSentence) {
		$acquisitionVat = Asset::icon('info-circle').' '.s("La vente de titres est exonérée de TVA.");
	} else if($data->hasSaleVat === FALSE) {
		$acquisitionVat = '';
	} else if($data->isSaleWithoutDefaultVat and $data->e['acquisitionVat'] !== FALSE) {
		// Un terrain ou une construction, taxé ou exonéré selon ce qu'il est et non selon le droit à déduction
		// (`AssetLib::getSaleVatRateDefault()`)
		$acquisitionVat = match($data->e['acquisitionVat']) {
			NULL => Asset::icon('exclamation-triangle').' '.s("Indiquez 0 % si la vente est exonérée. Si la TVA a été déduite à l'achat, elle est à reverser pour les années restantes de sa période de régularisation."),
			TRUE => Asset::icon('info-circle').' '.s("Indiquez 0 % si la vente est exonérée. La TVA déduite à l'achat est alors à reverser pour les années restantes de sa période de régularisation."),
		};
	} else if($data->e['acquisitionVat'] === NULL and $data->isSaleExemptionClosed) {
		$acquisitionVat = Asset::icon('exclamation-triangle').' '.s("La vente est soumise à TVA, sauf si la TVA payée à l'achat a été exclue du droit à déduction, comme pour un véhicule de tourisme.");
	} else if($data->e['acquisitionVat'] === NULL) {
		$acquisitionVat = Asset::icon('exclamation-triangle').' '.s("La cession est soumise à TVA si l'achat de l'immobilisation ouvrait droit à déduction, que la TVA ait été déduite ou non.");
	} else if($data->e['acquisitionVat'] === FALSE and $data->isSaleExemptionClosed) {
		// Le taux n'est plus proposé (`AssetLib::isSaleExemptWithoutDeduction()`) : la consigne dit quand indiquer 0
		if($data->isSaleOnDisposal) {
			$acquisitionVat = Asset::icon('info-circle').' '.s("La vente est soumise à TVA. Indiquez 0 % seulement si la TVA payée à l'achat a été exclue du droit à déduction, comme pour un véhicule de tourisme.");
		} else {
			$acquisitionVat = Asset::icon('info-circle').' '.s("La vente est soumise à TVA, sauf si la TVA payée à l'achat a été exclue du droit à déduction, comme pour un véhicule de tourisme. Retirez alors de l'écriture la TVA collectée au compte {value}.", \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT);
		}
	} else if($data->e['acquisitionVat'] === FALSE) {
		if($data->isSaleOnDisposal and $data->vatRateDefault === 0.0) {
			$acquisitionVat = Asset::icon('info-circle').' '.s("Gardez 0 % seulement si l'achat n'ouvrait pas droit à déduction. Sinon, la vente est soumise à TVA.");
		} else if($data->isSaleOnDisposal) {
			$acquisitionVat = Asset::icon('info-circle').' '.s("Indiquez 0 % seulement si l'achat n'ouvrait pas droit à déduction. Sinon, la vente est soumise à TVA.");
		} else if($data->vatRateSale > 0) {
			$acquisitionVat = Asset::icon('info-circle').' '.s("La vente est soumise à TVA si l'achat ouvrait droit à déduction. Sinon, retirez de l'écriture la TVA collectée au compte {value}.", \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT);
		} else {
			$acquisitionVat = Asset::icon('info-circle').' '.s("Si l'achat ouvrait droit à déduction, la vente est soumise à TVA. Ajoutez alors à l'écriture la TVA collectée au compte {value}.", \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT);
		}
	} else {
		$acquisitionVat = Asset::icon('info-circle').' '.s("La cession est soumise à TVA car l'immobilisation a donné lieu à déduction de TVA lors de son acquisition.");
	}

	$acquisitionVatAfter = ($acquisitionVat === '') ? '' : '<br />'.$acquisitionVat;

	// Un bien volé ou détruit n'est pas un bien qui disparaît sans justification : la TVA déduite reste acquise
	// sur la preuve du sinistre (article 207 de l'annexe II au CGI, III, 4, 2°, a). Les deux phrases de la note sont
	// deux paragraphes, sous la seule spirale de la note.
	$lossVatAfter = ($data->hasVat and $data->e['acquisitionVat'] !== FALSE)
		? '<p>'.s("La TVA déduite à l'achat n'est pas à reverser pour un bien volé ou détruit, à condition de garder la plainte ou la déclaration de sinistre.").'</p>'
		: '';

	if($data->isIndemnityEntered === FALSE and $data->isCashReceipts) {
		$infoLoss = '<p>'.s("Si l'assureur vous indemnise plus tard, enregistrez l'indemnité depuis l'opération bancaire, au compte {value} et sans TVA. Elle n'entre pas dans vos recettes.", \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS).'</p>'.$lossVatAfter;
	} else if($data->isIndemnityEntered === FALSE) {
		$infoLoss = '<p>'.s("Si l'assureur vous indemnise plus tard, enregistrez l'indemnité depuis l'opération bancaire, au compte {value} et sans TVA. Elle se rattachera à cette fiche.", \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS).'</p>'.$lossVatAfter;
	} else if($data->isIndemnityDateAsked) {
		$infoLoss = '<p>'.s("L'indemnité d'assurance d'un bien détruit ou volé est hors du champ de la TVA.").'</p>'.$lossVatAfter;
	} else if($data->isCashReceipts) {
		$infoLoss = '<p>'.s("L'indemnité n'est pas enregistrée par la sortie et n'entre pas dans vos recettes. Vous l'enregistrerez depuis l'opération bancaire, au compte {value} et sans TVA, quand elle apparaîtra sur votre relevé.", \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS).'</p>'.$lossVatAfter;
	} else {
		$infoLoss = '<p>'.s("L'indemnité n'est pas enregistrée par la sortie. Vous l'enregistrerez depuis l'opération bancaire, au compte {value} et sans TVA, quand elle apparaîtra sur votre relevé.", \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS).'</p>'.$lossVatAfter;
	}

	// La TVA d'un apport ou d'un retrait se lit comme celle d'une vente, au nom de ce qui sort. Celle de l'apport
	// est due au Trésor par l'apporteur, que la société bénéficiaire rembourse (article 283 du CGI).
	if($data->isDisposalInKind === FALSE or $data->hasSaleVat === FALSE) {
		$inKindVat = '';
	} else if($data->disposalReason === \asset\Asset::CONTRIBUTION and $data->isSaleWithoutDefaultVat and $data->e['acquisitionVat'] !== FALSE) {
		$inKindVat = Asset::icon('info-circle').' '.s("Indiquez 0 % si l'apport est exonéré. La TVA déduite à l'achat est alors à reverser pour les années restantes de sa période de régularisation.");
	} else if($data->disposalReason === \asset\Asset::CONTRIBUTION) {
		$inKindVat = match($data->e['acquisitionVat']) {
			TRUE => Asset::icon('info-circle').' '.s("L'apport est soumis à TVA car l'immobilisation a donné lieu à déduction de TVA lors de son acquisition. Vous la devez au Trésor, et la société bénéficiaire vous la verse en plus des titres."),
			NULL => Asset::icon('exclamation-triangle').' '.s("L'apport est soumis à TVA si l'achat de l'immobilisation ouvrait droit à déduction, que la TVA ait été déduite ou non."),
			FALSE => Asset::icon('info-circle').' '.s("Indiquez 0 % seulement si l'achat n'ouvrait pas droit à déduction. Sinon, l'apport est soumis à TVA."),
		};
	} else {
		$inKindVat = match($data->e['acquisitionVat']) {
			TRUE => Asset::icon('info-circle').' '.s("Le retrait est soumis à TVA car l'immobilisation a donné lieu à déduction de TVA lors de son acquisition."),
			NULL => Asset::icon('exclamation-triangle').' '.s("Le retrait est soumis à TVA si l'achat de l'immobilisation ouvrait droit à déduction. Sinon, indiquez 0 %."),
			FALSE => Asset::icon('info-circle').' '.s("Indiquez 0 % seulement si l'achat n'ouvrait pas droit à déduction. Sinon, le retrait est soumis à TVA."),
		};
	}

	// Avant le retour sur un produit déjà comptabilisé : son taux à 0 % rend aussi le reversement dû.
	if($data->vatReversalRender) {
		$t->qs('#panel-asset-dispose [data-wrapper="vatReversal"]')->outerHtml(new \asset\RegisterUi()->getDisposeVatReversalGroup($data->vatReversal));
	}

	// Le compte des titres et la ligne qui en dit la conséquence suivent la date saisie : le motif les montre
	// au JS d'après leur `data-dispose-reasons`, que l'exercice de cette date ouvre ou ferme à l'apport.
	$titlesReasons = $data->acceptDisposalTitles ? \asset\Asset::CONTRIBUTION : '';

	foreach(['#panel-asset-dispose [data-wrapper="titlesAccount"]', '#asset-dispose-titles'] as $selector) {

		$t->qs($selector)->setAttribute('data-dispose-reasons', $titlesReasons);

		if($data->disposalReason === \asset\Asset::CONTRIBUTION and $data->acceptDisposalTitles) {
			$t->qs($selector)->removeHide();
		} else {
			$t->qs($selector)->hide();
		}

	}

	// Le produit déjà comptabilisé : le panneau le dit déjà en tête, en permanence. Ce bandeau-ci ne
	// sert qu'à réclamer une saisie, il n'a plus lieu d'être et un second message redirait la même
	// chose deux fois.
	if($data->cOperationSold->notEmpty()) {

		$t->qs('#asset-dispose-information')->hide();

		return;

	}

	if($data->acceptSaleOperation) {
		$t->qs('#panel-asset-dispose [data-wrapper="saleOperation"]')->removeHide();
	} else {
		$t->qs('#panel-asset-dispose [data-wrapper="saleOperation"]')->hide();
	}

	// Avant de le montrer ou de le masquer : le groupe redessiné repart masqué.
	if($data->vatRateRender) {
		$t->qs('#panel-asset-dispose [data-wrapper="vatRate"]')->outerHtml(new \asset\RegisterUi()->getDisposeVatRateGroup($isSaleToggled, $data->vatRateDefault, $data->disposalReason));
	}

	if(($data->acceptSaleOperation and $data->hasSaleVat) or $data->isVatRateAsked or ($data->isDisposalInKindVatRateAsked and $data->hasSaleVat)) {
		$t->qs('#panel-asset-dispose [data-wrapper="vatRate"]')->removeHide();
	} else {
		$t->qs('#panel-asset-dispose [data-wrapper="vatRate"]')->hide();
	}

	// Aux encaissements, la vente que le panneau écrit tient à une règle de TVA que l'écran ne montre pas
	if($data->isVatOnDebits) {
		$vatOnDelivery = s("Votre structure déclare la TVA sur les débits, la TVA de cette vente est donc due à la date de cession.");
	} else if($data->eAncillarySale->notEmpty() and $data->eAncillarySale['partPercent'] < 100) {
		$vatOnDelivery = s("Ce bien est affecté pour {percent} % à une activité non agricole sur l'exercice {year}, la TVA de sa vente est donc due à la date de cession.", [
			'percent' => \asset\AncillaryUi::getPercent($data->eAncillarySale['partPercent']),
			'year' => \financialYear\FinancialYearUi::getYear($data->eFinancialYearSale),
		]);
	} else if($data->eAncillarySale->notEmpty()) {
		$vatOnDelivery = s("Ce bien est affecté à une activité non agricole sur l'exercice {year}, la TVA de sa vente est donc due à la date de cession.", [
			'year' => \financialYear\FinancialYearUi::getYear($data->eFinancialYearSale),
		]);
	} else {
		$vatOnDelivery = '';
	}

	if($data->acceptSaleOperation and $vatOnDelivery !== '') {
		$infoSale = $vatOnDelivery.$acquisitionVatAfter;
	} else if($data->acceptSaleOperation) {
		$infoSale = $acquisitionVat;
	} else if($data->isSaleOnDisposal) {
		$infoSale = s("Le produit de la vente n'est pas comptabilisé par la cession : il vous restera à l'enregistrer au livre journal, à la date de la cession, avec la créance sur l'acquéreur en contrepartie.").$acquisitionVatAfter;
	} else if($data->isFinancial and $data->isCashReceipts) {
		// Le prix d'une immobilisation cédée est exclu des recettes retenues pour le micro-BA (article 64 bis du CGI, I)
		$infoSale = s("Le prix de vente des titres ne compte pas dans vos recettes du micro-BA, et la plus-value se déclare à part.").$acquisitionVatAfter;
	} else {
		$infoSale = s("Le produit de la vente n'est pas comptabilisé par la cession : il vous restera à l'enregistrer depuis l'opération bancaire, lorsqu'elle apparaîtra sur votre relevé.").$acquisitionVatAfter;
	}

	$info = match($data->disposalReason) {

		\asset\Asset::SALE => $infoSale,

		\asset\Asset::CONTRIBUTION, \asset\Asset::WITHDRAWAL => $data->isDisposalInKindVatRateAsked ? $inKindVat : '',

		// Des titres annulés sortent sans prix, ce que le panneau montre déjà par son résultat
		\asset\Asset::SCRAPPING => $data->isFinancial ? '' : s("Une mise au rebut ne génère aucun produit : seules les écritures ci-dessous seront enregistrées."),

		\asset\Asset::LOSS => $infoLoss,

		NULL => '',

	};

	if($data->cOperationSell->notEmpty()) {

		if($isSaleToggled or $data->isDisposalInKind) {
			$manual = '';
		} else {
			$content = s("Ces écritures ne sont pas créées par {siteName}.");
			if($data->hasSaleVat and $data->vatRateSale > 0) {
				$content .= ' '.s("TVA collectée au taux de {vat} %.", ['vat' => $data->vatRateSale]);
			}

			$manual = \main\DesignUi::getCallout('todo', $content);
		}
		$manual .= new \asset\RegisterUi()->getPanelOperationsTable($data->cOperationSell);

		$t->qs('#panel-asset-dispose [data-wrapper="manual"]')->outerHtml(new \asset\RegisterUi()->getDisposeManualGroup($isSaleToggled, $manual, FALSE, $data->disposalReason));

		if($data->cOperationSettlement->notEmpty()) {

			// La pièce d'un apport s'écrit à la validation, mais pas le versement de sa TVA par la société, qui reste
			// à saisir depuis l'opération bancaire (décision 19)
			$settlement = ($data->disposalReason === \asset\Asset::CONTRIBUTION)
				? \main\DesignUi::getCallout('todo', s("Ces écritures ne sont pas créées par {siteName}."))
				: '';
			$settlement .= new \asset\RegisterUi()->getPanelOperationsTable($data->cOperationSettlement);

			$t->qs('#panel-asset-dispose [data-wrapper="settlement"]')->outerHtml(new \asset\RegisterUi()->getDisposeSettlementGroup($isSaleToggled, $settlement, FALSE, $data->disposalReason));

		}

	} else if($data->disposalReason === \asset\Asset::SALE and $data->isSaleOnDisposal === FALSE) {

		$info .= '<ul>';
			$info .= '<li>';
				$info .= $data->isFinancial
					? s("<b>créditer</b> le compte {value} (produit de cession d'immobilisation financière) du montant de la vente", $data->productClass)
					: s("<b>créditer</b> le compte {value} (produit de cession d'immobilisation) du montant HT", $data->productClass);
			$info .= '</li>';
			if($data->hasSaleVat and $data->vatRateSale > 0) {
				$info .= '<li>';
					$info .= s("<b>créditer</b> le compte {value} (TVA collectée) du montant de la TVA correspondante", \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT);
				$info .= '</li>';
			}
		$info .= '</ul>';

	}

	if($info === '') {
		$t->qs('#asset-dispose-information')->hide();
	} else {
		$t->qs('#asset-dispose-information')->innerHtml($info);
		$t->qs('#asset-dispose-information')->removeHide();
	}

});

new JsonView('getRecommendedDuration', function($data, AjaxTemplate $t) {

	$recommendation = new \asset\RegisterUi()->getDurationRecommandation(POST('accountLabel'), $data->cAmortizationDuration);

	if($recommendation) {
		$t->qs('#amortization-duration-recommandation')->innerHtml($recommendation);
		$t->qs('#amortization-duration-recommandation')->removeHide();
	} else {
		$t->qs('#amortization-duration-recommandation')->hide();
	}

	// Seul le formulaire du livre des recettes porte ce bloc (`RegisterUi`)
	if($data->isAmortizable) {
		$t->qs('[data-cash-receipts-duration]')->removeHide();
	} else {
		$t->qs('[data-cash-receipts-duration]')->hide();
	}

	// Asset.setRecommendations() relit le bloc une fois la réponse appliquée
	$t->qs('[data-fiscal-amortization-before]')->setAttribute('data-amortizable', $data->isAmortizable ? '1' : '0');

});

new JsonView('selectAsset', function($data, AjaxTemplate $t) {

	$t->qs('[name="amount"]')->setAttribute('min', 0);
	$t->qs('[name="amount"]')->setAttribute('max', $data->amountMax);
	$t->qs('[name="amount"]')->value($data->amountMax);

	if($data->isIndemnityDateAsked) {
		$t->qs('#operation-doAttach [data-wrapper="indemnityDate"]')->removeHide();
		$t->qs('#operation-doAttach [name="indemnityDate"]')->value($data->indemnityDate);
	} else {
		$t->qs('#operation-doAttach [data-wrapper="indemnityDate"]')->hide();
	}

});

?>
