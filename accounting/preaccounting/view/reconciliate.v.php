<?php
new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->canonical = \structure\StructureUi::urlConnected('/preaccounting/reconciliate');

	// Bornée à un compte bancaire par la tuile de son onglet, la page le nomme au-dessus de son titre
	$kicker = $data->eBankAccountFiltered->empty() ? '' : '<span>'.encode(new \bank\BankAccountUi()->getName($data->eBankAccountFiltered)).'</span>';

	// Avec les justificatifs, la page est celle de tous les rapprochements (PU-1) : son menu et son retour
	// suivent l'écran d'où l'on vient, et un lien direct la range dans la précomptabilité. Sans eux, elle
	// reste la page d'aujourd'hui (PU-7).
	if($data->eStructure->canProof()) {

		$t->nav = match($data->origin) {
			'bank' => 'bank',
			'proof' => 'proof',
			'cash' => 'cash',
			'invoice' => 'selling',
			'' => 'preaccounting',
		};

		// Le menu des ventes s'ouvre toujours sur une de ses rubriques
		if($data->origin === 'invoice') {
			$t->subNav = 'invoice';
		}

		$back = match($data->origin) {
			'bank' => \structure\StructureUi::urlBankOperations($data->eStructure),
			'proof' => \structure\StructureUi::urlProofs($data->eStructure),
			'cash' => \structure\StructureUi::urlCash($data->eRegister, $data->eStructure),
			'invoice' => \structure\StructureUi::urlSellingSalesInvoice($data->eStructure),
			'' => '',
		};

		$t->title = s("Rapprochements de {value}", $data->eStructure['name']);
		$t->mainTitle = \main\DesignUi::getPageHeader(s("Rapprocher les opérations bancaires"), back: $back, kicker: $kicker);

		if($data->counts['all'] > 0) {
			echo new \preaccounting\ReconciliateUi()->getTabs($data->origin, $data->eRegister, $data->counts, $data->source, $data->eBankAccountFiltered);
		}

		$empty = s("Il n'y a rien à rapprocher pour le moment !");

	} else {

		$t->nav = 'bank';
		$t->title = s("Rapprocher les opérations bancaires de {value}", $data->eStructure['name']);
		$t->mainTitle = \main\DesignUi::getPageHeader(
			s("Rapprocher les opérations bancaires").($data->cCashflow->notEmpty() ? ' '.\main\DesignUi::getCounter($data->cCashflow->count()) : ''),
			back: \structure\StructureUi::urlBankOperations($data->eStructure),
			kicker: $kicker
		);

		$empty = s("Il n'y a aucune opération bancaire à rapprocher pour le moment !");

	}

	// Un onglet vide quand l'autre ne l'est pas : l'import d'un relevé n'y changerait rien
	if($data->counts['all'] > 0 and $data->cCashflow->empty() and $data->cCash->empty()) {

		echo '<div class="util-empty">'.match($data->source) {
			'sale' => s("Il n'y a aucune vente à rapprocher pour le moment !"),
			'purchase' => s("Il n'y a aucun achat à rapprocher pour le moment."),
			'proof' => s("Il n'y a aucun justificatif à rapprocher pour le moment !"),
		}.'</div>';

	} else if($data->cCashflow->empty() and $data->cCash->empty()) {

		echo '<div class="util-empty">'.$empty.'</div>';

		if($data->eStructure->conf(\structure\Feature::class)['hasEnableBanking'] === FALSE) {

			echo '<div class="util-block-info">';
				echo \Asset::icon('fire', ['class' => 'util-block-icon']);

				echo '<p>';

				if($data->eImportLast->empty()) {

					echo s("Vous n'avez pas encore réalisé d'import bancaire.");

				} else {

					echo s("Votre dernier import bancaire a permis de faire des rapprochements jusqu'au {date}.", ['date' => \util\DateUi::numeric($data->eImportLast['endDate'], \util\DateUi::DATE)]);

				}

				echo '</p>';

				if($data->eBankAccount->notEmpty()) {

					if($data->eImportLast->empty()) {
						$text = s("Importer un premier relevé bancaire");
					} else {
						$text = s("Importer un relevé bancaire");
					}

					echo '<a class="btn btn-transparent" href="'.\structure\StructureUi::urlConnected('/banque/imports:import', $data->eStructure).'&id='.$data->eBankAccount['id'].'">'.$text.'</a>';

				}

			echo '</div>';

		}

	} else {

		echo new \preaccounting\ReconciliateUi()->list($data->eStructure, $data->cCashflow, $data->cCash, $data->nInvoicing);

	}

});


?>
