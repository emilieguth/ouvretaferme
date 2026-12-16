<?php
namespace preaccounting;

Class PreaccountingUi {

	public function __construct() {

		\Asset::css('preaccounting', 'preaccounting.css');
		\Asset::js('preaccounting', 'preaccounting.js');

	}

	public function setPreaccountingMeta(\StructureTemplate $t, \structure\Structure $eStructure) {

		$t->title = s("Précomptabilité de {value}", $eStructure['name']);
		$t->canonical = \structure\StructureUi::urlConnected('/preaccounting/');

		$t->nav = 'preaccounting';

		$t->mainTitle = \main\DesignUi::getPageHeader(s("Précomptabilité"));

	}


	/**
	 * Au livre des recettes, l'import reporte les ventes, les achats et la caisse dans le livre : il ne
	 * passe aucune écriture que la structure lirait comme telle.
	 */
	public static function getImportTitle(\structure\Structure $eStructure): string {
		return $eStructure['eFinancialYear']->isCashReceipts() ? s("Import dans le livre des recettes") : s("Import en comptabilité");
	}

	public static function getImportPageTitle(\structure\Structure $eStructure): string {

		return $eStructure['eFinancialYear']->isCashReceipts() ?
			s("Import dans le livre des recettes de {value}", $eStructure['name']) :
			s("Import en comptabilité de {value}", $eStructure['name']);

	}

	/** @param string $header La bande de titre de l'écran, `\main\DesignUi::getPageHeader()` ou getMonthHeader() */
	public function setImportMeta(\StructureTemplate $t, \structure\Structure $eStructure, string $header): void {

		$t->title = self::getImportPageTitle($eStructure);
		$t->canonical = \structure\StructureUi::urlFinancialYear(NULL, $eStructure).'/import/ventes:synthese';

		$t->nav = 'accounting';
		$t->subNav = 'import';

		$t->mainTitle = $header;

	}

	/**
	 * Le titre de l'écran d'une source, sans geste : l'import de la source se fait en bas de sa liste,
	 * celui du mois depuis sa page.
	 */
	public function getMonthHeader(\structure\Structure $eStructure): string {

		return \main\DesignUi::getPageHeader(
			self::getImportTitle($eStructure),
			back: \structure\StructureUi::urlBase($eStructure).'/import/ventes:synthese'
		);

	}

	/**
	 * En dessous de ce nombre, poser le compte de chaque produit à la main reste un geste raisonnable ;
	 * au-delà, c'est le paramétrage par catégorie qui fait le travail.
	 */
	const PRODUCTS_MAX_MANUAL = 10;

	/**
	 * L'écran quand rien n'a été paramétré : l'import n'a aucun compte à donner aux articles vendus.
	 *
	 * ⚠️ Il s'ajoute à l'écran et ne le remplace pas : une structure peut avoir posé ses comptes article
	 * par article, auquel cas l'import marche et l'affiche n'annonce qu'un raccourci qu'elle n'a pas pris.
	 * Il passe en revanche après les états vides, qui, eux, interrompent : dire à une structure qui n'a
	 * rien vendu qu'il lui manque des comptes la ferait paramétrer avant d'en avoir l'usage.
	 *
	 * Le second geste ne s'offre qu'aux petits catalogues, où il tient : la phrase compte les produits
	 * plutôt que d'annoncer « quelques-uns », parce que c'est le nombre qui rend la proposition
	 * crédible ou absurde.
	 */
	public function getMissingProfileAccounts(\structure\Structure $eStructure, int $productsActive, ?string $type = NULL, ?string $from = NULL): string {

		$content = '<p>'.s("Vous pouvez paramétrer des numéros de comptes pour vos catégories de produits. Ainsi, tous vos articles et produits seront déjà configurés pour être importés dès que le rapprochement bancaire aura été fait !").'</p>';

		$buttons = '<a href="/company/configuration:updatePreaccounting?id='.$eStructure['id'].self::getOriginArguments($type, $from).'" class="btn btn-primary">'.s("Paramétrer maintenant").'</a>';

		if($productsActive > 0 and $productsActive < self::PRODUCTS_MAX_MANUAL) {

			$content .= '<p>'.p(
				"Vous avez <b>{value}</b> produit : vous pouvez aussi lui donner son numéro de compte directement.",
				"Vous avez <b>{value}</b> produits : vous pouvez aussi donner à chacun son numéro de compte directement.",
				$productsActive,
				['value' => $productsActive]
			).'</p>';

			$buttons .= '<a href="'.\structure\StructureUi::urlSellingProductsAll($eStructure).'" class="btn btn-outline-primary">'.s("Voir mes produits").'</a>';

		}

		return \main\DesignUi::getStartPoster(
			title: s("Vos numéros de compte de vente ne sont pas paramétrés"),
			content: $content,
			buttons: $buttons
		);

	}

	/**
	 * Ce qu'un écran de l'import ajoute à un lien sortant pour qu'on y revienne.
	 *
	 * La source de la liste et son mois voyagent avec l'origine : sans eux le retour se ferait sur la
	 * synthèse, et l'utilisateur perdrait la liste qu'il était en train de traiter. La synthèse, elle,
	 * n'a pas de mois et n'en pose pas.
	 */
	public static function getOriginArguments(?string $type, ?string $from): string {

		$arguments = '&origin=preaccounting';

		if($type !== NULL and $from !== NULL) {
			$arguments .= '&originType='.$type.'&originFrom='.$from;
		}

		return $arguments;

	}

	/**
	 * L'écran quand il n'y a rien à importer : ce qui bloque, et le geste qui le débloque.
	 *
	 * Il oriente et ne tient pas la file : aucune de ces cinq situations n'affiche de nombre. Un état
	 * d'objet — « en brouillon », « pas rapprochés » — n'en est pas un, il dit ce qu'est la chose.
	 */
	public function getEmpty(\structure\Structure $eStructure, array $emptyReason): string {

		[$title, $content, $buttons] = match($emptyReason['reason']) {
			\preaccounting\ResumeLib::EMPTY_CASH_DRAFT => $this->getEmptyCashDraft($eStructure, $emptyReason),
			\preaccounting\ResumeLib::EMPTY_BANK_UNRECONCILED => $this->getEmptyBankUnreconciled($eStructure, $emptyReason),
			\preaccounting\ResumeLib::EMPTY_BANK_NO_MOVEMENT => $this->getEmptyBankNoMovement($eStructure, $emptyReason),
			\preaccounting\ResumeLib::EMPTY_NO_TRACE => $this->getEmptyNoTrace($eStructure, $emptyReason),
			\preaccounting\ResumeLib::EMPTY_NO_ACTIVITY => $this->getEmptyNoActivity($eStructure, $emptyReason),
			\preaccounting\ResumeLib::EMPTY_OTHER_YEAR => $this->getEmptyOtherYear($eStructure, $emptyReason),
			\preaccounting\ResumeLib::EMPTY_NOTHING => $this->getEmptyNothing($eStructure),
		};

		return \main\DesignUi::getStartPoster(
			title: $title,
			content: $content,
			buttons: $buttons
		);

	}

	/**
	 * ⚠️ « Encore » est duratif ici — il veut dire « toujours », et reste vrai qu'un cahier n'ait
	 * jamais été validé ou qu'il ait été rouvert. Ne pas l'aligner sur le cas bancaire, qui l'a perdu
	 * parce qu'il y était inchoatif et présumait une première fois.
	 */
	private function getEmptyCashDraft(\structure\Structure $eStructure, array $emptyReason): array {

		if($emptyReason['eRegister']->empty()) {

			return [
				s("Vos cahiers de caisse ne sont pas validés"),
				'',
				'<a href="'.\structure\StructureUi::urlCash(eStructure: $eStructure).'" class="btn btn-primary">'.s("Voir mes cahiers de caisse").'</a>',
			];

		}

		// Le mois seul suffit tant que l'exercice tient dans une année civile. Trente exercices du parc
		// sont à cheval, dont huit de plus de douze mois : là, le mois seul ne désigne rien.
		$eFinancialYear = $eStructure['eFinancialYear'];
		$overlaps = $eFinancialYear->overlapsYears();

		$month = \util\DateUi::getMonthName((int)mb_substr($emptyReason['month'], 5, 2))
			.($overlaps ? ' '.mb_substr($emptyReason['month'], 0, 4) : '');
		$url = \structure\StructureUi::urlCash($emptyReason['eRegister'], $eStructure).'&month='.$emptyReason['month'];

		return [
			$emptyReason['single']
				? s("Il reste des opérations à valider en {month} dans votre cahier de caisse", ['month' => $month])
				: s("Votre cahier de caisse a des opérations à valider depuis {month}", ['month' => $month]),
			'',
			// Le bouton nomme le mois où il mène, y compris quand la phrase dit « depuis » : c'est le
			// plus ancien dans les deux cas, et c'est lui qui débloque l'import au plus tôt.
			'<a href="'.$url.'" class="btn btn-primary">'.s("Ouvrir le cahier de {month}", ['month' => $month]).'</a>',
		];

	}

	private function getEmptyBankUnreconciled(\structure\Structure $eStructure, array $emptyReason): array {

		$buttons = '<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'" class="btn btn-primary">'.s("Rapprocher mes opérations").'</a>';

		// Le second bouton ne se rend que si un mois échu porte des règlements sans trace : l'écran
		// voisin refuse un mois nul, absent du sommaire ou non échu, et le lien mènerait à une erreur.
		if($emptyReason['pendingMonth'] !== NULL) {

			$buttons .= '<a href="'.\structure\StructureUi::urlBase($eStructure).'/import/ventes:regulariser?month='.$emptyReason['pendingMonth'].'" class="btn btn-outline-primary">'.s("Voir les règlements sans trace").'</a>';

			$content = '<p>';
				$content .= s("Avec {siteName}, vous pouvez rapprocher les règlements de vos ventes avec vos opérations bancaires ou importer ces règlements dans vos cahiers de caisse.");
				$content .= '<br />';
				$content .= s("Les <b>règlements sans trace</b> sont des règlements enregistrés sur vos ventes mais qui ne sont rattachés à aucun paiement effectif.");
				$content .= '<br />';
				$content .= s("Rendez-vous sur la liste de vos règlements sans trace pour effectuer ce rapprochement.");
				$content .= '<br />';
				$content .= ($eStructure['eFinancialYear']->isCashReceipts() ? s("Une fois les règlements rapprochés avec vos opérations bancaires, vous pourrez importer vos ventes et les paiements directement dans le livre des recettes.") : s("Une fois les règlements rapprochés avec vos opérations bancaires, vous pourrez importer vos ventes et les paiements directement en comptabilité."));
			$content .= '<p>';

		} else {

			$content = '<p>';
				$content .= s("Avec {siteName}, vous pouvez rapprocher vos opérations bancaires avec vos ventes.");
				$content .= '<br />';
				$content .= ($eStructure['eFinancialYear']->isCashReceipts() ? s("Une fois les règlements rapprochés avec vos opérations bancaires, vous pourrez importer vos ventes et les paiements directement dans le livre des recettes.") : s("Une fois les règlements rapprochés avec vos opérations bancaires, vous pourrez importer vos ventes et les paiements directement en comptabilité."));
			$content .= '<p>';

		}

		return [s("Vos opérations bancaires ne sont pas rapprochées"), $content, $buttons];

	}

	private function getEmptyBankNoMovement(\structure\Structure $eStructure, array $emptyReason): array {

		return [
			s("Votre compte bancaire ne contient aucun mouvement"),
			// « A bien été établie » et non « est faite » : la phrase affirme un événement passé, ce que
			// le discriminant prouve, et ne revendique pas une connexion encore valide, que le geste ne
			// demande pas. Sans adverbe non plus : « aucun mouvement n'en est encore arrivé » serait
			// faux d'une structure qui en a eu et les a supprimés.
			'<p>'.($eStructure['eFinancialYear']->isCashReceipts() ? s("Une connexion bancaire a bien été établie, mais ce compte ne contient aucun mouvement à rapprocher. Sans mouvement, rien ne peut entrer dans le livre.") : s("Une connexion bancaire a bien été établie, mais ce compte ne contient aucun mouvement à rapprocher. Sans mouvement, rien ne peut entrer en comptabilité.")).'</p>',
			'<a href="'.\structure\StructureUi::urlConnected('/banque/imports:import', $eStructure).'&id='.$emptyReason['eBankAccount']['id'].'" class="btn btn-primary">'.s("Importer un relevé bancaire").'</a>'
			.'<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'" class="btn btn-outline-primary">'.s("Voir mon compte bancaire").'</a>',
		];

	}

	/**
	 * Sans compte bancaire, la trace qui manque est un compte ou un cahier. Avec un compte qui n'a encore
	 * aucune opération, ce sont ses opérations, et proposer d'ajouter un compte serait faux.
	 *
	 * Les gestes portent le vocabulaire de leur destination et non celui de l'étape suivante : on ajoute
	 * un compte bancaire avant de le connecter, on configure un cahier avant de l'ouvrir. Promettre le
	 * second pas en sautant le premier ferait arriver l'utilisateur sur un écran dont le titre ne reprend
	 * pas le mot du bouton.
	 */
	private function getEmptyNoTrace(\structure\Structure $eStructure, array $emptyReason): array {

		$eBankAccount = $emptyReason['eBankAccount'];
		$gestures = [];

		if($eBankAccount->empty()) {

			$title = s("Ajoutez un compte bancaire ou un cahier de caisse");
			$content = '<p>'.($eStructure['eFinancialYear']->isCashReceipts() ? s("Au livre des recettes, vos ventes entrent au moment de leur règlement. {siteName} retrouve ces règlements dans les opérations de votre compte bancaire ou dans vos cahiers de caisse.") : s("En comptabilité de trésorerie, vos ventes entrent en comptabilité au moment de leur règlement. {siteName} retrouve ces règlements dans les opérations de votre compte bancaire ou dans vos cahiers de caisse.")).'</p>';

			if($eStructure['canCreateBankAccount']) {
				$gestures[] = [\structure\StructureUi::urlBankOperations($eStructure), s("Ajouter un compte bancaire")];
			}

			// Voir ses cahiers ne demande que la lecture de la comptabilité, déjà exigée par cet écran.
			if($eStructure['hasRegister']) {
				$gestures[] = [\structure\StructureUi::urlCash(eStructure: $eStructure), s("Voir mes cahiers de caisse")];
			} else if($eStructure['canCreateRegister']) {
				$gestures[] = [\structure\StructureUi::urlCash(eStructure: $eStructure), s("Configurer mon cahier de caisse")];
			}

		} else {

			$title = s("Il manque vos opérations bancaires");
			$content = '<p>'.s("Votre compte bancaire n'a encore aucune opération, et sans elles aucun règlement ne se rapproche de vos ventes.").'</p>';

			if($eBankAccount['canImport']) {
				$gestures[] = [\structure\StructureUi::urlConnected('/banque/imports:import', $eStructure).'&id='.$eBankAccount['id'], s("Importer un relevé bancaire")];
			}

			if($eBankAccount['canConnect']) {
				$gestures[] = [\structure\StructureUi::urlConnected('/bank/account:connect', $eStructure).'&id='.$eBankAccount['id'], s("Connecter mon compte bancaire")];
			}

		}

		// Les gestes sont rangés par ordre d'importance et chacun dépend d'un droit : le premier qui reste
		// est le geste de l'état vide, plein, les autres en contour.
		$buttons = '';

		foreach($gestures as $position => [$url, $label]) {
			$buttons .= '<a href="'.$url.'" class="btn '.($position === 0 ? 'btn-primary' : 'btn-outline-primary').'">'.$label.'</a>';
		}

		return [
			$title,
			$content,
			$buttons,
		];

	}

	/**
	 * Le constat se conditionne comme le bouton : dire « aucune vente » à une structure qui vend
	 * serait le même mensonge que lui proposer d'en créer une.
	 */
	private function getEmptyNoActivity(\structure\Structure $eStructure, array $emptyReason): array {

		// À l'engagement, la vente n'attend pas son règlement : la phrase de la trésorerie, qui passe par
		// le rapprochement, n'y décrirait pas son chemin. Celle-ci reprend la page d'aide sur la TVA à
		// l'engagement.
		if($emptyReason['accrual']) {

			$content = s("Avec {siteName}, vous pouvez gérer votre commercialisation. En comptabilité à l'engagement, une facture entre dans votre livre-journal à sa date, puis est lettrée automatiquement avec le paiement au moment où il est détecté. Une vente sans facture y entre à sa date de livraison, une fois son mois terminé.");

		} else {

			$content = s("Avec {siteName}, vous pouvez gérer votre commercialisation puis rapprocher les encaissements avec <linkCashflow>vos opérations bancaires</linkCashflow> ou les importer dans <linkCash>vos cahiers de caisse</linkCash>.<br /><br />Une fois fait, vous pourrez importer vos ventes, factures, opérations de caisse en comptabilité facilement.", [
				// Les aides et non le chemin à la main : `urlBase()` pose la barre de tête, et sans elle
				// le lien est relatif, donc résolu contre la balise `<base>` du document et non contre
				// la racine du site.
				'linkCashflow' => '<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'">',
				'linkCash' => '<a href="'.\structure\StructureUi::urlCash(eStructure: $eStructure).'">',
			]);

		}

		// La page importe aussi les factures reçues : une structure à la plateforme agréée qui ne vend pas
		// dans le produit arrive ici avant sa première facture, et son geste est celui des achats
		if($eStructure->conf(\structure\Feature::class)['hasPdp']) {
			$buttons = '<a href="'.\structure\StructureUi::urlInvoicingBuy($eStructure).'" class="btn btn-primary">'.s("Voir mes factures d'achat").'</a>';
			$buttons .= '<a href="'.\structure\StructureUi::urlSellingSales($eStructure).'" class="btn btn-outline-primary">'.s("Créer ma première vente").'</a>';
		} else {
			$buttons = '<a href="'.\structure\StructureUi::urlSellingSales($eStructure).'" class="btn btn-primary">'.s("Créer ma première vente").'</a>';
		}

		return [
			($eStructure['eFinancialYear']->isCashReceipts() ? s("Rien à importer sur cette année") : s("Rien à importer sur cet exercice")),
			'<p>'.$content.'</p>',
			$buttons,
		];

	}

	/**
	 * Le travail est à un exercice de là, sur un exercice que personne n'a choisi de regarder : le
	 * produit ouvre le plus récent. Le suivant n'est donc pas une action mais un changement de point
	 * de vue, et le produit sait déjà en changer — `?financialYear` est ce que lit loadFinancialYear().
	 */
	private function getEmptyOtherYear(\structure\Structure $eStructure, array $emptyReason): array {

		$eFinancialYear = $emptyReason['eFinancialYearElsewhere'];
		$url = \structure\StructureUi::urlBase($eStructure).'/import/ventes:synthese?financialYear='.$eFinancialYear['id'];

		return [
			($eStructure['eFinancialYear']->isCashReceipts() ? s("Rien à importer sur l'année {year}", ['year' => \financialYear\FinancialYearUi::getYear($eStructure['eFinancialYear'])]) : s("Rien à importer sur l'exercice {year}", ['year' => \financialYear\FinancialYearUi::getYear($eStructure['eFinancialYear'])])),
			'',
			'<a href="'.$url.'" class="btn btn-primary">'.($eFinancialYear->isCashReceipts() ? s("Voir l'année {year}", ['year' => \financialYear\FinancialYearUi::getYear($eFinancialYear)]) : s("Voir l'exercice {year}", ['year' => \financialYear\FinancialYearUi::getYear($eFinancialYear)])).'</a>',
		];

	}

	/**
	 * De l'activité, mais rien d'importable sur aucun exercice : il n'y a pas de geste à proposer, et
	 * lui en donner un l'enverrait travailler pour rien. L'absence de bouton est la réponse, pas un
	 * oubli.
	 */
	private function getEmptyNothing(\structure\Structure $eStructure): array {

		if($eStructure['eFinancialYear']->isCashReceipts()) {
			return [
				s("Rien à importer sur cette année"),
				'<p>'.s("Vos ventes et vos règlements sont bien là, mais aucun n'est éligible à l'import sur cette année.").'</p>',
				'',
			];
		}

		return [
			s("Rien à importer sur cet exercice"),
			'<p>'.s("Vos ventes et vos règlements sont bien là, mais aucun n'est éligible à l'import sur cet exercice.").'</p>',
			'',
		];

	}

	/**
	 * La valeur des ventes d'un client déclaré en autoconsommation vient du point de clôture, jamais de l'import,
	 * qui n'écrit de leurs règlements que la contrepartie.
	 */
	public function getSelfConsumptionInfo(\structure\Structure $eStructure): string {

		$eFinancialYear = $eStructure['eFinancialYear'];
		$year = \financialYear\FinancialYearUi::getYear($eFinancialYear);

		$content = s("Les règlements de vos clients en autoconsommation sont importés sur leur compte de contrepartie, et non en vente. Vous saisissez la valeur de leurs ventes à la clôture de l'exercice.").' ';
		$content .= '<a href="'.\financialYear\ClosingSelfConsumptionUi::url($eStructure, $eFinancialYear).'">'.s("Voir l'autoconsommation de {year}", ['year' => $year]).'</a>';

		$h = \main\DesignUi::getCallout('info', $content);

		return $h;

	}

	/**
	 * @param $imported le mois que sa page vient d'importer, avec le nombre d'opérations entrées
	 */
	public function check(\structure\Structure $eStructure, array $summary, bool $canImport, array $imported = []): string {

		if($eStructure['eFinancialYear']['status'] === \financialYear\FinancialYear::CLOSE) {

			$h = \main\DesignUi::getCallout('info', ($eStructure['eFinancialYear']->isCashReceipts() ? s("L'année {value} est clôturée, aucune écriture ne peut y être ajoutée.", \financialYear\FinancialYearUi::getYear($eStructure['eFinancialYear'])) : s("L'exercice comptable {value} est clos, aucune écriture ne peut y être ajoutée.", \financialYear\FinancialYearUi::getYear($eStructure['eFinancialYear']))));

			return $h;

		}

		// Les mois restent dans l'ordre du calendrier : leur état se lit sur chacun, pas dans un tri.
		// Un mois qui n'a que des ventes en attente de son échéance, ou des règlements qui attendent
		// leur document, n'a rien à importer mais quelque chose à dire.
		$monthsActive = array_filter($summary['months'], fn($month) => $this->hasImportContent($month));
		// Un mois à venir n'a rien, ce n'est pas la peine de le dire
		$monthsNone = array_filter($summary['months'], fn($month) => $this->hasImportContent($month) === FALSE and $month['future'] === FALSE);

		$h = $this->getImportResume($eStructure, $summary);

		if($monthsActive !== []) {

			$h .= '<div class="util-cards util-cards-3 util-cards-start mt-2">';
				foreach($monthsActive as $month) {
					$h .= $this->getImportMonth($eStructure, $month, $canImport, $imported[$month['date']] ?? NULL);
				}
			$h .= '</div>';

		}

		if($monthsNone !== []) {

			$h .= '<h2 class="preaccounting-import-section">'.s("Rien à importer").'</h2>';
			$h .= '<div class="preaccounting-import-none">';
				$h .= s("Aucune opération sur {months}.", [
					'months' => implode(', ', array_map(fn($month) => $this->getMonthName($month['date'], ucfirst: FALSE), $monthsNone)),
				]);
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Bandeau de tête : ce qui reste à importer sur l'exercice, la part déjà faite et la frise des mois.
	 */
	public function getImportResume(\structure\Structure $eStructure, array $summary): string {

		$h = '<div id="preaccounting-import-resume" class="util-card preaccounting-import-resume">';

			$h .= '<div class="preaccounting-import-resume-headline">';
				// Ce que les boutons des mois importeraient, comme la tête de chaque carte : ce qui reste à
				// compléter se dit dans la légende, sous la barre
				if($summary['remaining'] === 0) {
					$h .= s("Toutes vos opérations sont importées");
				} else if($summary['ready'] === 0) {
					$h .= s("Aucune opération n'est prête à être importée");
				} else {
					$h .= p(
						"<b>{value}</b> opération attend d'être importée",
						"<b>{value}</b> opérations attendent d'être importées",
						$summary['ready'],
						['value' => $summary['ready']]);
				}
			$h .= '</div>';

			$h .= \main\DesignUi::getProgress([[$summary['imported'], 'success']], $summary['total'], attributes: ['class' => 'preaccounting-import-progress']);

			$h .= '<div class="preaccounting-import-legend">';

				$h .= '<span>'.p(
					"<b>{value}</b> opération déjà importée",
					"<b>{value}</b> opérations déjà importées",
					$summary['imported'],
					['value' => $summary['imported']],
					).'</span>';

				if($summary['incomplete'] > 0) {
					$h .= '<span class="preaccounting-import-legend-incomplete">';
						$h .= \Asset::icon('journal-text').' ';
						$h .= p("{value} opération à compléter", "{value} opérations à compléter", $summary['incomplete']);
					$h .= '</span>';
				}

				if($summary['blocked'] > 0) {
					$h .= '<span class="preaccounting-import-legend-blocked">';
						$h .= \Asset::icon('exclamation-triangle-fill').' ';
						$h .= p("{value} opération bloquée par un cahier de caisse mal configuré", "{value} opérations bloquées par un cahier de caisse mal configuré", $summary['blocked']);
					$h .= '</span>';
				}

				if($summary['pendingCount'] > 0) {
					$h .= '<span class="preaccounting-import-legend-pending">';
						$h .= \Asset::icon('exclamation-triangle-fill').' ';
						$h .= p("{value} règlement à traiter", "{value} règlements à traiter", $summary['pendingCount']);
					$h .= '</span>';
				}

			$h .= '</div>';

			$h .= '<div class="util-timeline preaccounting-import-timeline">';

				foreach($summary['months'] as $month) {

					$class = match($month['state']) {
						ResumeLib::MONTH_TODO => 'util-timeline-todo',
						ResumeLib::MONTH_PENDING => 'preaccounting-import-timeline-pending',
						ResumeLib::MONTH_DONE => 'util-timeline-done',
						ResumeLib::MONTH_NONE => 'util-timeline-none',
					};

					$content = '<small>'.ucfirst(\util\DateUi::getMonthName((int)mb_substr($month['date'], 5, 2), 'short')).'</small>';
					$content .= '<b>'.match($month['state']) {
						ResumeLib::MONTH_TODO => $month['ready'],
						ResumeLib::MONTH_PENDING => $month['pending']['count'],
						ResumeLib::MONTH_DONE => \Asset::icon('check-lg'),
						ResumeLib::MONTH_NONE => '–',
					}.'</b>';

					if($month['blocked'] > 0) {
						$content .= '<span class="preaccounting-import-timeline-blocked">'.\Asset::icon('exclamation-triangle-fill').'</span>';
					} else if($month['incomplete'] > 0 or $month['remaining'] > $month['todo']) {
						// Ce qui reste hors du bouton se complète, une opération bancaire à attribuer comme un compte manquant
						$content .= '<span class="preaccounting-import-timeline-blocked preaccounting-import-timeline-incomplete">'.\Asset::icon('journal-text').'</span>';
					} else if($month['pending']['count'] > 0) {
						$content .= '<span class="preaccounting-import-timeline-blocked preaccounting-import-timeline-pending-pin">'.\Asset::icon('exclamation-triangle-fill').'</span>';
					}

					if($this->hasImportContent($month) === FALSE) {
						$h .= '<span class="util-timeline-month '.$class.'">'.$content.'</span>';
					} else {
						$h .= '<a '.attr('onclick', 'Preaccounting.goToImportMonth("'.$this->getMonthAnchor($month['date']).'")').' class="util-timeline-month '.$class.'">'.$content.'</a>';
					}

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un mois de l'exercice, sous forme de pile dépliable : ses sources d'un côté, ce qui reste et ce
	 * qui est déjà passé en comptabilité de l'autre. Dépliée tant qu'il reste à faire.
	 *
	 * La tête sépare ce que le bouton importera de ce qui se complète sur l'écran de chaque source, et
	 * le bouton vient seul en bas, après les sources qu'il emporte.
	 *
	 * Juste après son import, le mois porte le compte rendu `$imported`.
	 */
	public function getImportMonth(\structure\Structure $eStructure, array $month, bool $canImport, ?int $imported = NULL): string {

		// Une opération bancaire désactivée demande un geste à l'écran de la banque : sa source se range avec ce
		// qui reste à faire, même sans rien que le bouton importe. Une opération non proposée n'est pas dans la
		// liste de la source, elle a sa rangée (getImportUnproposed())
		$sourcesTodo = array_filter($month['sources'], fn($source) => $source['todo'] > 0 or $source['declined'] > 0);
		// Une source sans rien à importer reste visible si elle a déjà passé quelque chose, attend son
		// échéance ou porte des règlements qui attendent leur document
		$sourcesDone = array_filter($month['sources'], fn($source) => $source['todo'] === 0 and $source['declined'] === 0 and ($source['imported'] > 0 or $source['later'] > 0 or $this->getSourceWaiting($source) > 0));

		$isTodo = in_array($month['state'], [ResumeLib::MONTH_TODO, ResumeLib::MONTH_PENDING]);
		$isSettled = ($isTodo === FALSE and $month['later'] === 0 and $month['waiting'] === 0);

		// L'épaisseur de la pile annonce ce qu'elle contient : elle ne se voit qu'une fois repliée
		$layers = min(count($sourcesTodo) + count($sourcesDone) - 1, 3);

		// Le seul nombre en couleur de la carte est celui que le bouton importe
		$classes = ['util-deck', 'preaccounting-import-month-sources-neutral'];
		if($layers > 0) {
			$classes[] = 'util-deck-'.$layers;
		}
		if($isSettled === FALSE) {
			$classes[] = 'util-deck-open';
		}
		if($imported !== NULL) {
			$classes[] = ($month['todo'] === 0) ? 'util-deck-accent-success' : 'util-deck-accent-todo';
		}
		// Le flash salue ce qui est entré : un import qui n'a rien pris n'a rien à saluer
		if($imported > 0) {
			$classes[] = 'util-flash util-flash-success';
		}

		// Une source bloquée n'a rien de prêt : ce qui manque à l'importable se complète
		$incomplete = $month['todo'] - $month['ready'];

		// Les opérations bancaires sans écriture n'ont que leur rangée : la tête ne les compte pas
		$aside = '';

		if($month['ready'] > 0) {
			$aside .= '<div class="preaccounting-import-month-todo">'.s("{value} à importer", $month['ready']).'</div>';
		}

		if($incomplete > 0) {
			$aside .= '<div class="preaccounting-import-month-incomplete">'.s("{value} à compléter", $incomplete).'</div>';
		}

		if($month['pending']['count'] > 0) {
			$aside .= '<div class="preaccounting-import-month-pending">'.s("{value} à traiter", $month['pending']['count']).'</div>';
		}

		if($month['declined'] > 0) {
			$aside .= '<div class="preaccounting-import-month-incomplete">'.s("{value} à attribuer", $month['declined']).'</div>';
		}

		$percent = ($month['total'] > 0) ? round($month['imported'] / $month['total'] * 100) : 0;

		$h = '<div id="'.$this->getMonthAnchor($month['date']).'" class="'.implode(' ', $classes).'">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				$isSettled ? '<span class="color-success">'.\Asset::icon('check-lg').'</span>' : '',
				$this->getMonthName($month['date']).($month['current'] ? '<span class="badge badge-neutral">'.s("Mois en cours").'</span>' : ''),
				aside: $aside,
				after: '<span class="preaccounting-import-month-bar"><div style="width: '.$percent.'%"></div></span>',
				attributes: ['class' => 'preaccounting-import-month'],
				titleAttributes: ['class' => 'preaccounting-import-month-name'],
				toggle: \main\DesignUi::getDeckToggle()
			);

			if($imported !== NULL) {

				$h .= '<div class="util-deck-band util-deck-band-state">';
					if($imported === 0) {
						$h .= s("Aucune opération importée");
					} else {
						$h .= p("{value} opération importée", "{value} opérations importées", $imported);
					}
				$h .= '</div>';

			}

			$h .= '<div class="util-deck-fold">';

				foreach($sourcesTodo as $source) {
					$h .= $this->getImportSource($eStructure, $month, $source);
				}

				foreach($sourcesDone as $source) {
					$h .= $this->getImportSource($eStructure, $month, $source);
				}

				if($month['unproposed'] > 0) {
					$h .= $this->getImportUnproposed($eStructure, $month);
				}

				if($month['pending']['count'] > 0) {
					$h .= $this->getImportPending($eStructure, $month);
				}

			$h .= '</div>';

			if($canImport and $month['ready'] > 0) {

				$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-1">';
					$h .= '<a href="'.ImportUi::url($eStructure, $month['date']).'" class="btn btn-sm btn-accounting-light">'.\Asset::icon('magic').' '.p("Importer l'opération", "Importer les {value} opérations", $month['ready']).'</a>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une source d'un mois : cliquable vers son écran d'import tant qu'elle a quelque chose à importer ou
	 * des règlements qui attendent leur document, que cet écran nomme.
	 */
	private function getImportSource(\structure\Structure $eStructure, array $month, array $source): string {

		if($source['blocked'] !== NULL) {

			[$reason, $url] = match($source['blocked']) {
				ResumeLib::BLOCKED_ACCOUNT_NUMBER => [
					s("Numéro de compte manquant, à configurer"),
					\structure\StructureUi::urlConnected('/cash/register:update', $eStructure).'&id='.$source['eRegister']['id'].'&origin=preaccounting',
				],
				ResumeLib::BLOCKED_ACCOUNTS => [
					s("Numéros de compte des opérations manquants, à configurer"),
					\structure\StructureUi::urlConnected('/cash/register:update', $eStructure).'&id='.$source['eRegister']['id'].'&origin=preaccounting',
				],
				ResumeLib::BLOCKED_NOT_CLOSED => [
					s("Cahier de caisse à valider"),
					\structure\StructureUi::urlCash($source['eRegister']),
				],
			};

			$h = '<a href="'.$url.'" class="util-deck-row preaccounting-import-source-lines preaccounting-import-source-blocked">';
				$h .= '<span class="util-deck-row-name">';
					$h .= $this->getSourceName($source);
					$h .= '<span class="preaccounting-import-source-fix">'.\Asset::icon('exclamation-triangle-fill').' '.$reason.'</span>';
				$h .= '</span>';
				$h .= '<span class="preaccounting-import-source-todo">'.$source['todo'].'</span>';
				$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
			$h .= '</a>';

			return $h;

		}

		if($source['todo'] === 0 and $source['declined'] === 0 and $this->getSourceWaiting($source) === 0) {

			// Ni lien ni compteur pour ce qui attend son échéance : rien à faire avant (D6)
			$class = ($source['later'] > 0) ? 'preaccounting-import-source-later' : 'preaccounting-import-source-full';
			$detail = $this->getImportSourceDetail($source, $month);

			$h = '<div class="util-deck-row '.$class.($detail !== '' ? ' preaccounting-import-source-lines' : '').'">';
				$h .= '<span class="util-deck-row-name">'.$this->getSourceName($source).$detail.'</span>';
				if($source['imported'] > 0) {
					$h .= '<span class="preaccounting-import-source-done">';
						$h .= \Asset::icon('check-lg').' '.$source['imported'];
					$h .= '</span>';
				}
				if($source['later'] > 0) {
					$h .= '<span class="preaccounting-import-source-when">'.$this->getImportSourceWhen($month).'</span>';
				}
			$h .= '</div>';

			return $h;

		}

		$url = self::urlSource($eStructure, $month['date'], $source);

		$isIncomplete = ($source['incomplete']['operations'] > 0);
		$detail = $this->getImportSourceDetail($source, $month);
		$waiting = $this->getImportSourceWaiting($source);

		$isToAllocate = ($source['declined'] > 0);

		$h = '<a href="'.$url.'" class="util-deck-row'.(($isIncomplete or $isToAllocate or $detail !== '' or $waiting !== '') ? ' preaccounting-import-source-lines' : '').(($isIncomplete or $isToAllocate) ? ' preaccounting-import-source-incomplete' : '').'">';
			$h .= '<span class="util-deck-row-name">';
				$h .= $this->getSourceName($source).$detail;
				if($isIncomplete) {
					foreach($this->getImportSourceIncomplete($source) as $incomplete) {
						$h .= '<span class="preaccounting-import-source-fix">'.\Asset::icon('journal-text').' '.$incomplete.'</span>';
					}
				}
				if($source['declined'] > 0) {
					$h .= '<span class="preaccounting-import-source-fix">'.\Asset::icon('journal-text').' '.p("{value} opération à attribuer", "{value} opérations à attribuer", $source['declined']).'</span>';
				}
				$h .= $waiting;
			$h .= '</span>';
			if($source['imported'] > 0) {
				$h .= '<span class="preaccounting-import-source-done">'.\Asset::icon('check-lg').' '.$source['imported'].'</span>';
			}
			if($source['todo'] > 0) {
				$h .= '<span class="preaccounting-import-source-todo">'.$source['todo'].'</span>';
			} else if($source['later'] > 0) {
				$h .= '<span class="preaccounting-import-source-when">'.$this->getImportSourceWhen($month).'</span>';
			}
			$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Ce qui manque se compte en documents, sauf sur les cagnottes et les cahiers, dont la source ne
	 * compte que des règlements ou des opérations. Une cagnotte a les deux : ses règlements portent les
	 * articles d'une vente, ses opérations le compte de ses réglages. Une vente prélevée s'écrit sur le
	 * compte du client, et non sur ceux de ses articles.
	 *
	 * @return string[]
	 */
	private function getImportSourceIncomplete(array $source): array {

		['documents' => $documents, 'operations' => $operations, 'payments' => $payments] = $source['incomplete'];

		if($source['type'] === 'wallet') {
			return array_filter([
				($payments > 0) ? p("{value} règlement dont un article n'a pas de compte", "{value} règlements dont un article n'a pas de compte", $payments) : NULL,
				($operations > $payments) ? p("{value} opération sans compte", "{value} opérations sans compte", $operations - $payments) : NULL,
			]);
		}

		return [
			match($source['type']) {
				'invoice' => p("{value} facture dont un article n'a pas de compte", "{value} factures dont un article n'a pas de compte", $documents),
				'sale' => p("{value} vente dont un article n'a pas de compte", "{value} ventes dont un article n'a pas de compte", $documents),
				'cash' => p("{value} opération sans compte", "{value} opérations sans compte", $operations),
				ResumeLib::SOURCE_PURCHASE => p("{value} facture sans compte", "{value} factures sans compte", $documents),
			}
		];

	}

	/**
	 * Ce qu'une source à l'engagement compte sous son nom : documents et règlements à importer, ventes
	 * qui attendent leur échéance. Rien en trésorerie, où le compteur
	 * suffit.
	 */
	private function getImportSourceDetail(array $source, array $month): string {

		if($source['documents'] === NULL) {
			return '';
		}

		$parts = [];

		if($source['documents']['todo'] > 0) {
			$parts[] = match($source['type']) {
				'invoice', ResumeLib::SOURCE_PURCHASE => p("{value} facture", "{value} factures", $source['documents']['todo']),
				'sale' => p("{value} vente", "{value} ventes", $source['documents']['todo']),
			};
		}

		if($source['payments']['todo'] > 0) {
			$parts[] = p("{value} règlement", "{value} règlements", $source['payments']['todo']);
		}

		if($source['later'] > 0 and $source['todo'] > 0) {
			$parts[] = s("ventes du mois {when}", ['when' => $this->getImportSourceWhen($month)]);
		}

		if($parts === []) {
			return '';
		}

		return '<span class="preaccounting-import-source-detail">'.implode(' · ', $parts).'</span>';

	}

	// Un règlement retenu par son document se range avec ce qui manque, pas avec ce qui s'importe
	private function getImportSourceWaiting(array $source): string {

		$waiting = $this->getSourceWaiting($source);

		if($waiting === 0) {
			return '';
		}

		$months = array_map(fn($month) => SaleUi::getMonthOf($month), $source['payments']['waitingMonths']);
		$last = array_pop($months);
		$of = ($months === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $months), 'last' => $last]);

		$label = match($source['type']) {
			'invoice', ResumeLib::SOURCE_PURCHASE => p("{value} règlement attend l'import des factures {month}", "{value} règlements attendent l'import des factures {month}", $waiting, ['month' => $of]),
			'sale' => p("{value} règlement attend l'import des ventes {month}", "{value} règlements attendent l'import des ventes {month}", $waiting, ['month' => $of]),
		};

		return '<span class="preaccounting-import-source-detail">'.$label.'</span>';

	}

	// Les ventes sans facture d'un mois s'importent une fois le mois échu (D6)
	private function getImportSourceWhen(array $month): string {

		$next = date('Y-m', strtotime($month['date'].'-01 + 1 MONTH'));

		return s("importables à partir du 1<sup>er</sup> {month}", ['month' => \util\DateUi::getMonthName((int)mb_substr($next, 5, 2))]);

	}

	private function getSourceWaiting(array $source): int {

		return ($source['payments'] === NULL) ? 0 : $source['payments']['waiting'];

	}

	// Un mois se montre s'il a quelque chose à importer, déjà importé, à traiter, qui attend, ou des opérations
	// bancaires sans écriture
	private function hasImportContent(array $month): bool {

		return ($month['state'] !== ResumeLib::MONTH_NONE or $month['later'] > 0 or $month['waiting'] > 0 or $month['unproposed'] > 0);

	}

	private function getImportUnproposed(\structure\Structure $eStructure, array $month): string {

		// Une information, sans geste demandé : la rangée reste neutre
		$h = '<a href="'.BankUi::urlUnproposed($eStructure, $month['date'], $month['unproposedIds']).'" class="util-deck-row preaccounting-import-unproposed">';
			$h .= '<span class="util-deck-row-name color-muted">';
				$h .= \Asset::icon('info-circle').' '.p("{value} opération bancaire sans écriture", "{value} opérations bancaires sans écritures", $month['unproposed']);
			$h .= '</span>';
			$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</a>';

		return $h;

	}

	// Une phrase par mois : le détail et les gestes sont sur l'écran des règlements sans trace
	private function getImportPending(\structure\Structure $eStructure, array $month): string {

		$h = '<a href="'.$this->getPendingUrl($eStructure, $month['date']).'" class="util-deck-row preaccounting-import-pending">';
			$h .= '<span class="util-deck-row-name">';
				$h .= p("{value} règlement à traiter", "{value} règlements à traiter", $month['pending']['count']);
			$h .= '</span>';
			$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * L'adresse des règlements sans trace d'un mois.
	 *
	 * ⚠️ Le message de succès se passe ici et non en le concaténant : l'adresse porte déjà une requête,
	 * et un appelant qui y ajoutait « ?success=… » écrivait un second point d'interrogation. Le mois
	 * devenait « 2026-07?success=… » et l'écran rendait une 404.
	 *
	 * ⚠️ La valeur est encodée : elle porte un antislash, que rien ne garantit de retrouver intact
	 * après un en-tête `Location`. C'est la forme que `http_build_query()` produit partout ailleurs.
	 */
	public static function getPendingUrl(\structure\Structure $eStructure, string $month, ?string $success = NULL): string {

		$url = \structure\StructureUi::urlBase($eStructure).'/import/ventes:regulariser?month='.$month;

		if($success !== NULL) {
			$url .= '&success='.rawurlencode($success);
		}

		return $url;

	}

	/**
	 * L'écran des règlements sans trace : une ligne par vente ou facture, avec le geste qui la règle
	 * selon son mode de règlement. Le cahier de caisse quand le mode en a un, la banque quand le
	 * mode passe par elle, et rien à proposer sinon.
	 */
	public function pending(\structure\Structure $eStructure, array $summary, string $month, \Collection $cPayment, \Collection $cSale, \Collection $cRegister, \Collection $cPaymentBySale): string {

		$registerByMethod = [];
		foreach($cRegister as $eRegister) {
			$registerByMethod[$eRegister['paymentMethod']['id']] = $eRegister;
		}

		$h = '<div class="util-block-info mb-2">';

			$h .= $eStructure['eFinancialYear']->isCashReceipts() ?
				s("Ces ventes et factures ont été livrées, mais aucun règlement n'entrera dans votre livre des recettes : soit elles n'ont pas de règlement, soit leur règlement n'apparaît ni dans un cahier de caisse ni sur un relevé bancaire importé. Pour chacune, renseignez ou retrouvez le règlement là où il devrait être, ou ignorez-la si elle a été traitée autrement en comptabilité.") :
				s("Ces ventes et factures ont été livrées, mais aucun règlement n'entrera dans votre livre journal : soit elles n'ont pas de règlement, soit leur règlement n'apparaît ni dans un cahier de caisse ni sur un relevé bancaire importé. Pour chacune, renseignez ou retrouvez le règlement là où il devrait être, ou ignorez-la si elle a été traitée autrement en comptabilité.");

		$h .= '</div>';

		$h .= '<div class="util-card preaccounting-timeline">';

			$h .= '<div class="preaccounting-timeline-header">';
				$h .= '<h4>'.($eStructure['eFinancialYear']->isCashReceipts() ? s("Année {value}", $eStructure['eFinancialYear']->getLabel()) : s("Exercice {value}", $eStructure['eFinancialYear']->getLabel())).'</h4>';
			$h .= '</div>';

			$h .= '<div class="util-overflow-xs">';
				$h .= '<div class="util-timeline">';

					foreach($summary['months'] as $eMonth) {

						$name = mb_ucfirst(\util\DateUi::getMonthName((int)mb_substr($eMonth['date'], 5, 2), type: 'short'));
						$classes = ['util-timeline-month'];

						if($month === $eMonth['date']) {
							$classes[] = 'util-timeline-selected';
						}

						if($eMonth['pending']['count'] > 0) {
							$classes[] = 'preaccounting-import-timeline-pending';
							$h .= '<a href="'.self::getPendingUrl($eStructure, $eMonth['date']).'" class="'.implode(' ', $classes).'">';
								$h .= '<small>'.$name.'</small><b>'.$eMonth['pending']['count'].'</b>';
							$h .= '</a>';
						} else {
							$classes[] = 'util-timeline-none';
							$h .= '<span class="'.implode(' ', $classes).'"><small>'.$name.'</small><b>–</b></span>';
						}

					}

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		if($cPayment->empty() and $cSale->empty()) {
			$h .= \main\DesignUi::getCallout('info', s("Rien à traiter sur cette période."));
			return $h;
		}

		$rows = [];

		foreach($cPayment as $ePayment) {
			$rows[] = ['date' => $ePayment['paidAt'], 'html' => $this->getPendingPayment($eStructure, $ePayment, $registerByMethod, $month)];
		}

		foreach($cSale as $eSale) {
			$ePayment = $cPaymentBySale->offsetExists($eSale['id']) ? $cPaymentBySale[$eSale['id']] : new \payment\Payment();
			$rows[] = ['date' => $eSale['deliveredAt'], 'html' => $this->getPendingSale($eStructure, $eSale, $ePayment, $month)];
		}

		usort($rows, fn($a, $b) => strcmp($a['date'], $b['date']));

		$h .= '<div class="preaccounting-pending-batch">';
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/preaccounting/sale:doIgnoreAccountingAll', $eStructure).'" post-month="'.$month.'" data-confirm="'.p("La ligne affichée ne vous sera plus proposée. Continuer ?", "Les {value} lignes affichées ne vous seront plus proposées. Continuer ?", $cPayment->count() + $cSale->count()).'" class="btn btn-outline-primary">'.s("Tout ignorer").'</a>';
		$h .= '</div>';

		$h .= '<div class="util-overflow-md">';
			$h .= '<table class="tr-even preaccounting-pending">';
				$h .= '<thead><tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Vente / facture").'</th>';
					$h .= '<th>'.s("Client").'</th>';
					$h .= '<th>'.s("Réglé par").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '<th></th>';
					$h .= '<th></th>';
				$h .= '</tr></thead>';
				$h .= '<tbody>';
					foreach($rows as $row) {
						$h .= $row['html'];
					}
				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	private function getPendingPayment(\structure\Structure $eStructure, \payment\Payment $ePayment, array $registerByMethod, string $month): string {

		$eMethod = $ePayment['method'];
		$eRegister = $registerByMethod[$eMethod['id']] ?? new \cash\Register();

		// Les quatre sources de payment aboutissent ici : le filtre de getPendingPayments() n'en
		// écarte aucune. Une cagnotte n'a ni vente ni facture, une facture électronique porte un
		// tiers et non un client.
		[$reference, $eCustomer] = match($ePayment['source']) {

			\payment\Payment::INVOICE => [
				\selling\InvoiceUi::link($ePayment['invoice']),
				$ePayment['invoice']['customer'],
			],

			\payment\Payment::SALE => [
				\selling\SaleUi::link($ePayment['sale']),
				$ePayment['sale']->getAccountingCustomer(),
			],

			\payment\Payment::WALLET => [
				'<a href="'.\selling\CustomerUi::url($ePayment['wallet']['customer']).'?tab=wallet" class="btn btn-sm btn-outline-number">'.s("Cagnotte").'</a>',
				$ePayment['wallet']['customer'],
			],

			\payment\Payment::INVOICING => [
				\invoicing\InvoicingUi::link($ePayment['invoicing']),
				new \selling\Customer(),
			],

		};

		$isBankReconciliable = self::isBankReconciliable($eMethod);

		$h = '<tr>';
			$h .= '<td>'.\util\DateUi::numeric($ePayment['paidAt']).'</td>';
			$h .= '<td>'.$reference.'</td>';
			$h .= '<td>'.($eCustomer->notEmpty() ? encode($eCustomer->getName()) : '').'</td>';
			// Le nom vient du règlement : voir la note de `CashflowUi::getPendingPaymentHeader()`, une
			// méthode retirée de la structure rend un élément vide.
			$h .= '<td>'.encode($ePayment['methodName']).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($ePayment['amountIncludingVat']).'</td>';
			$h .= '<td class="preaccounting-pending-actions">';

				if($eRegister->notEmpty()) {

					// Un cahier sans numéro de compte reprend le paiement mais ne l'importera jamais
					$isConfigured = ($eStructure['eFinancialYear']->isCashReceipts() or ($eRegister['accountNumber'] !== NULL and $eRegister['hasAccounts']));

					// Le solde initial fixe le point de départ du cahier, et `CashLib::create()` refuse toute
					// écriture tant qu'il manque : le geste à proposer est de le saisir, pas d'importer.
					if($eRegister->isInitialized() === FALSE) {
						$h .= '<a href="'.\structure\StructureUi::urlCash($eRegister, $eStructure).'" class="btn btn-sm btn-outline-primary">'.s("Saisir le solde initial").'</a>';
					} else if($eRegister->isFedByPartner()) {
						// Un cahier relié n'importe un règlement que par sa transaction, qui se rapproche depuis le cahier
						$h .= '<a href="'.\structure\StructureUi::urlCash($eRegister, $eStructure).'" class="btn btn-xs btn-outline-primary">'.\cash\RegisterUi::getName($eRegister).'</a>';
					} else if($isConfigured) {
						// Le cahier reprend le règlement par son id, quelle que soit sa source : les cinq
						// branches de SuggestionLib::getWaiting() partent toutes de payment\Payment.
						$cashSource = match($ePayment['source']) {
							\payment\Payment::SALE => \cash\Cash::SELL_SALE,
							\payment\Payment::INVOICE => \cash\Cash::SELL_INVOICE,
							\payment\Payment::INVOICING => \cash\Cash::INVOICING,
							\payment\Payment::WALLET => \cash\Cash::WALLET,
						};

						$h .= s("Importer dans");
						$h .= ' <a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doImport', $eStructure).'" post-origin="pending" post-id="'.$eRegister['id'].'" post-source="'.$cashSource.'" post-reference="'.$ePayment['id'].'" data-confirm="'.s("Confirmez l'import de {value} dans ce cahier de caisse ?", \util\TextUi::money($ePayment['amountIncludingVat'])).'" class="btn btn-xs btn-outline-primary">'.\cash\RegisterUi::getName($eRegister).'</a>';
					} else {
						$h .= '<a href="'.\structure\StructureUi::urlConnected('/cash/register:update', $eStructure).'&id='.$eRegister['id'].'&origin=preaccounting" class="btn btn-sm btn-outline-primary">'.s("Choisir le numéro de compte").'</a>';
					}

				} else if($isBankReconciliable) {

					$h .= $this->getReconciliateLink($eStructure, $ePayment, $ePayment['amountIncludingVat'], $ePayment['paidAt'], $month);

				} else if($eStructure['cPaymentMethod']->offsetExists($eMethod['id'])) {

					// Espèces, chèque ou carte SumUp sans cahier ouvert pour ce moyen : cet encaissement ne
					// paraîtra sur aucun relevé tant qu'il n'est pas déposé, seul un cahier de
					// caisse peut le reprendre. Le moyen part dans l'URL pour que le formulaire
					// s'ouvre sur celui de la ligne.
					$h .= '<a href="'.\structure\StructureUi::urlConnected('/cash/register:create', $eStructure).'&paymentMethod='.$eMethod['id'].'" class="btn btn-sm btn-outline-primary">'.s("Créer un cahier de caisse").'</a>';

				}

			$h .= '</td>';
			$h .= '<td class="text-end">';

				$h .= $this->getIgnoreActions(
					$eStructure,
					'doIgnoreAccounting',
					$ePayment['id'],
					s("Ignorer ce règlement"),
					s("Ce règlement ne vous sera plus proposé. Continuer ?"),
					$eCustomer
				);

			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}


	/**
	 * Les deux façons d'écarter une ligne, réunies sous une roue : la ligne elle-même, ou son client
	 * pour de bon.
	 *
	 * Certains clients ne passeront jamais par la comptabilité de {siteName} : une plateforme qui
	 * reverse par relevé mensuel, un compte technique. Les ignorer ligne à ligne chaque mois n'a pas
	 * de fin, puisque leurs ventes suivantes reviendront.
	 *
	 * $selfConsumption s'ouvre là où la ligne a une destination. Une vente déclarée en autoconsommation
	 * entre au relevé du point de clôture du même nom. Fermé par défaut : un appelant nouveau ne propose
	 * pas ce geste tant qu'il n'a pas prouvé où sa ligne repart.
	 */
	private function getIgnoreActions(\structure\Structure $eStructure, string $action, int $id, string $label, string $confirm, \selling\Customer $eCustomer, bool $selfConsumption = FALSE): string {

		$title = '';

		$items = '<a data-ajax="'.\structure\StructureUi::urlConnected('/preaccounting/sale:'.$action, $eStructure).'" post-id="'.$id.'" data-confirm="'.$confirm.'" class="dropdown-item">'.$label.'</a>';

		if($eCustomer->notEmpty() and $eCustomer->acceptAccountingIgnore()) {

			$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/preaccounting/sale:doIgnoreCustomerAccounting', $eStructure).'" post-id="'.$eCustomer['id'].'" data-confirm="'.s("Plus aucune vente ni aucun règlement de {value} ne vous sera proposé, y compris à l'avenir. Continuer ?", encode($eCustomer->getName())).'" class="dropdown-item">'.s("Toujours ignorer ce client").'</a>';

			if($selfConsumption) {

				// Le titre pose une question, les entrées y répondent, et le trait sépare deux natures
				// de réponse : écarter de la comptabilité d'un côté, comptabiliser autrement de l'autre.
				// La question ne se pose que là où la seconde nature existe.
				$title = ($eStructure['eFinancialYear']->isCashReceipts() ? s("Comment les inscrire au livre ?") : s("Comment comptabiliser ?"));

				$items .= '<div class="dropdown-divider"></div>';

				$declare = s("Déclarer {value} en autoconsommation", encode($eCustomer->getName()));

				if($eStructure->canManage()) {

					// Sans « never », la navigation ajax ne rejoue pas le fragment et la fiche s'ouvre en haut.
					$items .= '<a href="/selling/customer:update?id='.$eCustomer['id'].'#selfConsumption" data-ajax-navigation="never" class="dropdown-item">'.$declare.'</a>';

				} else {

					$items .= '<a class="dropdown-item disabled"><div class="util-item-label">'.$declare.'</div><div class="util-item-more">'.s("Vous n'avez pas les droits pour le faire").'</div></a>';

				}

			}

		}

		return \main\DesignUi::getGear($items, $title, 'btn-sm');

	}

	/**
	 * Un virement n'arrive que par le relevé, une carte aussi faute de cahier dédié : ces deux-là se
	 * rapprochent en banque. Les espèces, les chèques et la carte SumUp, encaissée sur un compte SumUp
	 * avant d'être versée, passent par un cahier de caisse.
	 *
	 * Posé ici parce que les deux listes de l'écran le demandent, et qu'un partage écrit deux fois
	 * finirait par ne plus dire la même chose des deux côtés.
	 */
	private static function isBankReconciliable(\payment\Method $eMethod): bool {

		return (
			$eMethod->notEmpty() and
			in_array($eMethod['fqn'], array_merge(\payment\MethodLib::BANK, \payment\MethodLib::CARDS)) and
			$eMethod['fqn'] !== \payment\MethodLib::SUMUP_CARD
		);

	}

	/**
	 * Le lien qui ouvre les mouvements bancaires sur le règlement à rapprocher.
	 *
	 * Le règlement voyage avec la recherche : la liste des opérations devient alors un choix, et le
	 * rapprochement qui suit rendra l'utilisateur au mois qu'il régularise.
	 *
	 * ⚠️ Le montant et la date se passent en argument plutôt que de se lire sur le règlement : une
	 * vente sans trace en porte un qui n'a ni l'un ni l'autre, l'encaissement n'ayant jamais eu lieu.
	 * C'est alors la vente qui les donne, et la fenêtre de trente jours s'ouvre autour de sa livraison.
	 */
	private function getReconciliateLink(\structure\Structure $eStructure, \payment\Payment $ePayment, ?float $amount, string $date, string $month): string {

		// Un règlement de vente encaissé peut l'avoir été en plusieurs virements : le panneau qui s'ouvre
		// depuis lui en coche plusieurs, là où la liste des opérations n'en rapproche qu'une. Il exige le
		// droit d'écrire le règlement, qu'un rôle de comptabilité sans administration n'a pas.
		if($ePayment->canWrite() and $ePayment->acceptReconciliateSplit()) {
			return '<a href="'.\structure\StructureUi::urlConnected('/bank/reconciliation:createForPayment', $eStructure).'&payment='.$ePayment['id'].'&origin=pending&month='.$month.'" class="btn btn-sm btn-outline-primary">'.s("Rapprocher le paiement").'</a>';
		}

		$url = \structure\StructureUi::urlBankOperations($eStructure)
			.'?status=waiting&type=credit'
			.'&amount='.$amount.'&margin=1'
			.'&periodStart='.date('Y-m-d', strtotime($date.' - 30 days'))
			.'&periodEnd='.date('Y-m-d', strtotime($date.' + 30 days'))
			.'&payment='.$ePayment['id'].'&month='.$month;

		return '<a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.s("Rapprocher le paiement").'</a>';

	}

	/**
	 * ⚠️ « Aucun règlement » ne se dit que lorsqu'il n'y en a vraiment aucun. Une vente sans trace en
	 * porte le plus souvent un, annoncé et jamais encaissé, qui nomme son moyen de paiement : le taire
	 * faisait redemander une information que le produit avait déjà, et envoyait vers une saisie là où
	 * le geste attendu est un rapprochement.
	 */
	private function getPendingSale(\structure\Structure $eStructure, \selling\Sale $eSale, \payment\Payment $ePayment, string $month): string {

		$h = '<tr>';
			$h .= '<td>'.\util\DateUi::numeric($eSale['deliveredAt']).'</td>';
			$h .= '<td>'.\selling\SaleUi::link($eSale).'</td>';
			$h .= '<td>'.encode($eSale['customer']->getName()).'</td>';
			$h .= '<td>';
				// Sur le règlement et non sur sa méthode : celle-ci est vide dès qu'elle a été retirée de
				// la structure, et la ligne annoncerait « aucun règlement » là où il y en a un.
				if($ePayment->notEmpty()) {
					$h .= encode($ePayment['methodName']);
				} else {
					$h .= '<span class="color-muted">'.s("Aucun règlement").'</span>';
				}
			$h .= '</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($eSale['priceIncludingVat']).'</td>';
			$h .= '<td class="preaccounting-pending-actions">';

				if($ePayment->notEmpty() and self::isBankReconciliable($ePayment['method'])) {
					$h .= $this->getReconciliateLink($eStructure, $ePayment, $eSale['priceIncludingVat'], $eSale['deliveredAt'], $month);
				} else {
					$h .= '<a href="'.\selling\SaleUi::url($eSale).'" class="btn btn-sm btn-outline-primary">'.s("Renseigner le règlement").'</a>';
				}

			$h .= '</td>';
			$h .= '<td class="text-end">';
				$h .= $this->getIgnoreActions(
					$eStructure,
					'doIgnoreSaleAccounting',
					$eSale['id'],
					s("Ignorer cette vente"),
					s("Cette vente ne vous sera plus proposée. Continuer ?"),
					$eSale['customer'],
					selfConsumption: TRUE
				);
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * L'écran d'import d'une source pour un mois.
	 *
	 * @param string $month AAAA-MM
	 */
	public static function urlSource(\structure\Structure $eStructure, string $month, array $source): string {

		// Les factures reçues ont leur propre écran : leurs lignes demandent un compte que rien ne tient d'avance
		if($source['type'] === ResumeLib::SOURCE_PURCHASE) {
			$url = \structure\StructureUi::urlBase($eStructure).'/import/achats?from='.$month.'-01';
		} else if($source['type'] === 'bank') {
			$url = BankUi::url($eStructure, $month);
		} else {
			$url = \structure\StructureUi::urlBase($eStructure).'/import/ventes?type='.$source['type'].'&from='.$month.'-01';
		}

		if($source['eRegister']->notEmpty()) {
			$url .= '&register='.$source['eRegister']['id'];
		}

		return $url;

	}

	public function getSourceName(array $source): string {

		return match($source['type']) {
			// Une seule ligne pour les deux stades de la facture de vente : getImportSummary() n'émet
			// pas de source `invoicing`. Les noms ne changent pas avec la tenue : « émises » et « reçues »
			// ne se lisent que l'un en face de l'autre.
			'invoice' => s("Factures émises"),
			'sale' => s("Ventes sans facture"),
			ResumeLib::SOURCE_PURCHASE => s("Factures reçues"),
			'wallet' => s("Opérations de cagnotte"),
			'bank' => s("Opérations bancaires"),
			'cash' => \cash\RegisterUi::getName($source['eRegister']),
		};

	}

	public function getMonthName(string $date, bool $ucfirst = TRUE): string {

		$month = \util\DateUi::getMonthName((int)mb_substr($date, 5, 2));

		return s("{month} {year}", [
			'month' => $ucfirst ? ucfirst($month) : $month,
			'year' => mb_substr($date, 0, 4),
		]);

	}

	public function getMonthAnchor(string $date): string {
		return 'import-'.$date;
	}
	
	public function getCheckSteps(\financialYear\FinancialYear $eFinancialYear, int $nAccountToCheck, int $nPaymentToCheck, int $nMissingRegisterAndWallet, string $tab, string $checkType, string $url, \Search $search, bool $hasPaymentCheck): string {

		\Asset::css('preaccounting', 'step.css');

		$steps = [
			[
				'position' => 1,
				'number' => $nAccountToCheck,
				'tab' => 'product',
				'title' => s("Produits"),
				'description' => s("Associez un numéro de compte à vos produits et articles"),
				'class' => $eFinancialYear->isCashReceipts() ? 'disabled' : '',
			],
		];

		if($checkType !== 'fec' or $hasPaymentCheck) {

			$steps[] = [
				'position' => 2,
				'number' => ($checkType === 'fec' ? $nPaymentToCheck : $nMissingRegisterAndWallet),
				'tab' => 'payment',
				'title' => ($checkType === 'fec' ? s("Modes de règlement") : s("Numéros de compte")),
				'description' => ($checkType === 'fec' ? s("Renseignez les modes de règlement des ventes et factures") : s("Paramétrez les numéros de compte de vos cahiers et cagnotte")),
				'class' => '',
			];

		}

		$h = '<div class="step-process mb-2">';

			foreach($steps as $step) {

				$attributes = [
					'href' => $url.'&tab='.$step['tab'].'&from='.$search->get('from').'&to='.$search->get('to').(get_exists('importType') ? '&importType='.GET('importType') : ''),
					'class' => 'step '.($tab === $step['tab'] ? 'selected' : '').' '.$step['class']
				];

		    $h .= '<a '.attrs($attributes).'>';

				$h .= '<div class="step-header">';

					$h .= '<span class="step-number">';
						$h .= $step['position'];
					$h .= '</span>';

					$h .= '<div class="step-main">';

					$h .= '<div class="step-title">';
						$h .= $step['title'];

						if($step['number'] === 0) {
							$h .= ' '.\Asset::icon('check-lg', ['class' => 'color-success font-xl']);
						} else {
							$h .= \main\DesignUi::getCounter($step['number'], 'solid', class: 'ml-1');
						}

					$h .= '</div>';

					$h .= '<div class="step-value">';

					$h .= '</div>';

				$h .= '</div>';

		      $h .= '</div>';

			    $h .= '<p class="step-desc hide-sm-down">';
			      $h .= $step['description'];
			    $h .= '</p>';

			  $h .= '</a>';

			}

			$h .= '<a class="step '.($tab === 'export' ? 'selected' : '').'" href="'.$url.'&tab=export&from='.$search->get('from').'&to='.$search->get('to').(get_exists('importType') ? '&importType='.GET('importType') : '').'">';
				$h .= '<div class="step-header">';
					$h .= '<span class="step-number">'.(count($steps) + 1).'</span>';
					$h .= '<div class="step-main">';
						$h .= '<div class="step-title">'.($checkType === 'import' ? s("Importer les opérations") : s("Export", ['fec' => '<span class="badge badge-primary">FEC</span>'])).'</div>';
						$h .= '<div class="step-value"></div>';
					$h .= '</div>';
				$h .= '</div>';
				$h .= '<p class="step-desc">';
					if($checkType === 'import') {
						$h .= s("Générez les écritures dans votre livre journal");
					} else {
						$h .= s("Téléchargez votre fichier FEC");
					}
				$h .= '</p>';
			$h .= '</a>';

		$h .= '</div>';

		return $h;
	}

	public function getSearchFec(\structure\Structure $eStructure, \Search $search): string {

		$h = '<div class="util-block-search">';

			$form = new \util\FormUi();
			$url = LIME_REQUEST_PATH.'?type='.GET('type').'&from='.GET('from').'&to='.GET('to');

			$h .= $form->openAjax($url, ['method' => 'get', 'class' => 'util-search util-search-3']);

				$h .= $form->hidden('structure', $eStructure['id']);

				if($search->has('cRegister') and $search->get('cRegister')->count() > 0) {
					$values = [[
						'label' => s("Factures"),
						'values' => [
							'hasInvoice' => s("Ventes facturées"),
							'noInvoice' => s("Ventes livrées non facturées")
						]
					]];
					$values[] = [
						'label' => s("Cahiers de caisse"),
						'values' => $search->get('cRegister')->makeArray(function($e, &$key) {
							$key = $e['id'];
							return $e['accountNumber'] !== NULL ?
							s("{name}, numéro de compte {class}", ['name' => \cash\RegisterUi::getMethodsText($e), 'class' => $e['accountNumber']]) :
							s("{name}", ['name' => \cash\RegisterUi::getMethodsText($e)]);
						})
					];
					$h .= $form->searchField($form->select('filter', $values, $search->get('filter'), ['placeholder' => s("Toutes les ventes livrées"), 'group' => TRUE]), s("Origine des ventes"));

				} else {

					$h .= $form->searchField($form->select('filter', ['hasInvoice' => s("Ventes facturées"), 'noInvoice' => s("Ventes livrées non facturées")], $search->get('filter'), ['placeholder' => s("Toutes les ventes livrées")]), s("Ventes"));

				}

				$h .= $form->searchField($form->dynamicField(new \journal\Operation(['accountNumber' => $search->get('accountNumber')]), 'accountNumber', function($d) use($form, $eStructure) {
					// classPrefixes se lit en POST : il n'arrive au serveur que par le corps de la
					// requête, que l'autocomplétion remplit avec le seul autocompleteBody.
					// Réécrit en entier, autocompleteBody passant par __set.
					$d->autocompleteBody = ($d->autocompleteBody ?? []) + [
						'classPrefixes' => array_merge(
							[
								\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS,
								\account\AccountSetting::CHARGE_ACCOUNT_CLASS,
								\account\AccountSetting::VAT_CLASS,
								\account\AccountSetting::FINANCIAL_GENERAL_CLASS,
							],
							\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES,
							\account\AccountSetting::WAITING_ACCOUNT_CLASSES
						),
						// Champ de recherche : les écritures déjà passées gardent leur compte après sa désactivation
						'withInactive' => 1,
					];
					$d->autocompleteDefault = function() {
						return \account\AccountLib::askByClass(GET('accountNumber'));
					};
					$d->autocompleteUrl = function(\util\FormUi $form, $e) use ($eStructure) {
						if($eStructure->empty()) {
							$eStructure = $e['structure'];
						}
						return \structure\StructureUi::urlConnected('/account/:query', $eStructure);
					};
				}), s("Numéro de compte"));

				$h .= $form->searchField($form->dynamicField(new \selling\Invoice(['structure' => $eStructure, 'customer' => $search->get('customer')]), 'customer'), s("Client"));

				$values = $search->get('cMethod')->makeArray(function($e, &$key) {
					$key = $e['id'];
					return ($e['id'] === SaleLib::MARKET_PAYMENT_METHOD_FAKE_ID) ? \payment\MethodUi::getCashRegisterText() : $e['name'];
				});
				$h .= $form->searchField($form->select('method', $values, $search->get('method')), s("Mode de règlement"));

				if($search->get('hasCounterpartChoice')) {

					$values = [
						[
							'label' => s("Compte d'attente personnalisé {waitingAccount} + n° client", ['waitingAccount' => \account\AccountSetting::WAITING_ACCOUNT_SUBCLASS]),
							'value' => \account\AccountSetting::WAITING_ACCOUNT_SUBCLASS,
						],
						[
							'label' => s("Compte client personnalisé {clientAccount} + n° client", ['clientAccount' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS]),
							'value' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
						],
					];
					$h .= $form->searchField($form->select('counterpart', $values, $search->get('counterpart'), ['required' => TRUE]).\util\FormUi::info(s("S'il n'y a pas déjà une contrepartie, {siteName} utilisera la contrepartie sélectionnée pour les ventes et factures non intégrées en cahier de caisse.")), s("Contrepartie"));

				}

				$h .= '<div>';
					$h .= $form->submit(s("Valider"));
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	public function payments(\structure\Structure $eStructure, \Collection $cInvoice, \Collection $cSale, \Collection $cPaymentMethod, \Search $search): string {

		\Asset::css('selling', 'sale.css');

		$form = new \util\FormUi();

		$h = '<div class="mb-2">';
			$h .= $form->openUrl(LIME_REQUEST, ['id' => 'preaccounting-payment-customer']);
				$h .= $form->dynamicField(new \selling\Invoice(['structure' => $eStructure, 'customer' => $search->get('customer')]), 'customer');
			$h .= $form->close();
		$h .= '</div>';

		if($cInvoice->empty() and $cSale->empty()) {
			return $h.\main\DesignUi::getCallout('info', s("Toutes les factures et ventes ont un mode de règlement renseigné."));
		}

		$h .= '<table class="tr-even" data-batch="#batch-accounting-payment">';

			$h .= '<thead>';

				$h .= '<tr>';

					$h .= '<th class="text-center">';
						$h .= '<input type="checkbox" class="batch-all batch-all-group" batch-type="payment" onclick="Preaccounting.toggleGroupSelection(this)"/>';
					$h .= '</th>';
					$h .= '<th class="td-min-content">#</th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Client").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '<th>'.s("Mode de règlement").'</th>';
					$h .= '<th>'.s("État").'</th>';
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cInvoice as $eInvoice) {

					$h .= '<tr>';

						$h .= '<td class="td-checkbox">';
							$h .= '<input type="checkbox" name="batch[]" batch-type="payment" data-batch="accept-invoice" value="'.$eInvoice['id'].'" oninput="Preaccounting.changeSelection(this)"/>';
						$h .= '</td>';

						$h .= '<td class="td-min-content">';
							$h .= '<a href="'.\selling\InvoiceUi::url($eInvoice).'" class="btn btn-outline-number">'.encode($eInvoice['number']).'</a></td>';
						$h .= '</td>';

						$h .= '<td>';
							$h .= \util\DateUi::numeric($eInvoice['date'], \util\DateUi::DATE);
						$h .= '</td>';

						$h .= '<td class="sale-item-name">';
							$h .= encode($eInvoice['customer']->getName());
							if($eInvoice['customer']->notEmpty()) {
								$h .= '<div class="util-annotation">';
									$h .= \selling\CustomerUi::getCategory($eInvoice['customer']);
								$h .= '</div>';
							}
						$h .= '</td>';

						$h .= '<td class="t-highlight sale-item-price text-end">';
							$h .= \selling\SaleUi::getTotal($eInvoice);
						$h .= '</td>';

						$h .= '<td>';
							$h .= '<a href="/selling/invoice:updatePayment?id='.$eInvoice['id'].'" class="btn btn-sm btn-outline-primary">'.s("Choisir").'</a>';
						$h .= '</td>';

						$h .= '<td class="sale-item-status">';
							$h .= \selling\InvoiceUi::getStatusBadge($eInvoice);
						$h .= '</td>';

					$h .= '</tr>';

				}

				foreach($cSale as $eSale) {

					$h .= '<tr>';

						$h .= '<td class="td-checkbox">';
							$h .= '<input type="checkbox" name="batch[]" batch-type="payment" data-batch="accept-sale" value="'.$eSale['id'].'" oninput="Preaccounting.changeSelection(this)"/>';
						$h .= '</td>';

						$h .= '<td class="td-min-content">';
							$h .= '<a href="/vente/'.$eSale['id'].'" class="btn btn-outline-number">'.encode($eSale['document']).'</a></td>';
						$h .= '</td>';

						$h .= '<td>';
							$h .= \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE);
						$h .= '</td>';

						$h .= '<td class="sale-item-name">';
							$h .= encode($eSale['customer']->getName());
							if($eSale['customer']->notEmpty()) {
								$h .= '<div class="util-annotation">';
									$h .= \selling\CustomerUi::getCategory($eSale['customer']);
								$h .= '</div>';
							}
						$h .= '</td>';

						$h .= '<td class="t-highlight sale-item-price text-end">';
							$h .= \selling\SaleUi::getTotal($eSale);
						$h .= '</td>';

						$h .= '<td>';
							$h .= '<a href="/selling/sale:updatePayment?id='.$eSale['id'].'" class="btn btn-sm btn-outline-primary">'.s("Choisir").'</a>';
						$h .= '</td>';

						$h .= '<td class="sale-item-status">';
							$h .= \selling\SaleUi::getStatusBadge($eSale);
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= $this->getBatchPayments($cPaymentMethod);

		return $h;

	}

	public function getBatchPayments(\Collection $cPaymentMethod): string {

		$menu = '';

		$menu .= '<a data-dropdown="top-start" class="batch-payment-method batch-item" data-batch-test="accept-invoice" data-batch-not-contains="hide" >';
			$menu .= \Asset::icon('cash-coin');
			$menu .= '<span style="letter-spacing: -0.2px">'.s("Choisir un mode de règlement").'</span>';
		$menu .= '</a>';

		$menu .= '<div class="dropdown-list">';

			$menu .= '<div class="dropdown-title">'.s("Mode de règlement").'</div>';
			foreach($cPaymentMethod as $ePaymentMethod) {
				if($ePaymentMethod['online'] === FALSE) {
					$menu .= '<a data-ajax-submit="/selling/invoice:doUpdatePaymentNotPaidCollection" data-ajax-target="#batch-accounting-payment-form" post-for="preaccounting" post-payment-method="'.$ePaymentMethod['id'].'" class="dropdown-item">'.\payment\MethodUi::getName($ePaymentMethod).'</a>';
				}
			}

		$menu .= '</div>';

		$menu .= '<a data-dropdown="top-start" class="batch-payment-method batch-item" data-batch-test="accept-sale" data-batch-not-contains="hide" >';
			$menu .= \Asset::icon('cash-coin');
			$menu .= '<span style="letter-spacing: -0.2px">'.s("Choisir un mode de règlement").'</span>';
		$menu .= '</a>';

		$menu .= '<div class="dropdown-list">';

			$menu .= '<div class="dropdown-title">'.s("Mode de règlement").'</div>';
			foreach($cPaymentMethod as $ePaymentMethod) {
				if($ePaymentMethod['online'] === FALSE) {
					$menu .= '<a data-ajax-submit="/selling/sale:doUpdatePaymentNotPaidCollection" data-ajax-target="#batch-accounting-payment-form" post-for="preaccounting" post-payment-method="'.$ePaymentMethod['id'].'" class="dropdown-item">'.\payment\MethodUi::getName($ePaymentMethod).'</a>';
				}
			}

		$menu .= '</div>';

		return \util\BatchUi::group('batch-accounting-payment', $menu, title: s("Pour les paiements sélectionnés"));

	}

	/**
	 * @param bool $withReferents La colonne « Vu dans ». Elle se demande et ne se devine pas : le
	 *                            second appelant est l'onglet « Articles » de la précomptabilité
	 *                            (`:1527`), dont les articles viennent de `ItemLib::getForAccountingCheck()`
	 *                            et ne portent aucun objet d'origine — la lire y levait.
	 */
	public function items(\structure\Structure $eStructure, \Collection $c, string $type, \cash\Register $eRegister = new \cash\Register(), ?string $from = NULL, bool $withReferents = FALSE): string {

		$itemType = match($type) {
			'invoicing' => 'line',
			'cash' => 'cash-item',
			default => 'item',
		};
		$h = '<table class="tr-even" data-batch="#batch-accounting-'.$itemType.'">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="text-center">';
						$h .= '<input type="checkbox" class="batch-all batch-all-group" batch-type="'.$itemType.'" onclick="Preaccounting.toggleGroupSelection(this)"/>';
					$h .= '</th>';
					$h .= '<th>'.s("Article vendu").'</th>';

					if($withReferents) {
						$h .= '<th>'.s("Vu dans").'</th>';
					}

					$h .= '<th>'.s("Numéro de compte").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($c as $e) {

					$value = match($type) {
						'invoicing' => $e['id'],
						default => $e['name'],
					};

					$h .= '<tr>';
						$h .= '<td class="td-checkbox">';
							$h .= '<label>';
								$h .= '<input type="checkbox" name="batch[]" value="'.encode($value).'" batch-type="'.$itemType.'" oninput="Preaccounting.changeSelection(this)"/>';
							$h .= '</label>';
						$h .= '</td>';

						$h .= '<td class="product-item-name">';
							$h .= encode($e['name']);
						$h .= '</td>';

						if($withReferents) {
							$h .= '<td>'.$this->getReferents($e['cReferent']).'</td>';
						}

						$h .= '<td>';
							$url = match($type) {
								'invoicing' => 	\structure\StructureUi::urlConnected('/invoicing/line:updateAccountNumber', $eStructure).'&ids[]='.$e['id'],
								'cash' => self::getCashAccountUrl($eStructure, $eRegister, $from).'&ids[]='.urlencode($e['name']),
								default => '/selling/item:updateAccountNumber?structure='.$eStructure['id'].'&ids[]='.urlencode($e['name']),
							};
							// Même source d'état que la route qui écrit : un exercice clos n'offre pas le geste.
							//
							// L'exercice absent le garde, lui. Le second appelant est l'onglet « Articles »
							// de la précomptabilité, qui n'exige aucun exercice comptable : y lire l'état
							// d'un exercice inexistant retirerait le bouton d'un écran que la comptabilité
							// ne gouverne pas.
							if($eStructure['eFinancialYear']->empty() or $eStructure['eFinancialYear']->acceptAccountingWrite()) {
								$h .= '<a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.s("Définir").'</a>';
							}
						$h .= '</td>';

					$h .= '</tr>';
				}

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= $this->getBatch($eStructure, $itemType, $eRegister, $from);

		return $h;

	}

	/** Au-delà, le rang dit un nombre plutôt que des noms : 41 pastilles ne sont pas une réponse. */
	const REFERENTS_NAMED = 3;

	/**
	 * Les objets d'où le rang vient : les premiers nommés et cliquables, le reste compté.
	 *
	 * ⚠️ Un seul rendu pour les cinq colonnes — factures, factures électroniques, ventes, cahier,
	 * cagnottes. Deux colonnes du même nom qui ne se comportent pas pareil sont pires que deux noms,
	 * et c'est ce que l'harmonisation vient corriger.
	 *
	 * ⚠️ L'espèce se lit sur **chaque objet** et non sur le rang : une ligne de cagnotte peut mêler
	 * une vente et une facture, et un rang n'a donc pas d'espèce unique. C'est elle qui choisit l'URL.
	 *
	 * ⚠️ Le mot du reste suit ce que le reste contient. `p()` et non `s()` : au seuil de trois, un
	 * rang de quatre objets rend « + 1 autre », singulier atteignable. Le décompte est
	 * `count - REFERENTS_NAMED`, jamais `count` — l'erreur d'indice ne se voit pas sur les petits
	 * rangs.
	 */
	public function getReferents(\Collection $cElement): string {

		if($cElement->empty()) {
			return '';
		}

		$h = '';
		$rank = 0;
		$speciesRemaining = [];

		foreach($cElement as $eElement) {

			if($rank < self::REFERENTS_NAMED) {

				$h .= '<div class="sale-accounts-invoice">'.$this->getReferentLink($eElement).'</div>';
				$rank++;

				continue;

			}

			// ⚠️ Les espèces se comptent sur **le reste**, pas sur le rang : c'est le reste que la
			// phrase nomme. Prises sur le rang entier, une facture nommée et trois ventes restantes
			// rendaient « + 3 autres ventes et factures » — mot faux, et l'accord du `s()` mixte
			// reposait sur un N ≥ 2 que ce calcul ne garantissait plus.
			$speciesRemaining[\preaccounting\ResumeLib::getReferentSpecies($eElement)] = TRUE;

		}

		$remaining = $cElement->count() - self::REFERENTS_NAMED;

		if($remaining > 0) {
			$h .= '<span class="color-muted">'.$this->getReferentsRemaining($remaining, array_keys($speciesRemaining)).'</span>';
		}

		return $h;

	}

	/** Le nom et le lien d'un objet d'origine, selon son espèce. */
	private function getReferentLink(\Element $eElement): string {

		if($eElement instanceof \invoicing\Invoicing) {

			$name = \invoicing\InvoicingUi::getShortName($eElement);
			$url = \invoicing\InvoicingUi::url($eElement);

		} else if($eElement instanceof \selling\Invoice) {

			// getNumber() plutôt que la colonne brute : 314 factures du parc sur 30 072 n'ont pas de
			// numéro, et une ancre sans texte est inatteignable.
			$name = \selling\InvoiceUi::getNumber($eElement);
			$url = \selling\InvoiceUi::url($eElement);

		} else {

			$name = s("Vente n°{value}", $eElement['document']);
			$url = \selling\SaleUi::url($eElement);

		}

		// L'ancre ne s'ouvre que si l'objet se lit : un document masqué mènerait à un 404 sans un mot.
		return $eElement->assertRead()
			? '<a href="'.$url.'" class="btn btn-outline-primary btn-xs">'.$name.'</a>'
			: '<span>'.$name.'</span>';

	}

	/** Le mot du reste, qui suit ce que le reste contient. */
	private function getReferentsRemaining(int $remaining, array $species): string {

		if(count($species) > 1) {
			// Un reste mixte porte au moins un objet de chaque espèce, donc N ≥ 2 : pas de singulier
			// à prévoir, d'où `s()`. L'énumération est celle que le produit emploie déjà.
			return s("+ {value} autres ventes et factures", $remaining);
		}

		if(first($species) === 'sale') {
			return p("+ {value} autre vente", "+ {value} autres ventes", $remaining);
		}

		return p("+ {value} autre facture", "+ {value} autres factures", $remaining);

	}

	public static function getCashAccountUrl(\structure\Structure $eStructure, \cash\Register $eRegister, ?string $from): string {

		return \structure\StructureUi::urlConnected('/preaccounting/sale:updateCashAccounts', $eStructure)
			.'&register='.$eRegister['id'].'&from='.$from;

	}

	public function getCategories(\structure\Structure $eStructure, \Collection $cCategory, array $products, int $toVerifyItems, \Search $search): string {

		$tab = \session\SessionLib::get('preAccountingProductTab');
		if($tab instanceof \product\Category) {
			$tab = ($tab['id'] ?? NULL);
		}
		$h = '';

		$cCategory->filter(fn($e) => ($products[$e['id']] ?? 0) > 0);

		if(str_contains(LIME_REQUEST, '/importer')) {
			$url = \structure\StructureUi::urlFinancialYear(NULL, $eStructure).'/importer:verifier';
		} else {
			$url = \structure\StructureUi::urlConnected('/preaccounting/');
		}
		$url .= '&type=product&from='.$search->get('from').'&to='.$search->get('to');

		$h .= '<div class="tabs tabs-h tabs-h-fold">';
			$h .= '<div class="tabs-item">';

				foreach($cCategory as $eCategory) {

					if(($products[$eCategory['id']] ?? 0) > 0) {
						$h .= '<a href="'.$url.'&productTab='.$eCategory['id'].'" class="tab-item '.($eCategory['id'] === $tab ? 'selected' : '').'" >'.encode($eCategory['name']).' '.\main\DesignUi::getCounter($products[$eCategory['id']] ?? 0, 'solid').'</a>';
					}

				}

				$uncategorized = ($products[0] ?? 0);

				if($uncategorized > 0) {

					$h .= '<a href="'.$url.'&productTab=0" data-ajax-method="get" class="tab-item '.(NULL === $tab ? 'selected' : '').'" data-step="product" data-tab="0">'.s("Non catégorisé").' '.\main\DesignUi::getCounter($uncategorized, 'solid').'</a>';

				}

				if($toVerifyItems > 0) {
					$h .= '<a href="'.$url.'&productTab=items" data-ajax-method="get" class="tab-item '.($tab === 'items' ? 'selected' : '').'" data-step="product" data-tab="items">'.s("Articles").' '.\main\DesignUi::getCounter($toVerifyItems, 'solid').'</a>';
				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function products(\structure\Structure $eStructure, \Collection $cProduct, \Collection $cCategory, array $products, \Search $search, int $nProductToCheck, array $itemData): string {

		if($itemData['nToCheck'] === 0 and $nProductToCheck === 0) {
			return '<div class="util-empty">'.s("Tous vos produits ont un numéro de compte associé !").'</div>';
		}

		$h = $this->getCategories($eStructure, $cCategory, $products, $itemData['nToCheck'], $search);

		$tab = \session\SessionLib::get('preAccountingProductTab');

		if($tab === 'items') {

			$h .= $this->items($eStructure, $itemData['cItem'], GET('productTab'));

		} else {

			$form = new \util\FormUi();

			$url = LIME_REQUEST;
			$url = \util\HttpUi::removeArgument($url, 'profile');
			$url = \util\HttpUi::removeArgument($url, 'name');
			$url = \util\HttpUi::removeArgument($url, 'plant');

			$h .= '<div class="mb-2">';
				$h .= $form->openUrl($url, ['id' => 'preaccounting-payment-product', 'method' => 'get']);
					$h .= '<div style="display: flex; column-gap: 0.5rem;">';
						$h .= $form->select('profile', \product\ProductUi::p('profile')->values, $search->get('profile'), ['placeholder' => s("Type")]);
						$h .= $form->text('name', $search->get('name'), ['placeholder' => s("Nom du produit")]);
						$h .= $form->text('plant', $search->get('plant'), ['placeholder' => s("Espèce")]);
						$h .= $form->submit(s("Chercher"));

						if($search->notEmpty(['from', 'to'])) {
							$h .= '<a href="'.$url.'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('x-lg').'</a>';
						}

					$h .= '</div>';
				$h .= $form->close();
			$h .= '</div>';

			if($cProduct->empty()) {
				if($search->get('profile') or $search->get('name') or $search->get('plant')) {
					$h .= '<div class="util-empty">'.s("Il n'y a pas de produit sans numéro de compte à afficher avec vos critères de recherche.").'</div>';
				} else {
					$h .= '<div class="util-empty">'.s("Il n'y a plus de produit sans numéro de compte à afficher.").'</div>';
				}
				return $h;
			}

			$h .= '<table class="tr-even" data-batch="#batch-accounting-product">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="text-center">';
							$h .= '<input type="checkbox" class="batch-all batch-all-group" batch-type="product" onclick="Preaccounting.toggleGroupSelection(this)"/>';
						$h .= '</th>';
						$h .= '<th></th>';
						$h .= '<th>'.s("Nom").'</th>';
						$h .= '<th class="text-center">'.s("Numéro de compte").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cProduct as $eProduct) {

						$h .= '<tr>';
							$h .= '<td class="td-checkbox">';
								$h .= '<label>';
									$h .= '<input type="checkbox" name="batch[]" value="'.$eProduct['id'].'" batch-type="product" oninput="Preaccounting.changeSelection(this)"/>';
								$h .= '</label>';
							$h .= '</td>';

							$h .= '<td class="td-vignette">';
								$h .= new \media\ProductVignetteUi()->getCamera($eProduct, size: '4rem');
							$h .= '</td>';

							$h .= '<td class="product-item-name">';
								$h .= \product\ProductUi::getInfos($eProduct);
							$h .= '</td>';

							$h .= '<td class="text-center">';

								if($eProduct['privateAccountNumber']) {

									$value = new \account\AccountUi()->getTooltip($eProduct['privateAccountNumber'], $eProduct['privateAccount?']()->fetch($eStructure));

								} else {

									$value = '<span class="btn btn-outline-primary">'.s("Définir").'</span>';

								}

								if($eProduct->isManipulable()) {
									$h .= $eProduct->quick('privateAccountNumber', $value);
								}

							$h .= '</td>';
						$h .= '</tr>';
					}

				$h .= '</tbody>';

			$h .= '</table>';

			$h .= $this->getBatch($eStructure, 'product');

		}

		return $h;

	}

	public function getBatch(\structure\Structure $eStructure, string $type, \cash\Register $eRegister = new \cash\Register(), ?string $from = NULL): string {

		$url = match($type) {
			'product' => '/product/product:updateAccountNumber?structure='.$eStructure['id'],
			'item' => '/selling/item:updateAccountNumber?structure='.$eStructure['id'],
			'line' => \structure\StructureUi::urlConnected('/invoicing/line:updateAccountNumber', $eStructure),
			'cash-item' => self::getCashAccountUrl($eStructure, $eRegister, $from),
		};
		$title = match($type) {
			'product' => s("Pour les produits sélectionnés"),
			'item' => s("Pour les articles sélectionnés"),
			'line' => s("Pour les articles sélectionnés"),
			'cash-item' => s("Pour les articles sélectionnés"),
		};

		$menu = '<a data-ajax-submit="'.$url.'" data-ajax-method="get" class="batch-item">'.\Asset::icon('journal-text').'<span>'.s("Numéro de compte").'</span></a>';

		return \util\BatchUi::group('batch-accounting-'.$type, $menu, title: $title);

	}

	/**
	 * Le bouton vers la page des rapprochements, au-dessus des opérations bancaires, des ventes et des
	 * justificatifs, qui comptent chacun ce qui les concerne (`$target`). Rien quand il n'y a rien à
	 * rapprocher (PU-6) : l'absence de bouton le dit déjà. La page s'ouvre depuis l'écran `$origin`
	 * (`ReconciliateUi::url()`), sur l'onglet de ce que le bouton compte : celui de la banque compte toutes
	 * les opérations, ventes et justificatifs, les autres tombent sur l'onglet de leur origine.
	 */
	public static function getLinkToReconciliate(\structure\Structure $eStructure, int $nSuggestion, string $btn, string $origin, bool $short = FALSE, string $target = 'payment'): string {

		if($nSuggestion === 0) {
			return '';
		}

		$label = match($target) {
			'payment' => p("{value} paiement à rapprocher", "{value} paiements à rapprocher", $nSuggestion),
			'proof' => p("{value} justificatif à rapprocher", "{value} justificatifs à rapprocher", $nSuggestion),
		};

		$h = '<a class="btn '.$btn.'" href="'.ReconciliateUi::url($origin, eStructure: $eStructure, source: ($origin === 'bank') ? 'all' : NULL).'">';
			$h .= \Asset::icon('fire').' ';
			if($short) {
				$h .= '<span class="hide-md-up">';
					$h .= $nSuggestion;
				$h .= '</span>';
				$h .= '<span class="hide-sm-down">';
					$h .= $label;
				$h .= '</span>';
			} else {
				$h .= $label;
			}
		$h .= '</a>';

		return $h;
	}

	public function getTimeline(array $months, \financialYear\FinancialYear $eFinancialYear, \Search $search, string $tab, string $url): string {

		$h = '<div class="util-card preaccounting-timeline">';

			$h .= '<div class="preaccounting-timeline-header">';

				if($eFinancialYear->notEmpty()) {

					$h .= '<h4>'.($eFinancialYear->isCashReceipts() ? s("Année {value}", $eFinancialYear->getLabel()) : s("Exercice {value}", $eFinancialYear->getLabel())).'</h4>';

				} else {

					$year = (int)mb_substr(first($months)['date'], 0, 4);

					$h .= '<div class="preaccounting-timeline-year">';
						$h .= '<a href="'.$url.'&tab='.$tab.'&from='.($year - 1).'-01-01&to='.($year - 1).'-12-31" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('chevron-left').'</a>';
						$h .= '<h4>'.s("Année {value}", $year).'</h4>';
						if($year < \Clock::year()) {
							$h .= '<a href="'.$url.'&tab='.$tab.'&from='.($year + 1).'-01-01&to='.($year + 1).'-12-31" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('chevron-right').'</a>';
						}
					$h .= '</div>';

				}

				$isWholePeriod = ($search->get('from') === first($months)['from'] and $search->get('to') === last($months)['to']);

				if($isWholePeriod === FALSE) {
					$h .= '<a href="'.$url.'&tab='.$tab.'&from='.first($months)['from'].'&to='.last($months)['to'].'" class="btn btn-sm btn-outline-primary">'.($eFinancialYear->notEmpty() ? s("Tout l'exercice") : s("Toute l'année")).'</a>';
				}

			$h .= '</div>';

			$h .= '<div class="util-overflow-xs">';
				$h .= '<div class="util-timeline">';

					foreach($months as $month) {

						$name = mb_ucfirst(\util\DateUi::getMonthName((int)mb_substr($month['date'], 5, 2), type: 'short'));

						$classes = ['util-timeline-month'];

						if($search->get('from') === $month['from'] and $search->get('to') === $month['to']) {
							$classes[] = 'util-timeline-selected';
						}

						$classes[] = $this->getTimelineState($month['state']);

						$content = '<small>'.$name.'</small>';
						$content .= '<b>'.match($month['state']) {
							ResumeLib::MONTH_TODO => $month['todo'],
							ResumeLib::MONTH_DONE => \Asset::icon('check-lg'),
							ResumeLib::MONTH_NONE => '–',
						}.'</b>';

						if($month['state'] === ResumeLib::MONTH_NONE) {
							$h .= '<span class="'.implode(' ', $classes).'">'.$content.'</span>';
						} else {
							$h .= '<a href="'.$url.'&tab='.$tab.'&from='.$month['from'].'&to='.$month['to'].'" class="'.implode(' ', $classes).'">'.$content.'</a>';
						}

					}

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qui reste à contrôler est une anomalie à corriger, pas une tâche : la couleur d'alerte.
	 */
	private function getTimelineState(string $state): string {

		return match($state) {
			ResumeLib::MONTH_TODO => 'preaccounting-import-timeline-pending',
			ResumeLib::MONTH_DONE => 'util-timeline-done',
			ResumeLib::MONTH_NONE => 'util-timeline-none',
		};

	}

	public function getSearchPeriod(\Search $search): string {

		$getArgs = $_GET;
		unset($getArgs['origin']);
		unset($getArgs['structure']);

		$h = '<div class="util-block-search">';

			$form = new \util\FormUi();

			$h .= $form->openAjax(LIME_REQUEST_PATH.'?'.http_build_query($getArgs).'&type='.GET('type').'&importType='.GET('importType'), ['method' => 'get', 'class' => 'util-search']);

				$h .= $form->hidden('structure', \structure\Structure::getConnected()['id']);

				$h .= $form->searchField($form->inputGroup($form->addon(s("Du")).
					$form->date('from', $search->get('from')).
					$form->addon(s("au")).
					$form->date('to', $search->get('to'))
				), s("Période"));

				$h .= '<div>';
					$h .= $form->submit(s("Valider"));
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	public function export(\structure\Structure $eStructure, array $operations, int $nSale, int $nInvoice, int $nCash, \Collection $cInvoice, \Collection $cWallet, \Collection $cCashMissingAccount, \Search $search): string {

		$h = $this->getSearchFec($eStructure, $search);

		$h .= $this->getCashMissingAccount($eStructure, $cCashMissingAccount);

		if(count($operations) > 0) {

			// Attention, le calcul est credit - debit car on va compter les contreparties pour les avoir toutes (et non pas la banque ni la caisse).
			$filteredOperations = array_filter(
				$operations,
				fn($operation) => $operation[\preaccounting\FecLib::EXTRA_FEC_COLUMN_IS_SUMMED] === 1
			);

			$totalDebit = array_sum(array_column($filteredOperations, \preaccounting\FecLib::FEC_COLUMN_DEBIT));
			$totalCredit = array_sum(array_column($filteredOperations, \preaccounting\FecLib::FEC_COLUMN_CREDIT));

			$h .= '<ul class="util-summarize util-summarize-overflow">';

				$h .= '<li>';
					$h .= '<div>';
						$h .= '<h5>'.p("Écriture", "Écritures", count($operations)).'</h5>';
						$h .= '<div>'.count($operations).'</div>';
					$h .= '</div>';
				$h .= '</li>';

				$h .= '<li>';
					$h .= '<div>';
						$h .= '<h5>';

							$h .= match($search->get('filter')) {
								NULL => s("Ventes et factures"),
								'hasInvoice' => p("Facture", "Factures", $nInvoice),
								'noInvoice' => p("Vente", "Ventes", $nSale),
								default => p("Opération de caisse", "Opérations de caisse", $nCash)
							};

						$h .= '</h5>';
							$h .= '<div>';

							$salesAndInvoicesOperations = array_filter(
								$operations,
								fn($operation) => in_array($operation[\preaccounting\FecLib::EXTRA_FEC_COLUMN_ORIGIN], ['invoice', 'invoicing', 'sale'])
							);

							$nSalesAndInvoices = count(array_unique(array_column($salesAndInvoicesOperations, \preaccounting\FecLib::FEC_COLUMN_DOCUMENT)));

							$h .= match($search->get('filter')) {
								NULL => $nSalesAndInvoices + $nCash,
								'hasInvoice' => $nSalesAndInvoices,
								'noInvoice' => $nSalesAndInvoices,
								default => $nCash,
							};

						$h .= '</div>';
					$h .= '</div>';
				$h .= '</li>';

				$h .= '<li>';
					$h .= '<div>';
						$h .= '<h5>'.s("Montant").'</h5>';
						$h .= '<div>'.\util\TextUi::money(round($totalCredit - $totalDebit, 2)).'</div>';
					$h .= '</div>';
				$h .= '</li>';

			$h .= '</ul>';

			parse_str(mb_substr(LIME_REQUEST_ARGS, 1), $args);
			$url = \structure\StructureUi::urlConnected('/preaccounting/:fec').'&'.http_build_query($args);

			$h .= '<div class="mt-2 mb-2 text-center">';
				$h .= '<a class="dropdown-toggle btn btn-lg btn-secondary" data-dropdown="bottom-down" >'.\Asset::icon('download').' '.s("Télécharger le fichier {fec}", ['fec' => '<span class="badge badge-primary">FEC</span>']).'</a>';
				$h .= '<div class="dropdown-list">';
					$h .= '<a href="'.$url.'&format=csv" class="dropdown-item" data-ajax-download data-waiter>';
						$h .= s("Au format CSV");
					$h .= '</a>';
					$h .= '<a href="'.$url.'&format=txt" class="dropdown-item" data-ajax-download data-waiter>';
						$h .= s("Au format TXT");
					$h .= '</a>';
				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="util-overflow">';
				$h .= $this->list($eStructure, $operations, $cInvoice, $cWallet);
			$h .= '</div>';

		} else {

			if($search->empty(['id'])) {

				$h .= \main\DesignUi::getCallout('info', s("Il n'y a aucune donnée comptable à afficher."));

			} else {

				$h .= '<div class="util-empty">';
					$h .= s("Aucune vente ne correspond à vos critères de recherche.");
				$h .= '</div>';

			}

		}

		return $h;
	}

	/**
	 * Les lignes de caisse que le fichier laisse de côté faute de compte (`FecLib::generateAll()`), avec la phrase et
	 * le lien de l'onglet d'import, qui mènent à la ligne où elle reçoit son compte (`Cash::acceptAccountCompletion()`).
	 */
	public function getCashMissingAccount(\structure\Structure $eStructure, \Collection $cCash): string {

		if($cCash->empty()) {
			return '';
		}

		$content = '<p>'.p(
			"<b>Une opération de caisse</b> ne figure pas dans le fichier.",
			"<b>{value} opérations de caisse</b> ne figurent pas dans le fichier.",
			$cCash->count()
		).'</p>';

		$content .= '<ul class="mb-0">';

			foreach($cCash as $eCash) {

				$content .= '<li>';
					$content .= s("{operation} du {date}, {amount}", [
						'operation' => encode(\cash\CashUi::getName($eCash)),
						'date' => \util\DateUi::numeric($eCash['date']),
						'amount' => \util\TextUi::money($eCash['amountIncludingVat']),
					]);
					$content .= '<div class="util-annotation">'.new SaleUi()->getIgnoredReasonText(ImportLib::IGNORED_MISSING_CASH_ACCOUNT, $eCash, $eStructure).'</div>';
				$content .= '</li>';

			}

		$content .= '</ul>';

		return \main\DesignUi::getCallout('warning', $content);

	}

	public function toDate(string $fecDate): string {

		if(mb_strlen($fecDate) !== 8) {
			throw new \Exception("Unknown date format.");
		}

		return mb_substr($fecDate, 0, 4).'-'.mb_substr($fecDate, 4, 2).'-'.mb_substr($fecDate, 6, 2);
	}

	public function list(\structure\Structure $eStructure, array $operations, \Collection $cInvoice, \Collection $cWallet): string {

		$nOperations = count($operations);
		if($nOperations > 100) {
			$operations = array_slice($operations, 0, 100);
		}

		$h = '<table class="tr-hover tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th rowspan="2">'.s("Date").'</th>';
					$h .= '<th colspan="2" class="text-center">'.s("Journal").'</th>';
					$h .= '<th colspan="2" class="text-center">'.s("Compte").'</th>';
					$h .= '<th colspan="2" class="text-center">'.s("Pièce justificative").'</th>';
					$h .= '<th rowspan="2" class="text-end">'.s("Débit").'</th>';
					$h .= '<th rowspan="2" class="text-end">'.s("Crédit").'</th>';
					$h .= '<th colspan="2" class="text-center">'.s("Paiement").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th>'.s("Code").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-center">'.s("Numéro").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th>'.s("Référence").'</th>';
					$h .= '<th class="text-center">'.s("Date").'</th>';
					$h .= '<th class="text-center">'.s("Date").'</th>';
					$h .= '<th>'.s("Moyen").'</th>';
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($operations as $operation) {

					if($operation[FecLib::EXTRA_FEC_COLUMN_ORIGIN] === 'wallet') {

						$eWallet = $cWallet->find(fn($e) => $e['id'] === (int)$operation[FecLib::FEC_COLUMN_DOCUMENT], limit: 1, default: new \payment\Wallet());

					} else {

						$eWallet = new \payment\Wallet();

					}

					$h .= '<tr>';
						$h .= '<td>';
						if($operation[FecLib::FEC_COLUMN_DATE]) {
							$h .= \util\DateUi::numeric($this->toDate($operation[FecLib::FEC_COLUMN_DATE]));
						}
						$h .= '</td>';
						$h .= '<td>'.encode($operation[FecLib::FEC_COLUMN_JOURNAL_CODE]).'</td>';
						$h .= '<td>'.encode($operation[FecLib::FEC_COLUMN_JOURNAL_TEXT]).'</td>';
						$h .= '<td class="text-center t-highlight">';
							if($operation[FecLib::FEC_COLUMN_ACCOUNT_LABEL] === '') {
								$h .= new SaleUi()->emptyData();
							} else {
								$h .= '<span class="badge badge-reference">'.encode($operation[FecLib::FEC_COLUMN_ACCOUNT_LABEL]).'</span>';
							}
						$h .= '</td>';
						$h .= '<td class="t-highlight">'.encode($operation[FecLib::FEC_COLUMN_ACCOUNT_DESCRIPTION]).'</td>';
						$h .= '<td>';
							if($operation[FecLib::EXTRA_FEC_COLUMN_ORIGIN] === 'invoice' and $cInvoice->offsetExists($operation[FecLib::FEC_COLUMN_DOCUMENT])) {

								$document = $operation[FecLib::FEC_COLUMN_DOCUMENT];
								$url = \structure\StructureUi::urlSellingInvoices($eStructure).'?name='.$document;

							} else if($operation[FecLib::EXTRA_FEC_COLUMN_ORIGIN] === 'sale') {

								$url = \structure\StructureUi::urlSellingSalesAll($eStructure).'?document='.$operation[FecLib::FEC_COLUMN_DOCUMENT];
								$document = s("Vente n°{value}", $operation[FecLib::FEC_COLUMN_DOCUMENT]);

							} else if($operation[FecLib::EXTRA_FEC_COLUMN_ORIGIN] === 'register') {

								$url = '';
								$document = $operation[FecLib::FEC_COLUMN_DESCRIPTION];

							} else if($operation[FecLib::EXTRA_FEC_COLUMN_ORIGIN] === 'wallet' and $eWallet->notEmpty()) {

								$url = \selling\CustomerUi::url($eWallet['customer']);
								$document = $operation[FecLib::FEC_COLUMN_DESCRIPTION];

							} else {

								$url = NULL;
								$document = $operation[FecLib::FEC_COLUMN_DOCUMENT];

							}

							if($url) {

								$h .= '<a class="btn btn-outline-primary btn-xs" href="'.$url.'">';
									$h .= $document;
								$h .= '</a>';

							} else {

								$h .= encode($document);

							}
						$h .= '</td>';
						$h .= '<td class="text-center">';
						if($operation[FecLib::FEC_COLUMN_DOCUMENT_DATE]) {
							$h .= \util\DateUi::numeric($this->toDate($operation[FecLib::FEC_COLUMN_DOCUMENT_DATE]));
						}
						$h .= '</td>';

						$h .= '<td class="t-highlight text-end">';
						if($operation[FecLib::FEC_COLUMN_DEBIT]) {
							$h .= \util\TextUi::money($operation[FecLib::FEC_COLUMN_DEBIT]);
						}
						$h .= '</td>';
						$h .= '<td class="t-highlight text-end">';
						if($operation[FecLib::FEC_COLUMN_CREDIT]) {
							$h .= \util\TextUi::money($operation[FecLib::FEC_COLUMN_CREDIT]);
						}
						$h .= '</td>';
						$h .= '<td class="text-center">';
						if($operation[FecLib::FEC_COLUMN_PAYMENT_DATE]) {
							$h .= \util\DateUi::numeric($this->toDate(($operation[FecLib::FEC_COLUMN_PAYMENT_DATE])));
						}
						$h .= '</td>';
						$h .= '<td>'.encode($operation[FecLib::FEC_COLUMN_PAYMENT_METHOD]).'</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';

		$h .= '</table>';

		if($nOperations > 100) {
			$content = s("Seules les 100 premières écritures sont affichées.");
			$content .= '<br/>'.s("Vous pouvez télécharger le fichier {fec} pour consulter l'intégralité des données.", ['fec' => '<span class="badge badge-primary">FEC</span>']);

			$h .= \main\DesignUi::getCallout('info', $content);
		}

		return $h;

	}
}
?>
