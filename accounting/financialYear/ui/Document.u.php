<?php
namespace financialYear;

Class DocumentUi {

	public function __construct() {

		\Asset::js('financialYear', 'financialYearDocument.js');

	}

	public function getAllDocuments(): array {

		// Pas d'icône par document : seules les familles en portent une, posée par getDocumentGroup()
		return [
			\financialYear\DocumentLib::INCOME_STATEMENT => ['accept' => NULL, 'label' => s("Compte de résultat")],
			\financialYear\DocumentLib::INCOME_STATEMENT_DETAILED => ['accept' => NULL, 'label' => s("Compte de résultat avec synthèse")],
			\financialYear\DocumentLib::SIG => ['accept' => NULL, 'label' => s("Soldes intermédiaires de gestion")],
			\financialYear\DocumentLib::ANCILLARY_RESULT => ['accept' => NULL, 'label' => s("Résultat de l'activité annexe")],
			\financialYear\DocumentLib::MANAGEMENT_FILE => ['accept' => NULL, 'label' => s("Dossier de gestion")],
			\financialYear\DocumentLib::ASSET_AMORTIZATION => ['accept' => NULL, 'label' => s("Amortissements")],
			\financialYear\DocumentLib::ASSET_ACQUISITION => ['accept' => NULL, 'label' => s("Acquisitions")],

			\financialYear\DocumentLib::BALANCE => ['accept' => NULL, 'label' => s("Balance")],
			\financialYear\DocumentLib::BALANCE_DETAILED => ['accept' => NULL, 'label' => s("Balance détaillée")],

			\financialYear\DocumentLib::CLOSING => ['accept' => 'acceptGenerateClose', 'label' => s("Bilan de clôture")],
			\financialYear\DocumentLib::CLOSING_DETAILED => ['accept' => 'acceptGenerateClose', 'label' => s("Bilan de clôture détaillé")],
			\financialYear\DocumentLib::CLOSING_PROVISIONAL => ['accept' => NULL, 'label' => s("Bilan de clôture"), 'temporary' => TRUE],
			\financialYear\DocumentLib::OPENING => ['accept' => 'acceptGenerateOpen', 'label' => s("Bilan d'ouverture")],
			\financialYear\DocumentLib::OPENING_DETAILED => ['accept' => 'acceptGenerateOpen', 'label' => s("Bilan d'ouverture détaillé")],
			\financialYear\DocumentLib::OPENING_PROVISIONAL => ['accept' => NULL, 'label' => s("Bilan d'ouverture"), 'temporary' => TRUE],
		];

	}

	/**
	 * @param string $after Ce qui suit les documents dans leur colonne, à gauche du dossier de gestion : les
	 *                      déclarations d'un exercice clôturé, que l'on vient moins chercher que ses documents.
	 */
	public function list(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $subscriptionClosed, File $eFileAccounting = new File(), string $after = ''): string {

		// Le livre des recettes ne tient que des comptes 6, 7 et de TVA : aucun des états
		// comptables n'existe, seuls le résultat de l'activité annexe, le dossier de gestion allégé,
		// le livre-journal des recettes et le registre des achats restent, et sans eux le bloc entier
		// disparaît plutôt que d'afficher un titre au-dessus du vide
		if(
			$eFinancialYear->isCashReceipts() and
			$eFinancialYear['hasCashReceiptsBook'] === FALSE and
			$eFinancialYear['microBooks'] === [] and
			$eFinancialYear['ancillaryResults'] === [] and
			$eFinancialYear['acceptManagementFile'] === FALSE
		) {
			return '';
		}

		\Asset::js('financialYear', 'financialYearDocument.js');

		$hasDocumentGenerating = ($eFinancialYear['cDocument']->notEmpty() and $eFinancialYear['cDocument']->contains(fn($e) => $e->isProcessing()));

		$isProvisional = ($eFinancialYear->isClosed() === FALSE);

		$h = '<div class="util-cards util-cards-2 util-cards-start">';

			if($eFinancialYear->isCashReceipts() === FALSE) {

				// En tête des documents et déjà ouvert : c'est la pièce de référence de l'exercice,
				// celle qu'on ouvre pour confronter les états calculés à ceux qu'a arrêtés le
				// cabinet. La replier la mettrait au même rang que les documents produits par
				// l'outil, alors qu'elle sert à les vérifier.
				$h .= new \financialYear\FinancialYearUi()->getAccountingFile($eStructure, $eFinancialYear, $eFileAccounting);

				// Source unique : ne liste que les bilans réellement affichables (définitif/provisoire selon l'état).
				$bilans = \financialYear\DocumentLib::getAvailableBilans($eFinancialYear);
				if($subscriptionClosed) {
					$bilans = array_values(array_diff($bilans, [DocumentLib::OPENING_PROVISIONAL]));
				}

				$h .= $this->getDocumentGroup($eStructure, $eFinancialYear, s("Bilans"), 'clipboard-data', $bilans, FALSE, $subscriptionClosed);

				$h .= $this->getDocumentGroup($eStructure, $eFinancialYear, s("Comptes de résultat"), 'graph-up-arrow', [
					\financialYear\DocumentLib::INCOME_STATEMENT,
					\financialYear\DocumentLib::INCOME_STATEMENT_DETAILED,
					\financialYear\DocumentLib::SIG,
					...$eFinancialYear['ancillaryResults']
				], $isProvisional, $subscriptionClosed);

				$h .= $this->getDocumentGroup($eStructure, $eFinancialYear, s("Balances"), 'journals', [
					\financialYear\DocumentLib::BALANCE,
					\financialYear\DocumentLib::BALANCE_DETAILED
				], $isProvisional, $subscriptionClosed);

				$h .= $this->getDocumentGroup($eStructure, $eFinancialYear, s("Immobilisations"), 'house', [
					\financialYear\DocumentLib::ASSET_AMORTIZATION,
					\financialYear\DocumentLib::ASSET_ACQUISITION
				], $isProvisional, $subscriptionClosed);

				$h .= $this->getFec($eFinancialYear, $subscriptionClosed);

			} else {

				$h .= $this->getDocumentGroup($eStructure, $eFinancialYear, s("Comptes de résultat"), 'graph-up-arrow', $eFinancialYear['ancillaryResults'], $isProvisional, $subscriptionClosed);

			}

			if($eFinancialYear['hasCashReceiptsBook']) {

				// Le livre ouvre la pile et lui donne son titre : le livre-journal des recettes et le registre
				// des achats, quand ils existent, en sont des extraits.
				$rows = $this->getCashReceiptsBookCell($eStructure, $eFinancialYear, $subscriptionClosed);

				foreach($eFinancialYear['microBooks'] as $document) {
					$rows .= $this->getDocumentCell($eStructure, $eFinancialYear, $document, $subscriptionClosed);
				}

				$h .= $this->getDeck(new \journal\CashReceiptsBookUi()->getPdfTitle(), 'journal-text', count($eFinancialYear['microBooks']) + 1, ($isProvisional or $eFinancialYear['isIncomeBookProvisional']), $rows);

			} else {
				$h .= $this->getDocumentGroup($eStructure, $eFinancialYear, ($eFinancialYear['purchaseBooks'] === []) ? s("Recettes") : s("Recettes et achats"), 'journal-text', $eFinancialYear['microBooks'], $eFinancialYear['isIncomeBookProvisional'], $subscriptionClosed);
			}

		$h .= '</div>';

		$h .= $after;

		// La synthèse de tous les documents, à leur droite et au-dessus d'eux au téléphone. Le titre reste au-dessus des
		// deux colonnes : le bloc s'aligne sur la première carte, et au téléphone il vient sous le titre
		if($eFinancialYear['acceptManagementFile']) {

			$h = \main\DesignUi::getLayoutAside('<div style="order: var(--util-layout-aside-rank-content)">'.$h.'</div>', $this->getManagementFile($eStructure, $eFinancialYear, $subscriptionClosed), 'md');

		}

		$h = '<div class="financial-year-documents mb-2"><h3>'.s("Documents").'</h3>'.$h.'</div>';

		if($hasDocumentGenerating === TRUE) {

			$attributes = [
				'id' => 'load-financial-year-check-generation',
				'onrender' => 'FinancialYearDocument.checkGeneration("'.\structure\StructureUi::urlConnected('/financialYear/pdf:check').'")',
			];

		} else {
			$attributes = [];
		}

		return '<div '.attrs($attributes).'>'.$h.'</div>';

	}

	/**
	 * Le dossier de gestion à part des piles : il ne s'ajoute pas aux autres documents, il les résume.
	 */
	protected function getManagementFile(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $subscriptionClosed): string {

		$document = DocumentLib::MANAGEMENT_FILE;

		$h = '<div class="util-block bg-secondary-tint" style="order: var(--util-layout-aside-rank-head)">';

			$h .= '<h3>'.s("Dossier de gestion").\overview\ManagementFileUi::getBetaStamp().'</h3>';
			$h .= '<p>'.($eFinancialYear->isCashReceipts() ?
				s("La synthèse de l'année.") :
				s("La synthèse de l'exercice, avec en annexe du PDF les principaux états financiers.")
			).'</p>';

			$h .= '<div class="flex-buttons">';

				if($subscriptionClosed === FALSE) {
					$h .= '<a href="'.$this->getDocumentUrl($eStructure, $document).'" class="btn btn-primary btn-sm">'.\Asset::icon('briefcase').' '.s("Ouvrir le dossier").'</a>';
				}

				$h .= $this->getDocumentPdf($eFinancialYear, $document);

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le fichier des écritures et son attestation, à part des états : ils ne se génèrent pas en PDF. Le nom du
	 * fichier ouvre le contrôle de conformité, qui avertit aussi quand le FEC est provisoire, et chaque format se
	 * télécharge sans passer par lui. Le livre des recettes n'en a pas : ses écritures n'ont pas toutes de
	 * contrepartie et le fichier ne s'équilibrerait pas. Abonnement fermé, le nom n'ouvre plus rien, comme celui
	 * des autres documents, et les formats restent téléchargeables.
	 */
	protected function getFec(FinancialYear $eFinancialYear, bool $subscriptionClosed): string {

		if($eFinancialYear->isCashReceipts() or $eFinancialYear['nOperation'] === 0) {
			return '';
		}

		$id = '&id='.$eFinancialYear['id'];

		$rows = '<div class="util-deck-row">';
			$rows .= $subscriptionClosed ?
				'<span class="util-deck-row-name">'.s("Fichier des écritures comptables").'</span>' :
				'<a href="'.\structure\StructureUi::urlConnected('/financialYear/fec:view').$id.'" class="util-deck-row-name">'.s("Fichier des écritures comptables").'</a>';
			$rows .= '<a data-ajax-download data-waiter href="'.\structure\StructureUi::urlConnected('/financialYear/fec:download').$id.'" class="btn btn-outline-primary btn-sm">'.\Asset::icon('filetype-txt').' '.s("TXT").'</a>';
			$rows .= '<a data-ajax-download data-waiter href="'.\structure\StructureUi::urlConnected('/financialYear/fec:downloadCsv').$id.'" class="btn btn-outline-primary btn-sm">'.\Asset::icon('filetype-csv').' '.s("CSV").'</a>';
		$rows .= '</div>';

		$count = 1;

		if(FinancialYearSetting::hasFecAttestation()) {

			$rows .= '<div class="util-deck-row">';
				$rows .= '<span class="util-deck-row-name">'.s("Attestation FEC").'</span>';
				$rows .= '<a data-ajax-download data-waiter href="'.\structure\StructureUi::urlConnected('/financialYear/:attestation').$id.'" class="btn btn-outline-primary btn-sm">'.\Asset::icon('file-pdf').' '.s("PDF").'</a>';
			$rows .= '</div>';

			$count++;

		}

		return $this->getDeck(s("FEC"), 'filetype-txt', $count, $eFinancialYear->isClosed() === FALSE, $rows);

	}

	public function getDocumentUrl(\structure\Structure $eStructure, string $document): string {

		return match(Document::getKind($document)) {
			DocumentLib::OPENING => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/bilan&balanceType=opening',
			DocumentLib::OPENING_DETAILED => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/bilan'.'&type=detailed&balanceType=opening',
			DocumentLib::OPENING_PROVISIONAL => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/bilan'.'&balanceType=opening-provisional',
			DocumentLib::CLOSING => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/bilan',
			DocumentLib::CLOSING_DETAILED => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/bilan'.'&type=detailed',
			DocumentLib::CLOSING_PROVISIONAL => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/bilan',

			DocumentLib::INCOME_STATEMENT => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/compte-de-resultat',
			DocumentLib::INCOME_STATEMENT_DETAILED => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/compte-de-resultat&type=detailed',
			DocumentLib::SIG => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/sig',
			DocumentLib::ANCILLARY_RESULT => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/activite-annexe',
			DocumentLib::MANAGEMENT_FILE => \structure\StructureUi::urlFinancialYear(eStructure:  $eStructure).'/etats-financiers/dossier-de-gestion',

			DocumentLib::ASSET_AMORTIZATION => \structure\StructureUi::urlAssets($eStructure),
			DocumentLib::ASSET_ACQUISITION => \structure\StructureUi::urlAssets($eStructure).'/acquisitions',

			DocumentLib::BALANCE => \structure\StructureUi::urlJournal($eStructure).'/balance',
			DocumentLib::BALANCE_DETAILED => \structure\StructureUi::urlJournal($eStructure).'/balance?precision='.\thirdParty\ThirdParty::model()->getPropertyRange('customerAccountNumber')[1],

			DocumentLib::INCOME_BOOK => \journal\IncomeBookUi::url($eStructure, Document::getYear($document)),
			DocumentLib::PURCHASE_BOOK => \journal\PurchaseBookUi::url($eStructure, Document::getYear($document)),
		};

	}

	protected function getDocumentGroup(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $title, string $icon, array $documents, bool $isProvisional, bool $subscriptionClosed): string {

		if($documents === []) {
			return '';
		}

		$rows = '';
		foreach($documents as $document) {
			$rows .= $this->getDocumentCell($eStructure, $eFinancialYear, $document, $subscriptionClosed);
		}

		return $this->getDeck($title, $icon, count($documents), $isProvisional, $rows);

	}

	protected function getDeck(string $title, string $icon, int $count, bool $isProvisional, string $rows): string {

		// L'épaisseur de la pile annonce ce qui est caché dessous : une feuille par document
		// replié, trois au plus
		$layers = min($count - 1, 3);

		$h = '<div class="util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').'">';

			$h .= \main\DesignUi::getDeckHead(
				$icon,
				'accounting',
				$title.($isProvisional ? '<span class="badge badge-primary">'.s("Provisoire").'</span>' : ''),
				p("{value} document", "{value} documents", $count),
				toggle: \main\DesignUi::getDeckToggle()
			);

			$h .= '<div class="util-deck-fold">';
				$h .= $rows;
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	private function getDocumentPdf(FinancialYear $eFinancialYear, string $document): string {

		if(isset($eFinancialYear['cDocument'][$document]) and $eFinancialYear['cDocument'][$document]->isProcessing()) {
			return '<span class="financial-year-document-generating">'.\Asset::icon('hourglass-split').' '.s("Génération en cours...").'</span>';
		}

		$attributes = [
			'data-ajax-download' => '',
			'href' => \structure\StructureUi::urlConnected('/financialYear/pdf:download').'&type='.$document.'&id='.$eFinancialYear['id'],
			'class' => 'btn btn-outline-primary btn-sm',
			'data-waiter' => s("Génération en cours..."),
		];

		return '<a '.attrs($attributes).'>'.\Asset::icon('file-pdf').' '.s("PDF").'</a>';

	}

	public function getDocumentCell(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $document, bool $subscriptionClosed): string {

		$allDocuments = $this->getAllDocuments();

		$label = match(Document::getKind($document)) {
			DocumentLib::INCOME_BOOK => PdfUi::getTitle($document, FALSE),
			DocumentLib::PURCHASE_BOOK => PdfUi::getTitle($document, FALSE, in_array($document, $eFinancialYear['purchaseBooksMicroEntreprise'], TRUE)),
			default => $allDocuments[$document]['label'],
		};

		// Pas de pastille d'icône sur les lignes : l'en-tête de la pile porte déjà celle de la
		// famille, la répéter à l'identique sur chaque document n'apprend rien.
		$h = '<div class="util-deck-row">';

			$name = $label;
			if(Document::getKind($document) === DocumentLib::ANCILLARY_RESULT) {
				$name .= \account\AncillaryUi::getBetaStamp();
			}
			if(Document::getKind($document) === DocumentLib::MANAGEMENT_FILE) {
				$name .= \overview\ManagementFileUi::getBetaStamp();
			}
			if($allDocuments[$document]['temporary'] ?? FALSE) {
				$name .= ' <span class="badge badge-primary">'.s("Provisoire").'</span>';
			}

			if($subscriptionClosed) {
				$h .= '<span class="util-deck-row-name">'.$name.'</span>';
			} else {
				$h .= '<a href="'.$this->getDocumentUrl($eStructure, $document).'" class="util-deck-row-name">'.$name.'</a>';
			}

			// L'ouverture provisoire est calculée / consultée à la volée (clôture de N-1)
			if($document !== DocumentLib::OPENING_PROVISIONAL) {

				$h .= $this->getDocumentPdf($eFinancialYear, $document);

			}

		$h .= '</div>';

		return $h;
	}

	/**
	 * Le livre de l'année, recettes, dépenses, matériel et hors recettes, par les téléchargements de ses onglets
	 * au livre journal : il n'est pas un document enregistré, et se produit à la demande.
	 */
	private function getCashReceiptsBookCell(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $subscriptionClosed): string {

		$name = s("Recettes et dépenses {year}", ['year' => FinancialYearUi::getYear($eFinancialYear)]);
		$query = '&financialYear='.$eFinancialYear['id'];

		$h = '<div class="util-deck-row">';

			// Le livre et ses fichiers passent par l'abonnement et la lecture de la comptabilité, que le rôle
			// d'analyse ne donne pas : sans eux, seul le nom reste
			if($subscriptionClosed or $eStructure->canAccounting() === FALSE) {
				$h .= '<span class="util-deck-row-name">'.$name.'</span>';
			} else {
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal" class="util-deck-row-name">'.$name.'</a>';
				$h .= '<a data-ajax-download href="'.\structure\StructureUi::urlConnected('/journal/cashReceiptsBook:downloadPdf', $eStructure).$query.'" class="btn btn-outline-primary btn-sm" data-waiter="'.s("Génération en cours...").'">'.\Asset::icon('file-pdf').' '.s("PDF").'</a>';
				$h .= '<a data-ajax-download href="'.\structure\StructureUi::urlConnected('/journal/cashReceiptsBook:downloadXlsx', $eStructure).$query.'" class="btn btn-outline-primary btn-sm">'.\Asset::icon('file-spreadsheet').' '.s("Tableur").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	public function getPdfLink(\structure\Structure $eStructure, Document $eDocument, string $type): string {

		if(($eStructure['eFinancialYear']['hasOperation'] ?? FALSE) === FALSE) {
			return '';
		}
		return $this->getPdfButton($eStructure['eFinancialYear'], $type);

	}

	public function getPdfButton(FinancialYear $eFinancialYear, string $type): string {

		return '<a href="'.\structure\StructureUi::urlConnected('/financialYear/pdf:download').'&type='.$type.'&id='.$eFinancialYear['id'].'" data-ajax-download class="btn btn-outline-secondary" data-waiter="'.s("Génération en cours...").'">'.\main\DesignUi::getGestureLabel('file-pdf', s("PDF")).'</a>';

	}

}
