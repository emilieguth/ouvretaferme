<?php
namespace financialYear;

class FinancialYear extends FinancialYearElement {

	/** Qui refuse un changement de régime ou de fréquence après un dépôt (getVatSettingsFrozenBy()). */
	const VAT_FROZEN_BY_LAW = 'law';
	const VAT_FROZEN_BY_OTF = 'otf';

	/** Ce qui fige les dates de l'exercice (FinancialYearLib::getDatesLock()). */
	const DATES_LOCK_OPERATION = 'operation';
	const DATES_LOCK_CLOSING = 'closing';
	const DATES_LOCK_VAT = 'vat';
	const DATES_LOCK_ASSET = 'asset';
	const DATES_LOCK_IMPORT = 'import';
	const DATES_LOCK_CASH_RECEIPTS = 'cash-receipts';

	/** Ce qui refuse pour l'instant de rouvrir un exercice clos (getReOpenLock()). */
	const REOPEN_LOCK_NEXT_OPENED = 'next-opened';
	const REOPEN_LOCK_OPEN_COUNT = 'open-count';

	// L'impôt de plein droit de chaque forme (BOI-IS-CHAMP-10-10 § 1, BOI-IS-CHAMP-40 § 10) ; la SARL n'en a pas, faute de distinguer l'EURL
	const INCOME_TAX_BY_LEGAL_CATEGORY = [
		1000 => FinancialYear::IR,
		2200 => FinancialYear::IR,
		2300 => FinancialYear::IR,
		6533 => FinancialYear::IR,
		6597 => FinancialYear::IR,
		6598 => FinancialYear::IR,
		5500 => FinancialYear::IS,
		5710 => FinancialYear::IS,
	];

	// La SARL, la SA et la SAS, sous leur catégorie ramenée à sa famille (StructureLib) : les sociétés commerciales, pas le GAEC, l'EARL ni la SCEA
	const COMMERCIAL_LEGAL_CATEGORIES = [5410, 5500, 5710];

	// Les réels hors bénéfice agricole, pour une société de services ou une société civile : ni simplifié agricole de
	// TVA, ni 2139 ou 2143 (CGI, art. 298 bis : le simplifié agricole est celui des exploitants agricoles)
	const REAL_GENERAL = [FinancialYear::REEL_SIMPLIFIE_GENERAL, FinancialYear::REEL_NORMAL_GENERAL];

	// Le réel normal impose l'engagement, agricole (CGI art. 72 à 73 E) ou non (C. com. L123-12) ; le réel simplifié
	// admet la trésorerie des deux côtés (CGI art. 74 et 302 septies A ter A, C. com. L123-25)
	const ACCRUAL_REQUIRED = [FinancialYear::BA_REEL_NORMAL, FinancialYear::REEL_NORMAL_GENERAL];

	public static function getSelection(): array {

		return parent::getSelection() + [
			'cDocument' => Document::model()
				->select(self::getDocumentSelection())
				->whereGeneration('NOT IN', Document::FAIL)
				->delegateCollection('financialYear', 'type'),
		];

	}

	/**
	 * Le hash du contenu désigne le fichier du PDF généré (media\FinancialYearPdfUi), que lit la route
	 * financialYear/{id}/document de l'API : il est sous-sélectionné ici plutôt que côté appelant, faute
	 * de quoi 'content' ne porterait que son id.
	 */
	private static function getDocumentSelection(): array {

		$select = Document::getSelection();
		unset($select[array_search('content', $select, TRUE)]);
		$select['content'] = ['id', 'hash'];

		return $select;

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function getLabel(): string {

		if($this->empty()) {
			return '';
		}

		if(substr($this['startDate'], 0, 4) === substr($this['endDate'], 0, 4)) {
			return substr($this['startDate'], 0, 4);
		}

		return substr($this['startDate'], 0, 4).' - '.substr($this['endDate'], 0, 4);

	}

	// Comptabilité agricole
	public function isAccounting() {
		return $this['accountingMode'] === FinancialYear::ACCOUNTING;
	}

	// Livre des recettes
	public function isCashReceipts() {
		return $this->exists() and $this['accountingMode'] === FinancialYear::CASH_RECEIPTS;
	}

	public function isAgriculturalPlan(): bool {
		return $this['plan'] === FinancialYear::AGRICULTURAL;
	}

	// Comptabilité à l'engagement
	public function isAccrualAccounting() {
		return $this->exists() and $this['accountingType'] === FinancialYear::ACCRUAL;
	}

	// Comptabilité de trésorerie
	public function isCashAccounting() {
		return $this['accountingType'] === FinancialYear::CASH;
	}

	/**
	 * L'engagement est en service sur cet exercice : le type le dit, et la structure connectée passe la
	 * porte (hors de FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED). Tout ce qui distingue
	 * l'engagement de la trésorerie dans les écritures (facture à sa date, TVA d'attente, lettrage,
	 * à-nouveaux par ligne) branche ici et nulle part ailleurs ; isAccrualAccounting() ne dit que le
	 * type, et garde les lecteurs d'avant la porte.
	 */
	public function isAccrualEnabled(): bool {
		return ($this->isAccrualAccounting() and \structure\Structure::getConnected()->acceptAccrual());
	}

	public function isCurrent() {
		return $this['startDate'] <= \Clock::date() and $this['endDate'] >= \Clock::date();
	}

	public function isEnded(): bool {
		return ($this['endDate'] < \Clock::date());
	}

	public function isIndividual() {

		$this->expects(['legalCategory']);

		return $this['legalCategory'] === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

	}

	public function isCompany() {

		$this->expects(['legalCategory']);

		return $this['legalCategory'] !== \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

	}

	public function acceptAdd(): bool {
		return ($this['status'] === FinancialYearElement::OPEN);
	}

	public function acceptResultUpdate(): bool {
		return ($this['status'] === FinancialYearElement::OPEN and $this['closeDate'] === NULL);
	}

	public function acceptImportFec(): bool {

		if($this->isCashReceipts()) {
			return FALSE;
		}

		$this->expects(['nOperation']);
		return ($this->isClosed() === FALSE);

	}

	/**
	 * L'exercice accepte-t-il qu'on modifie ce qui alimentera sa comptabilité ?
	 *
	 * Deux gestes le font, et le nom porte les deux : poser un numéro de compte sur un produit, un
	 * article ou une ligne de facture, et écarter un règlement ou une vente de l'import. Le second
	 * n'écrit aucun compte mais décide de ce qui entrera — il change le résultat de l'exercice
	 * autant que le premier, et c'est pourquoi le nom dit « comptabilité » et non « compte ».
	 *
	 * Nommé d'après le geste qu'il autorise, comme acceptImportFec() et acceptInventory(), et non
	 * d'après l'écran qui le demande — l'état est celui de l'exercice, l'usage regarde l'appelant.
	 *
	 * ⚠️ **Une seule source, lue par l'écran et par les routes d'écriture.** L'écran l'emploie pour
	 * éteindre champs, cases et barre de sélection, les routes de la précomptabilité pour refuser ;
	 * deux tests d'état finiraient par diverger, et c'est déjà arrivé — l'écran annonçait
	 * « consultables en lecture seulement » pendant que la route acceptait un POST et écrivait pour
	 * de bon (constaté en base le 2026-09-08, exercice 2025 clos).
	 *
	 * ⚠️ Le vide se teste et ne se fabrique pas : un exercice de repli répondrait « fermé » sans le
	 * savoir. `StructureLib::load()` (`:381`) pose toujours `eFinancialYear`, donc l'appelant lit
	 * l'élément sans garde.
	 */
	public function acceptAccountingWrite(): bool {

		return ($this->empty() === FALSE and $this->isClosed() === FALSE);

	}

	/**
	 * L'exercice a-t-il des comptes de tiers ? Les comptes 411 et 401 ne vivent qu'à l'engagement, livre
	 * des recettes exclu. L'écran des comptes de tiers, son lettrage et son PDF se ferment par cette
	 * réponse, et la fiche d'un tiers n'y mène que par elle : une seconde copie de la règle ferait
	 * paraître un bouton vers une page close.
	 */
	public function acceptThirdPartyBalance(): bool {

		return ($this->isCashReceipts() === FALSE and $this->isAccrualEnabled());

	}

	/**
	 * L'exercice accepte-t-il qu'on pose ou change son régime de TVA et sa fréquence ?
	 *
	 * Une fois qu'une déclaration déposée tombe dans ses dates, un exercice qui a ses réglages ne les
	 * change plus : une option et une renonciation prennent effet au 1er janvier
	 * (BOI-TVA-SECT-80-30-60-20 § 130 et 170), un changement en cours d'année n'a donc pas de cas légal.
	 *
	 * Un exercice qui n'a pas encore ses réglages se paramètre une fois, même si une déclaration
	 * déposée depuis l'exercice précédent le touche déjà : un trimestre civil à cheval. L'étape
	 * `covered` de vatFrequency limite alors les fréquences à celles qui ne découpent pas ce dépôt.
	 */
	public function acceptUpdateVat(): bool {

		$this->expects(['hasVat', 'status', 'closeDate', 'endDate']);

		if($this['hasVat'] === FALSE or $this->isClosed()) {
			return FALSE;
		}

		return ($this->getVatSettingsFrozenBy() === NULL);

	}

	/**
	 * Pourquoi le régime et la fréquence ne changent plus, NULL tant qu'ils changent encore.
	 *
	 * Deux causes que l'écran doit distinguer, parce qu'elles n'appellent pas la même réponse : au
	 * simplifié agricole, c'est la loi (l'option prend effet au 1er janvier, BOI-TVA-SECT-80-30-60-20
	 * § 130 et 170), et il n'y a personne à contacter ; ailleurs, aucun texte lu ne décrit le changement
	 * en cours d'année, et c'est une limite d'OTF que l'équipe peut traiter au cas par cas.
	 */
	public function getVatSettingsFrozenBy(): ?string {

		$this->expects(['hasDeclared', 'vatSystem', 'vatFrequency']);

		if($this->hasVatSettings() === FALSE or $this['hasDeclared'] === FALSE) {
			return NULL;
		}

		return match($this['vatSystem']) {
			FinancialYear::SIMPLIFIE_AGRICOLE => FinancialYear::VAT_FROZEN_BY_LAW,
			FinancialYear::REEL_NORMAL, FinancialYear::REEL_SIMPLIFIE => FinancialYear::VAT_FROZEN_BY_OTF,
		};

	}

	/**
	 * Les deux questions d'un coup, pour l'écran : l'exercice accepte-t-il, et la personne a-t-elle
	 * le droit. Les assert* sont déclarés un par un dans Data.php, ils ne se devinent pas d'un
	 * accept*.
	 */
	public function assertUpdateVat(): bool {

		return $this->acceptUpdateVat() and $this->canUpdate();

	}

	/**
	 * Le bourg de l'exercice se bâtit sur ses disponibilités : le livre des recettes, qui n'en tient
	 * pas, n'en a pas.
	 *
	 * Il ne s'ouvre que sur un exercice clos (décidé le 2026-10-15). C'est une décision de
	 * produit, et la seule garde qui la porte : sans le second terme, l'onglet « En 3D », sa page, l'aperçu
	 * de la Synthèse et le bloc de l'accueil rouvrent ensemble sur l'exercice ouvert.
	 */
	public function acceptScene(): bool {
		return (\overview\AnalysisLib::hasTreasury($this) and $this->isClosed());
	}

	/**
	 * L'exercice qui aura son bourg à la clôture : il tient des disponibilités, et il n'est pas encore
	 * clos. L'annonce se lit ici, et non par ce que `acceptScene()` refuse, qui refuse aussi le livre
	 * des recettes.
	 */
	public function acceptSceneTeaser(): bool {
		return (\overview\AnalysisLib::hasTreasury($this) and $this->isClosed() === FALSE);
	}

	/**
	 * Le droit est celui des analyses financières, que le rôle d'analyse donne sans donner la lecture
	 * de la comptabilité : canRead() le refuserait.
	 */
	public function assertScene(): bool {
		return $this->acceptScene() and \structure\Structure::getConnected()->canAnalyzeAccounting();
	}

	public function acceptOpen(): bool {

		// Le livre des recettes n'a pas de bilan (CGI art. 64 bis) : rien à reporter d'un exercice
		// sur l'autre, donc pas d'à-nouveau à écrire.
		if($this->isCashReceipts()) {
			return FALSE;
		}

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($this);

		if($this->hasOpeningBalance()) {
			return FALSE;
		}

		// Pour la même raison, l'exercice qui suit un livre n'a rien à reprendre de lui : il ne s'ouvre que sur
		// un bilan d'entrée composé à neuf, en compta complète (EntryBalanceLib::isEntryBalance()).
		if(
			$eFinancialYearPrevious->isCashReceipts() and
			EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $this) === FALSE
		) {
			return FALSE;
		}

		if($eFinancialYearPrevious->empty()) {
			return ($this['openDate'] === NULL);
		}

		return $eFinancialYearPrevious->isClosed();

	}

	public function acceptDelete(): bool {

		return (
			$this['closeDate'] === NULL and $this['status'] === FinancialYear::OPEN and
			\journal\Operation::model()->whereFinancialYear($this)->count() === 0 and
			// Un envoi se garde dix ans avec l'exercice de sa liasse (R-15, R-107)
			\company\TeletransmissionLib::hasForFinancialYear($this, FALSE) === FALSE
		);

	}

	public function acceptClosingArchive(): bool {

		return $this->isClosed();

	}

	public function acceptOpeningArchive(): bool {

		return $this['openDate'] !== NULL;

	}

	public function acceptBalanceSheetArchive(): bool {

		return $this['openDate'] !== NULL;

	}

	/**
	 * Ce que cet exercice a de quoi archiver, type de document par type de document.
	 *
	 * L'écran des cases à cocher et la création des documents portaient la même liste de
	 * conditions, recopiée de part en part : le jour où un type s'ajoute, l'oubli d'un des
	 * deux côtés donne soit une case qui ne produit rien, soit un document qu'aucune case
	 * n'a demandé.
	 *
	 * Le livre des recettes n'en garde que le livre journal : le plan comptable et la table de TVA
	 * relèvent de la comptabilité complète (décidé le 2026-11-07). Il n'a ni bilan, ni
	 * immobilisations, ni trésorerie (`overview\AnalysisLib::hasTreasury()`), son résultat se lit
	 * sur les recettes encaissées et non sur un compte de résultat (`overview/page/index.p.php`), et
	 * sans partie double ni le FEC ni la balance ne s'équilibrent. Aucun de ces états n'a d'écran ni
	 * de PDF dans ce mode (`DocumentUi::list()`) : l'archive était la dernière porte ouverte. Il y
	 * ajoute, à sa clôture, le livre-journal des recettes et le registre des achats des années qu'il
	 * lit et qui ne sont plus provisoires : ce sont les livres que ce régime présente (article 64 bis
	 * du CGI).
	 */
	public function acceptArchive(string $document): bool {

		if($this->isCashReceipts()) {

			if(Document::getYear($document) !== NULL) {
				return in_array($document, ClosingLib::getBooksMadeFinal($this), TRUE);
			}

			return in_array($document, ArchiveSetting::CASH_RECEIPTS_TYPES, TRUE);

		}

		if(Document::getYear($document) !== NULL) {
			return FALSE;
		}

		return match($document) {
			ArchiveSetting::BALANCE_SHEET => $this->acceptBalanceSheetArchive(),
			ArchiveSetting::OPENING => $this->acceptOpeningArchive(),
			ArchiveSetting::CLOSING => $this->acceptClosingArchive(),
			default => TRUE,
		};

	}

	public function hasOpen(): bool {

		return $this['openDate'] !== NULL;

	}

	public function hasOpeningBalance(): bool {

		return $this['hasOpeningBalance'] === TRUE;

	}

	public function hasClosed(): bool {

		return $this['closeDate'] !== NULL;

	}

	/**
	 * Le régime et la fréquence sont posés, et, quand la déclaration annuelle au simplifié agricole peut
	 * suivre l'année civile ou l'exercice, l'option est confirmée.
	 */
	public function hasVatSettings(): bool {

		// Un exercice qui n'existe pas n'a rien paramétré : la garde est ici plutôt que chez chacun
		// des appelants, dont l'un lit l'exercice courant d'une structure qui peut n'en avoir aucun.
		if($this->empty()) {
			return FALSE;
		}

		$this->expects(['vatSystem', 'vatFrequency']);

		if($this['vatSystem'] === NULL or $this['vatFrequency'] === NULL) {
			return FALSE;
		}

		return ($this->isVatOptionFinancialYearAsked() === FALSE or $this->getVatOptionFinancialYear() !== NULL);

	}

	/** L'exercice couvre-t-il une année civile entière, du 1er janvier au 31 décembre ? */
	public function isCivilYear(): bool {

		$this->expects(['startDate']);

		return (
			$this->isWithinCivilYear() and
			mb_substr($this['startDate'], 5) === '01-01'
		);

	}

	/**
	 * L'exercice tient-il dans une seule année civile close au 31 décembre ? C'est le seul cas où
	 * l'annuelle a la même période sur l'année civile et sur l'exercice.
	 */
	public function isWithinCivilYear(): bool {

		$this->expects(['startDate', 'endDate']);

		return (
			mb_substr($this['startDate'], 0, 4) === mb_substr($this['endDate'], 0, 4) and
			mb_substr($this['endDate'], 5) === '12-31'
		);

	}

	/**
	 * La déclaration annuelle de cet exercice peut-elle suivre l'exercice sur option plutôt que l'année
	 * civile (BOI-TVA-SECT-80-30-60-20 § 30, 40) ?
	 */
	public function isVatOptionFinancialYearAsked(): bool {

		$this->expects(['vatSystem', 'vatFrequency']);

		return (
			$this['vatSystem'] === FinancialYear::SIMPLIFIE_AGRICOLE and
			$this['vatFrequency'] === FinancialYear::ANNUALLY and
			$this->isWithinCivilYear() === FALSE
		);

	}

	/**
	 * L'option, à lire à la place de la colonne : un exercice clos sans réponse ne se confirme plus, et
	 * vaut le défaut légal, l'année civile (§ 30).
	 */
	public function getVatOptionFinancialYear(): ?bool {

		$this->expects(['vatOptionFinancialYear', 'status', 'closeDate']);

		if($this['vatOptionFinancialYear'] === NULL and $this->isClosed()) {
			return FALSE;
		}

		return $this['vatOptionFinancialYear'];

	}

	/**
	 * L'option est-elle possible après l'exercice précédent ? Un exercice trimestriel suivi d'un exercice
	 * sous option ouvert en cours de trimestre laisse un trimestre partiel dont le traitement légal n'est
	 * pas décrit : OTF le refuse, et l'équipe le traite au cas par cas.
	 */
	public function isVatOptionFinancialYearPossibleAfterPrevious(): bool {

		$this->expects(['startDate', 'eFinancialYearPrevious']);

		return (
			$this['eFinancialYearPrevious']->empty() or
			$this['eFinancialYearPrevious']['vatFrequency'] !== FinancialYear::QUARTERLY or
			in_array(mb_substr($this['startDate'], 5), ['01-01', '04-01', '07-01', '10-01'], TRUE)
		);

	}

	/**
	 * Les dates que les étapes `early`, `ended` et `late` acceptent ensemble pour cette date d'option, bornes
	 * comprises : le message de leurs refus les annonce, et ne peut donc pas s'écarter de ce que build()
	 * laisse passer.
	 *
	 * L'option vaut pour l'année civile où elle est notifiée, si l'exercice la gouverne : du 1er janvier, ou
	 * de l'ouverture pour l'année où il commence, au 4 mai, « formulée avant le 5 mai N »
	 * (BOI-TVA-SECT-80-30-60-20 § 130), et au plus tard à la clôture. Une date hors de ces années se juge
	 * contre la plus proche.
	 */
	public function getVatOptionDateRange(?string $vatOptionDate): array {

		$this->expects(['vatOptionDateWindows']);

		$windows = $this['vatOptionDateWindows'];

		if($vatOptionDate !== NULL and array_key_exists((int)mb_substr($vatOptionDate, 0, 4), $windows)) {
			return $windows[(int)mb_substr($vatOptionDate, 0, 4)];
		}

		return ($vatOptionDate !== NULL and $vatOptionDate > last($windows)[1]) ? last($windows) : first($windows);

	}

	public function isClosed(): bool {

		return $this['closeDate'] !== NULL and $this['status'] === FinancialYear::CLOSE;

	}

	// Un exercice qui ne tient pas dans une année civile : un mois seul n'y désigne plus rien
	public function overlapsYears(): bool {

		return mb_substr($this['startDate'], 0, 4) !== mb_substr($this['endDate'], 0, 4);

	}

	/**
	 * La forme juridique est-elle hors de portée de la validation en cours ?
	 *
	 * À la création, elle arrive forcément dans le même POST. À la mise à jour, elle peut ne pas
	 * faire partie du formulaire — sur un exercice clos, getPropertiesUpdate() ne laisse que
	 * gaecFormat et associates, et un formulaire ciblé peut n'en poster que deux — et c'est alors
	 * celle déjà enregistrée qui fait foi. S'en tenir à isBuilt() rendait les contrôles GAEC inertes
	 * dès que la forme juridique n'était pas repostée.
	 */
	private static function hasNoLegalCategory(\PropertyList $l, FinancialYear $e): bool {

		return ($l->isBuilt('legalCategory') === FALSE and $e->exists() === FALSE);

	}

	/**
	 * Le règlement ANC 2022-06 supprime les comptes exceptionnels 671, 675, 771, 775 et 777 pour les
	 * exercices ouverts à compter du 1er janvier 2025 (son article 27, qui laisse le choix avant).
	 */
	public function hasExceptionalClassesClosed(): bool {

		$this->expects(['startDate']);

		return $this['startDate'] >= \account\AccountSetting::EXCEPTIONAL_CLASSES_CLOSED_FROM;

	}

	public function isCommercialCompany(): bool {

		$this->expects(['legalCategory']);

		return in_array($this['legalCategory'], FinancialYear::COMMERCIAL_LEGAL_CATEGORIES, TRUE);

	}

	public function isGaec(): bool {

		$this->expects(['legalCategory']);

		return ($this['legalCategory'] === \structure\StructureSetting::CATEGORIE_GAEC);

	}

	public function isEarl(): bool {

		$this->expects(['legalCategory']);

		return ($this['legalCategory'] === \structure\StructureSetting::CATEGORIE_EARL);

	}

	/**
	 * Un GAEC a-t-il déclaré sa forme et son nombre d'associés ?
	 *
	 * Les deux commandent le calcul de la taxe sur le chiffre d'affaires des exploitants agricoles
	 * (cf. \vat\AdarLib) : un GAEC total multiplie le forfait et le seuil des tranches par son nombre
	 * d'associés, un GAEC partiel est dispensé de la taxe. Sans ces champs, on ne sait ni si la taxe
	 * est due, ni combien.
	 *
	 * build() les exige depuis, mais les exercices créés avant peuvent en être dépourvus.
	 */
	public function hasGaecInformation(): bool {

		if($this->empty() or $this->isGaec() === FALSE) {
			return TRUE;
		}

		$this->expects(['gaecFormat', 'associates']);

		return ($this['gaecFormat'] !== NULL and (int)$this['associates'] > 0);

	}

	public function acceptGenerateOpen(): bool {

		return ($this['openDate'] !== NULL and DocumentLib::canGenerate($this, DocumentLib::OPENING));

	}


	public function acceptGenerateClose(): bool {

		return ($this['openDate'] !== NULL and $this['closeDate'] !== NULL and DocumentLib::canGenerate($this, DocumentLib::CLOSING));

	}


	/**
	 * L'écran de clôture projette les montants au dernier jour tant que l'exercice n'est pas
	 * terminé. Ce sont des chiffres provisoires, qui bougeront encore.
	 */
	public function isClosingSimulation(): bool {

		return ($this['endDate'] >= \Clock::date());

	}

	/**
	 * Le jour où se lit un solde de l'exercice : aujourd'hui tant qu'il court, son dernier jour
	 * ensuite. Le bilan et l'écran de clôture datent ainsi le même solde du même jour.
	 */
	public function getBalanceDate(): string {

		return min($this['endDate'], \Clock::date());

	}

	/**
	 * Déclarer un point vérifié n'a de sens que sur des chiffres arrêtés : sur une simulation, la
	 * coche porterait sur une projection et se périmerait au premier achat suivant.
	 *
	 * Au réel, volontairement moins strict qu'acceptClose(), qui y exige en plus une balance équilibrée
	 * et un bilan d'ouverture : c'est justement pendant qu'on corrige ces points-là qu'on a besoin de
	 * cocher ce qui est déjà fait.
	 */
	public function acceptCheck(): bool {

		return (
			$this->canWrite() and
			// Au livre des recettes, aucun point ne se coche : la clôture n'y demande que de les avoir lus
			$this->isCashReceipts() === FALSE and
			$this->isClosingSimulation() === FALSE
		);

	}

	/**
	 * La revue manuelle se modifie tant que l'exercice n'est pas clos : celle d'un exercice clos est
	 * celle qui a accompagné sa clôture, et se lit sans se réécrire. Une simulation se revoit, la
	 * vérification d'une question ne portant pas de chiffres qui se périmeraient.
	 */
	public function acceptReview(): bool {

		$this->expects(['status']);

		return ($this['status'] === FinancialYear::OPEN);

	}

	/**
	 * La part des dettes à plus d'un an se saisit-elle au bilan de l'exercice ?
	 *
	 * Sur un exercice clos, non : son bilan est celui qui a été arrêté et remis, et une saisie tardive le
	 * ferait diverger de son PDF, de son archive et du comparatif de l'exercice suivant. Sur une simulation
	 * de clôture non plus, comme acceptCheck() : le Total des dettes qui borne la saisie bouge encore. Le
	 * bilan d'une association n'a pas les deux lignes.
	 */
	public function acceptDebtBeyondOneYear(): bool {

		$this->expects(['accountingMode', 'status', 'closeDate', 'endDate', 'plan']);

		return (
			$this->isAccounting() and
			$this->isClosed() === FALSE and
			$this->isClosingSimulation() === FALSE and
			\overview\BalanceSheetModelLib::getModel($this) !== NULL
		);

	}

	public function assertDebtBeyondOneYear(): bool {

		return $this->acceptDebtBeyondOneYear() and $this->canUpdate();

	}

	/**
	 * L'affectation du résultat de l'exercice précédent se saisit-elle encore ?
	 *
	 * Volontairement plus large qu'acceptInventory(), qui exige un exercice terminé : l'assemblée
	 * générale se tient dans les six mois de la clôture précédente, donc en plein milieu de
	 * l'exercice en cours. La fenêtre va de l'ouverture jusqu'au bilan de clôture.
	 */
	public function acceptAllocation(): bool {

		// Le livre des recettes n'a pas de compte de résultat à affecter : son résultat se déclare.
		return ($this->canWrite() and $this->isCashReceipts() === FALSE and $this->acceptResultUpdate());

	}

	/**
	 * L'exercice a-t-il encore un résultat à affecter ?
	 *
	 * L'état seul, sans le droit : une fois le compte de résultat soldé, non — et sans regarder d'où
	 * vient l'affectation. Le produit ne sait défaire que les écritures qu'il a écrites lui-même,
	 * celles dont une ligne d'accountResultAllocation porte le hash : record() laisserait les autres
	 * en place et ajouterait les siennes. Les comptes de destination recevraient le résultat deux
	 * fois et le compte 12 deviendrait débiteur, par un geste que l'écran venait de réclamer.
	 *
	 * Reprendre une affectation déjà passée relève donc du livre journal, où l'écriture se corrige
	 * pour ce qu'elle est.
	 */
	public function acceptAllocationRecord(): bool {

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($this);

		if(round(ResultAllocationLib::getResult($this, $eFinancialYearPrevious), 2) === 0.0) {
			return FALSE;
		}

		return (\journal\OperationLib::getUnallocatedResultValues($this) !== []);

	}

	/** Le droit et l'état réunis, ce que valide l'action d'enregistrement. */
	public function acceptAllocationUpdate(): bool {

		return ($this->acceptAllocation() and $this->acceptAllocationRecord());

	}

	/**
	 * L'inventaire ne se saisit pas sur un exercice qui n'est pas terminé.
	 *
	 * Deux raisons, et la seconde suffirait. Les écritures qu'il produit sont datées du dernier jour
	 * de l'exercice : les écrire avant, c'est enregistrer dans le futur. Et compter physiquement son
	 * stock au mois d'août pour un exercice qui court jusqu'au 31 décembre n'a aucun sens, le stock
	 * qu'on inventorie étant celui du dernier jour.
	 *
	 * Condition identique à acceptCheck() aujourd'hui, mais les deux gestes sont distincts : cocher
	 * un point est une déclaration, saisir un inventaire écrit en comptabilité.
	 */
	public function acceptInventory(): bool {

		// Au livre des recettes, aucune écriture d'inventaire : ni stock, ni variation au résultat.
		return ($this->canWrite() and $this->isCashReceipts() === FALSE and $this->acceptAdd() and $this->isClosingSimulation() === FALSE);

	}

	/**
	 * L'exercice repose-t-il sur un bilan d'ouverture ?
	 *
	 * Sans lui, tout ce qui se lit sur l'exercice part de zéro : les comptes de bilan n'ont pas
	 * reçu le report du passé, et les rapprochements de la clôture — le brut des immobilisations,
	 * leurs amortissements cumulés — annoncent des écarts qui ne sont que l'absence de ce report.
	 *
	 * Un premier exercice n'a rien à reporter et passe donc sans ouverture.
	 *
	 * Volontairement isolée d'acceptClose() : celle-ci exige en plus un exercice terminé et une
	 * balance équilibrée, deux conditions qui n'ont pas à fermer l'écran. On y vient justement pour
	 * voir ce qu'il reste à corriger, et pendant l'exercice pour simuler.
	 */
	public function acceptCloseView(): bool {

		if($this->isCashReceipts()) {
			return FALSE;
		}

		return (
			$this->hasOpeningBalance() or // On a fait l'ouverture
			FinancialYearLib::getPreviousFinancialYear($this)->empty() // Ou il n'y a pas d'exercice précédent
		);

	}

	public function acceptClose(): bool {

		if(
			$this->acceptClosingStructure() === FALSE or
			$this['closeDate'] !== NULL or
			$this['status'] !== FinancialYear::OPEN or
			// Le dernier jour n'est pas révolu : les archives que la clôture produit en laisseraient une partie dehors
			$this->isClosingSimulation()
		) {
			return FALSE;
		}

		// Au livre des recettes, ni balance ni bilan d'ouverture : seul l'ordre des exercices compte,
		// un livre-journal ne devenant définitif qu'avec tous les exercices qui le lisent.
		if($this->isCashReceipts()) {
			return FinancialYearLib::getPreviousNotClosed($this)->empty();
		}

		if(FinancialYearLib::isBalanced($this) === FALSE) {
			return FALSE;
		}

		return $this->acceptCloseView();

	}

	/** L'écran de clôture au livre des recettes, qui n'est pas celui du réel : pas de revue ni de bilan. */
	public function acceptCloseCashReceipts(): bool {

		return ($this->isCashReceipts() and $this->isClosed() === FALSE);

	}

	/** L'écran de clôture, celui du mode de l'exercice. */
	public function acceptCloseScreen(): bool {

		return $this->isCashReceipts() ? $this->acceptCloseCashReceipts() : $this->acceptCloseView();

	}

	public function acceptReClose(): bool {

		return (
			$this->acceptClosingStructure() and
			$this['closeDate'] !== NULL and
			$this['status'] === FinancialYear::OPEN
		);

	}

	/**
	 * Une structure de test essaie le module de gestion sans clore d'exercice (décidé le 2026-11-21) : la clôture
	 * fige les écritures et produit les archives légales d'une comptabilité qui n'est celle de personne. Lue par
	 * acceptClose() et acceptReClose(), qui gardent les boutons, l'écran au livre et les gestes, et par l'écran de
	 * clôture au réel, qui dit pourquoi le bouton manque.
	 */
	public function acceptClosingStructure(): bool {

		return (\structure\Structure::getConnected()->producerType() !== \structure\Structure::TEST);

	}

	public function acceptReOpen(): bool {

		return ($this->isClosed() and $this->isNextClosed() === FALSE and $this->getReOpenLock() === NULL);

	}

	/**
	 * La réouverture garde la date de clôture (FinancialYearLib::reopen()) : un exercice suivant clôturé une
	 * fois l'est pour toujours aux yeux de ce refus, même rouvert depuis, et rien ne propose alors de rouvrir.
	 */
	public function isNextClosed(): bool {

		$eFinancialYearNext = FinancialYearLib::getNextFinancialYear($this);

		return ($eFinancialYearNext->notEmpty() and $eFinancialYearNext['closeDate'] !== NULL);

	}

	/** Ce qui refuse pour l'instant de rouvrir l'exercice, que la fiche de la synthèse affiche à la place de « Rouvrir », NULL si rien ne le refuse. */
	public function getReOpenLock(): ?string {

		$eFinancialYearNext = FinancialYearLib::getNextFinancialYear($this);

		if($eFinancialYearNext->notEmpty() and $eFinancialYearNext['openDate'] !== NULL) {
			return FinancialYear::REOPEN_LOCK_NEXT_OPENED;
		}

		if(FinancialYear::model()->whereStatus(FinancialYear::OPEN)->count() >= FinancialYearSetting::MAX_FINANCIAL_YEAR_OPEN) {
			return FinancialYear::REOPEN_LOCK_OPEN_COUNT;
		}

		return NULL;

	}

	public function getIncomeTaxProposed(): ?string {

		$this->expects(['legalCategory']);

		return FinancialYear::INCOME_TAX_BY_LEGAL_CATEGORY[$this['legalCategory']] ?? NULL;

	}

	/**
	 * Le choix de l'impôt, et à défaut celui que propose la catégorie juridique : un exercice au micro
	 * ne porte jamais ce choix, ni un exercice ouvert avant que le champ existe.
	 */
	public function isCorporateTax(): bool {

		$this->expects(['legalCategory', 'incomeTax']);

		return ($this['incomeTax'] ?? $this->getIncomeTaxProposed()) === FinancialYear::IS;

	}

	public function isMicro(): bool {

		$this->expects(['taxSystem']);

		return in_array($this['taxSystem'], [FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE]);

	}

	public function isReelNormal(): bool {

		$this->expects(['taxSystem']);

		return $this['taxSystem'] === FinancialYear::BA_REEL_NORMAL;

	}

	public function isAccrualRequired(): bool {

		$this->expects(['taxSystem']);

		return in_array($this['taxSystem'], FinancialYear::ACCRUAL_REQUIRED, TRUE);

	}

	public function isRealGeneral(): bool {

		$this->expects(['taxSystem']);

		return in_array($this['taxSystem'], FinancialYear::REAL_GENERAL, TRUE);

	}

	// La liasse suit le régime saisi, même faux : il n'est jamais déduit des écritures
	public function acceptTaxReturn(): bool {

		$this->expects(['taxSystem', 'accountingMode']);

		return (
			in_array($this['taxSystem'], [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL, ...FinancialYear::REAL_GENERAL], TRUE) and
			$this->isAccounting() and
			self::isTaxReturnOpen()
		);

	}

	/**
	 * La page de la liasse s'ouvre aussi au micro d'une société à l'impôt sur les sociétés, pour dire que ce régime
	 * n'existe pas à l'IS (D7) plutôt que de répondre en 404. acceptTaxReturn() garde seul ce qui calcule une liasse :
	 * le PDF et la carte de la synthèse.
	 */
	public function acceptTaxReturnScreen(): bool {

		$this->expects(['taxSystem', 'accountingMode', 'legalCategory', 'incomeTax']);

		return (
			$this->acceptTaxReturn() or
			(
				$this->isMicro() and
				$this->isCorporateTax() and
				$this->isAccounting() and
				self::isTaxReturnOpen()
			)
		);

	}

	/**
	 * Le régime fiscal d'un exercice se choisit avant sa première écriture : ce qui est écrit l'a été sous ses règles
	 * (bilan, amortissements, liasse), et rien ne les reprendrait. Seul le passage d'un réel à un autre reste admis
	 * une fois des écritures enregistrées (`taxSystem.operations`), et celui entre réel agricole et réel général s'arrête
	 * à une liasse déposée (`taxSystem.deposited`).
	 */
	public function acceptUpdateTaxSystem(): bool {

		$this->expects(['status', 'closeDate', 'nOperation']);

		return (
			$this->isClosed() === FALSE and
			$this['nOperation'] === 0
		);

	}

	/**
	 * Le passage d'un régime à un autre sur cet exercice (`taxSystem.operations`). Le réel simplifié et le réel normal
	 * évaluent les immobilisations et les stocks de la même façon (CGI, ann. III, art. 38 sexdecies OE) : passer de
	 * l'un à l'autre ne rend rien de faux dans ce qui est écrit, et la liasse en a besoin (`doUpdateReelSimplifie`).
	 *
	 * Un réel agricole et un réel général s'échangent aussi : ce n'est pas un changement de régime, qui ne prend effet
	 * qu'au début d'un exercice (CGI, art. 69), mais la correction d'un régime saisi à tort, qui ne réécrit aucune écriture
	 * (C. com. L123-22) et met ce que le logiciel en déduit d'accord avec le régime de la structure (C. com. L123-14) :
	 * la liasse suit le nouveau régime, et un régime de TVA qu'il n'admet plus retombe à NULL avec sa fréquence et ses
	 * options, pour être confirmé de nouveau (`FinancialYearLib::update()`). Les déclarations de TVA déjà enregistrées
	 * gardent leur formulaire et leur millésime (`DeclarationLib::getCerfaBySystem()`) : la correction n'en réécrit
	 * aucune. Une liasse déposée la ferme (`taxSystem.deposited`).
	 */
	public function acceptTaxSystemChange(?string $taxSystemFrom, ?string $taxSystemTo): bool {

		if($taxSystemFrom === $taxSystemTo) {
			return TRUE;
		}

		$real = [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL, ...FinancialYear::REAL_GENERAL];

		if(in_array($taxSystemFrom, $real, TRUE) and in_array($taxSystemTo, $real, TRUE)) {
			return TRUE;
		}

		return $this->acceptUpdateTaxSystem();

	}

	/**
	 * Au réel normal, la liasse n'est pas produite, et l'utilisateur dit au moment de la liasse quel régime figure sur
	 * sa déclaration aux impôts (lot régime de la liasse fiscale). Un exercice clos ne change plus de régime, et à
	 * l'impôt sur les sociétés il n'y a pas de régime du bénéfice agricole à dire.
	 */
	public function acceptConfirmTaxSystem(): bool {

		$this->expects(['status', 'closeDate', 'taxSystem', 'legalCategory', 'incomeTax']);

		return (
			$this->isClosed() === FALSE and
			$this->isReelNormal() and
			$this->isCorporateTax() === FALSE
		);

	}

	/**
	 * Le dossier de gestion explique une année finie (R1) : un exercice rouvert le perd jusqu'à sa
	 * nouvelle clôture (R3). Le livre des recettes a son dossier allégé (R50), et le plan associatif
	 * n'a pas de modèle de bilan qui donne le total du passif et les capitaux propres
	 * (`BalanceSheetModelLib::getModel()`).
	 */
	public function acceptManagementFile(): bool {

		$this->expects(['status', 'closeDate', 'plan']);

		return (
			$this->isClosed() and
			$this['plan'] !== FinancialYear::ASSOCIATION and
			FinancialYearSetting::isManagementFileActive(\structure\Structure::getConnected())
		);

	}

	/**
	 * La page du seuil du micro-BA du dossier de gestion (R45) : le seuil se mesure sur les sommes encaissées
	 * (BOI-BA-REG-10-20-10 § 1), que donnent le livre des recettes et la comptabilité de trésorerie, pas
	 * les produits constatés à l'engagement.
	 */
	public function acceptMicroBaThreshold(): bool {

		$this->expects(['taxSystem', 'accountingMode', 'accountingType']);

		return (
			$this['taxSystem'] === FinancialYear::MICRO_BA and (
				$this->isCashReceipts() or
				($this->isAccounting() and $this->isAccrualEnabled() === FALSE)
			)
		);

	}

	public function acceptAncillaryResult(): bool {

		$this->expects(['taxSystem', 'legalCategory', 'incomeTax']);

		$isReal = in_array($this['taxSystem'], [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL], TRUE);
		$isCompanyMicro = ($this['taxSystem'] === FinancialYear::MICRO_BA and $this->isCompany());

		return (
			($isReal or $isCompanyMicro) and
			$this->isCorporateTax() === FALSE and
			\account\Account::isAncillaryWritable()
		);

	}

	/**
	 * Seule l'entreprise individuelle choisit de rattacher son activité annexe (BOI-BA-CHAMP-10-40 § 340). Une
	 * société ne répond pas : sous les seuils, refuser le rattachement de recettes commerciales pourrait la faire
	 * relever de l'impôt sur les sociétés, et aucun texte ne le tranche. La réponse se donne dans la liasse, qui se
	 * remplit souvent après la clôture : elle ne demande donc pas que l'exercice soit ouvert. Le droit d'écrire
	 * est celui de la liasse, que la page vérifie.
	 */
	public function acceptUpdateAncillaryAttached(): bool {
		return ($this->isIndividual() and $this->acceptAncillaryResult());
	}

	/**
	 * Le GAEC assujetti choisit, pour chaque exercice ouvert, comment traiter l'autoconsommation de ses
	 * associés (R25 à R27bis). Le choix ne réécrit pas les écritures déjà passées.
	 */
	public function acceptSelfConsumptionVat(): bool {

		return (
			$this->canWrite() and
			$this->isGaec() and
			$this->acceptAccountingWrite() and
			\structure\ConfigurationLib::getConfigurationForDate(\structure\Structure::getConnected(), 'hasVat', $this['endDate']) === TRUE
		);

	}

	public static function isTaxReturnOpen(): bool {
		return self::isTaxReturnOpenForStructure(\structure\Structure::getConnected());
	}

	public static function isTaxReturnOpenForStructure(\structure\Structure $eStructure): bool {

		return (
			FinancialYearSetting::IS_TAX_RETURN_ACTIVE or
			in_array($eStructure['id'], FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA)
		);

	}

	/**
	 * La liste que lit la porte des réels hors bénéfice agricole, copiée de la constante. Un test y pose la structure de
	 * son décor par réflexion, comme `AccountingApiTest::callApi()` pose la méthode de la requête, sans l'écrire dans
	 * la constante.
	 */
	private static array $taxSystemGeneralStructures = FinancialYearSetting::TAX_SYSTEM_GENERAL_STRUCTURE_BETA;

	public static function isTaxSystemGeneralOpen(): bool {
		return self::isTaxSystemGeneralOpenForStructure(\structure\Structure::getConnected());
	}

	public static function isTaxSystemGeneralOpenForStructure(\structure\Structure $eStructure): bool {
		return in_array($eStructure['id'], self::$taxSystemGeneralStructures, TRUE);
	}

	/**
	 * Un réel hors bénéfice agricole se propose aux structures de la liste, et à l'exercice qui porte déjà ce régime,
	 * qui le garde.
	 */
	public function acceptTaxSystemGeneral(string $taxSystem): bool {

		if(self::isTaxSystemGeneralOpen()) {
			return TRUE;
		}

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['taxSystem']);

		return ($this['taxSystem'] === $taxSystem);

	}

	public static function isMicroEntrepriseOpen(): bool {
		return self::isMicroEntrepriseOpenForStructure(\structure\Structure::getConnected());
	}

	public static function isMicroEntrepriseOpenForStructure(\structure\Structure $eStructure): bool {

		return (
			FinancialYearSetting::IS_MICRO_ENTREPRISE_ACTIVE or
			in_array($eStructure['id'], FinancialYearSetting::MICRO_ENTREPRISE_STRUCTURE_BETA, TRUE)
		);

	}

	/**
	 * L'exercice d'une micro-entreprise, derrière sa porte, reçoit le livre-journal, le registre des achats et
	 * la carte de ses seuils. La forme juridique n'est pas lue : une association peut tenir ce régime.
	 */
	public function acceptMicroEntreprise(): bool {

		$this->expects(['taxSystem']);

		return (
			$this['taxSystem'] === FinancialYear::MICRO_ENTREPRISE and
			self::isMicroEntrepriseOpen()
		);

	}

	/**
	 * Régimes de TVA ouverts à un régime fiscal, et fréquences ouvertes à un régime de TVA.
	 *
	 * Source unique de la matrice : build() la fait respecter, le describer grise ce qu'elle exclut
	 * et le formulaire la pose en JSON pour que le JS cache les mêmes options. Trois copies de la
	 * même règle divergeraient, et c'est le serveur qui aurait raison sans que l'écran le dise.
	 *
	 * L'exploitant agricole assujetti relève du régime simplifié agricole (CGI, art. 298 bis), quel
	 * que soit son plan comptable, et peut déposer des CA3 trimestrielles ou mensuelles sur option
	 * (art. 1693 bis, BOI-TVA-SECT-80-30-60-20 § 110 et § 120). Hors agriculture, le réel simplifié
	 * est annuel et le réel normal ne l'est jamais.
	 */
	public static function getVatSystems(?string $taxSystem): array {

		return match($taxSystem) {
			FinancialYear::MICRO_BA, FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL => [FinancialYear::SIMPLIFIE_AGRICOLE],
			FinancialYear::MICRO_ENTREPRISE, FinancialYear::REEL_SIMPLIFIE_GENERAL, FinancialYear::REEL_NORMAL_GENERAL => [FinancialYear::REEL_SIMPLIFIE, FinancialYear::REEL_NORMAL],
			default => [],
		};

	}

	public static function getVatFrequencies(?string $vatSystem): array {

		return match($vatSystem) {
			FinancialYear::SIMPLIFIE_AGRICOLE => [FinancialYear::MONTHLY, FinancialYear::QUARTERLY, FinancialYear::ANNUALLY],
			FinancialYear::REEL_SIMPLIFIE => [FinancialYear::ANNUALLY],
			FinancialYear::REEL_NORMAL => [FinancialYear::MONTHLY, FinancialYear::QUARTERLY],
			default => [],
		};

	}

	/**
	 * Le régime simplifié est-il encore ouvert à un exercice qui s'ouvre à cette date ?
	 *
	 * Lu par build() pour refuser, et par le describer pour dire la raison sous l'option grisée.
	 */
	public static function acceptsSimplifiedVat(string $startDate): bool {

		return ($startDate <= \vat\VatSetting::SIMPLIFIED_END);

	}

	/**
	 * Régime de TVA à proposer à un exercice qui n'en a pas, d'après son régime fiscal et la
	 * fréquence déjà connue. Dérivé de la matrice ci-dessus, jamais réécrit à côté d'elle.
	 *
	 * Un régime fiscal qui n'ouvre qu'un régime de TVA le donne sans rien demander ; quand il en
	 * ouvre deux, c'est la fréquence qui tranche, le réel simplifié étant le seul régime annuel.
	 *
	 * Même règle que la reprise des exercices existants (do100, retirée depuis au plancher de MigrateLib), à une exception près :
	 * la reprise laisse à NULL l'exercice ouvert après la fin du régime simplifié, quand la
	 * proposition, elle, bascule au réel normal — celle-ci est devant quelqu'un qui peut la corriger.
	 */
	public static function getVatSystemProposed(?string $taxSystem, ?string $vatFrequency): ?string {

		$vatSystems = self::getVatSystems($taxSystem);

		if($vatSystems === []) {
			return NULL;
		}

		foreach($vatSystems as $vatSystem) {
			if(in_array($vatFrequency, self::getVatFrequencies($vatSystem), TRUE)) {
				return $vatSystem;
			}
		}

		return first($vatSystems);

	}

	/**
	 * Le régime de TVA de l'exercice, ou, tant qu'il n'est pas déclaré, celui que son régime fiscal propose pour
	 * la fréquence donnée (`getVatSystemProposed()`) : un bénéfice agricole n'ouvre que le simplifié agricole, et
	 * le lire comme le régime général poserait les mentions de celui-ci sur des ventes qu'elles ne touchent pas
	 * (décidé le 2026-11-05). La fréquence est celle de l'exercice pour lire son régime, celle qu'on éprouve
	 * pour juger un réglage candidat.
	 *
	 * NULL quand le régime fiscal ne propose aucun régime de TVA.
	 */
	public function getVatSystemOrProposed(?string $vatFrequency): ?string {

		$this->expects(['vatSystem', 'taxSystem']);

		return $this['vatSystem'] ?? self::getVatSystemProposed($this['taxSystem'], $vatFrequency);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('allocationDate')
			/**
			 * La date du procès-verbal reste dans les bornes de l'exercice.
			 *
			 * Rien d'autre ne le garantissait : l'écriture est rattachée à cet exercice-ci, et une
			 * date hors de ses bornes y écrirait une opération que ni le livre journal ni la balance
			 * ne situeraient correctement.
			 */
			->addAfterCheck('range', function(?string $allocationDate): bool {

				if($allocationDate === NULL) {
					return TRUE;
				}

				return ($allocationDate >= $this['startDate'] and $allocationDate <= $this['endDate']);

			});

		$l->property('debtBeyondOneYear')
			->addAfterCheck('limit', function(?float $debtBeyondOneYear): bool {

				if($debtBeyondOneYear === NULL) {
					return TRUE;
				}

				$debtLimit = \overview\BalanceSheetModelLib::getDebtLimit($this);

				if(\overview\BalanceSheetModelLib::isDebtBeyondOverLimit($debtBeyondOneYear, $debtLimit) === FALSE) {
					return TRUE;
				}

				$this['debtLimit'] = $debtLimit;

				return FALSE;

			});

		$l->property('startDate')
			->addAfterCheck('overlap', function(string $date): bool {

				if(($this['nOperation'] ?? 0) > 0) {
					return TRUE;
				}

				if(mb_strlen($date) !== 10 or \util\DateLib::isValid($date) === FALSE) {
					return FALSE;
				}

				// Si on est en création de module de compta (= la BD n'existe pas encore)
				$eStructure = \structure\Structure::getConnected();
				$hasAccounting = $eStructure->conf(\structure\Feature::class)['hasAccounting'] ?? TRUE;
				if($hasAccounting === FALSE) {
					return mb_strlen($date) > 0 and \util\DateLib::isValid($date);
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getByDate($date, $this['id'] ?? NULL);

				return $eFinancialYear->exists() === FALSE and \util\DateLib::isValid($date);

			})
			->addAfterCheck('date', function(string $date): bool {

				return str_ends_with($date, '-01');

			})
			->addAfterCheck('loseOperations', function(string $date, \PropertyList $l): bool {

				if(($this['nOperation'] ?? 0) > 0) {
					return TRUE;
				}

				if($l->for === 'update') {
					return \journal\OperationLib::countByOldDatesButNotNewDate($this, $date, $this['endDate']) === 0;
				}

				return TRUE;
			})
			// Les exercices se suivent sans trou : le précédent finit la veille de celui-ci, et
			// getPreviousFinancialYear() le retrouve par cette contiguïté. Décaler le début d'un
			// exercice qui a un précédent ouvrirait un trou ou un chevauchement avec lui.
			->addAfterCheck('previous', function(string $date, \PropertyList $l): bool {

				if($l->for !== 'update' or $date === $this['eOld']['startDate']) {
					return TRUE;
				}

				return \financialYear\FinancialYearLib::getPreviousFinancialYear($this['eOld'])->empty();

			})
			// Pendant de vatSystem.abolished, que le décalage du début peut contourner : en création,
			// le régime de TVA n'est choisi qu'ensuite et se contrôle à ce moment-là.
			->addAfterCheck('vatAbolished', function(string $date, \PropertyList $l): bool {

				if($l->for !== 'update' or $this['vatSystem'] !== FinancialYear::REEL_SIMPLIFIE) {
					return TRUE;
				}

				return FinancialYear::acceptsSimplifiedVat($date);

			});

		$l->property('endDate')
			->addAfterCheck('overlap', function(string $date): bool {

				if(($this['nOperation'] ?? 0) > 0) {
					return TRUE;
				}

				if(mb_strlen($date) !== 10 or \util\DateLib::isValid($date) === FALSE) {
					return FALSE;
				}

				$eStructure = \structure\Structure::getConnected();
				$hasAccounting = $eStructure->conf(\structure\Feature::class)['hasAccounting'] ?? TRUE;
				if($hasAccounting === FALSE) {
					return mb_strlen($date) > 0 and \util\DateLib::isValid($date);
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getByDate($date, $this['id'] ?? NULL);

				return $eFinancialYear->exists() === FALSE and \util\DateLib::isValid($date);

			})
			// Chaque borne prise seule peut tomber hors de tout exercice alors que la période en
			// englobe un entier : overlap ne le voit pas.
			->addAfterCheck('cover', function(string $date, \PropertyList $l): bool {

				if($l->isBuilt('startDate') === FALSE or $this['startDate'] >= $date) {
					return TRUE;
				}

				return \financialYear\FinancialYearLib::getByPeriod($this['startDate'], $date, $this['id'] ?? NULL)->empty();

			})
			->addAfterCheck('date', function(string $date): bool {

				return date('Y-m-t', strtotime($date)) === $date;

			})
			// Pendant de startDate.previous : le suivant commence le lendemain de la fin de celui-ci.
			->addAfterCheck('next', function(string $date, \PropertyList $l): bool {

				if($l->for !== 'update' or $date === $this['eOld']['endDate']) {
					return TRUE;
				}

				return \financialYear\FinancialYearLib::getNextFinancialYear($this['eOld'])->empty();

			})
			->addAfterCheck('loseOperations', function(string $date, \PropertyList $l): bool {

				if(($this['nOperation'] ?? 0) > 0) {
					return TRUE;
				}

				if($l->for === 'update') {
					return \journal\OperationLib::countByOldDatesButNotNewDate($this, $this['startDate'], $date) === 0;
				}

				return TRUE;

			})
			->addAfterCheck('after', function(?string $endDate, \PropertyList $l): bool {

				if(($this['nOperation'] ?? 0) > 0) {
					return TRUE;
				}

				if($l->isBuilt('startDate') === FALSE) {
					return TRUE;
				}

				return ($this['startDate'] < $endDate);

			})
			->addAfterCheck('intervalMin', function(?string $endDate, \PropertyList $l): bool {

				if(($this['nOperation'] ?? 0) > 0) {
					return TRUE;
				}

				if($l->isBuilt('startDate') === FALSE or $this['startDate'] >= $endDate) {
					return TRUE;
				}

				$intervalInMonths = round(\util\DateLib::interval($endDate, $this['startDate']) / 60 / 60 / 24 / 30);
				return ($intervalInMonths > 0);

			})
			->addAfterCheck('intervalMax', function(?string $endDate, \PropertyList $l): bool {

				if(($this['nOperation'] ?? 0) > 0) {
					return TRUE;
				}

				if($l->isBuilt('startDate') === FALSE or $this['startDate'] >= $endDate) {
					return TRUE;
				}

				$intervalInMonths = round(\util\DateLib::interval($endDate, $this['startDate']) / 60 / 60 / 24 / 30);
				return ($intervalInMonths <= 24);

			});

		$l->property('associates')
			->addAfterCheck('gaec', function(?int $associates, \PropertyList $l): bool {

				if(self::hasNoLegalCategory($l, $this) or $this->isGaec() === FALSE) {
					return TRUE;
				}

				return (is_int($associates) and $associates > 0);

			});

		$l->property('gaecFormat')
			->addAfterCheck('gaec', function(?string &$gaecFormat, \PropertyList $l): bool {

				if(self::hasNoLegalCategory($l, $this) or $this->isGaec() === FALSE) {
					return TRUE;
				}

				return $gaecFormat !== NULL;

			});

		$l->property('taxSystem')
			// À la création, la proposition du régime ne coche rien (`FinancialYearLib::proposeTaxSystem()`) : le choix
			// se fait toujours par un geste
			->required(fn(\PropertyList $l): bool => ($this->exists() === FALSE))
			// Hors de la liste, un réel hors bénéfice agricole n'existe pas, API comprise (`acceptTaxSystemGeneral()`)
			->addAfterCheck('general', function(?string $taxSystem): bool {
				return (in_array($taxSystem, FinancialYear::REAL_GENERAL, TRUE) === FALSE or $this->acceptTaxSystemGeneral($taxSystem));
			})
			// accountingMode.check force déjà le plan comptable quand le régime cesse d'être micro,
			// mais il ne tourne pas sur un exercice qui porte des écritures : getPropertiesUpdate()
			// n'y construit plus accountingMode, et un callback sur une propriété non construite ne
			// s'exécute pas. Le régime restait donc librement modifiable, et un livre des recettes
			// pouvait passer au réel sans que sa tenue suive. Le contrôle vit ici, sur une propriété
			// toujours construite. Quand la tenue se construit dans le même envoi, elle n'est pas encore
			// lue ici (taxSystem passe avant) et accountingMode.micro la fera suivre le régime.
			->addAfterCheck('cashReceipts', function(?string &$taxSystem, \PropertyList $l): bool {

				if($this->exists() === FALSE or $this->isCashReceipts() === FALSE or $l->hasProperty('accountingMode')) {
					return TRUE;
				}

				return in_array($taxSystem, [FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE], TRUE);

			})
			// `$this['taxSystem']` est encore le régime enregistré, `set` passant après cette étape
			->addAfterCheck('operations', fn(?string $taxSystem): bool => (
				$this->exists() === FALSE or
				$this->acceptTaxSystemChange($this['taxSystem'], $taxSystem)
			))
			// La correction entre un réel agricole et un réel général (`acceptTaxSystemChange()`) ne remplace pas la
			// rectificative d'une liasse déjà déposée sous l'autre régime : celle-ci se remet d'abord au brouillon
			->addAfterCheck('deposited', function(?string $taxSystem): bool {

				$real = [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL];

				if(
					$this->exists() === FALSE or
					(
						(in_array($this['taxSystem'], $real, TRUE) and in_array($taxSystem, FinancialYear::REAL_GENERAL, TRUE)) or
						(in_array($this['taxSystem'], FinancialYear::REAL_GENERAL, TRUE) and in_array($taxSystem, $real, TRUE))
					) === FALSE
				) {
					return TRUE;
				}

				return \taxReturn\DepositLib::getCurrent($this)->empty();

			})
			// Un envoi qui change le régime sans renvoyer l'impôt laisserait celui de l'ancien régime : un micro ne
			// porte pas d'impôt (`incomeTax.micro`), un réel venu du micro en demande un (`incomeTax.required`). Un
			// passage d'un réel agricole à l'autre garde le sien, même vide (`doUpdateReelSimplifie` ne construit que le régime) ;
			// vers un réel général, un impôt vide est refusé (`incomeTax.general`).
			->addAfterCheck('incomeTax', function(?string $taxSystem, \PropertyList $l): bool {

				// Un réel général ne reste jamais sans impôt, création comprise : c'est l'impôt seul qui lui donne une
				// liasse (`TaxReturnLib::getForm()`), et aucun exercice n'en porte avant lui. Un envoi qui porte l'impôt
				// passe par `incomeTax.required`.
				if(
					in_array($taxSystem, FinancialYear::REAL_GENERAL, TRUE) and
					$l->hasProperty('incomeTax') === FALSE and
					($this->exists() === FALSE or $this['incomeTax'] === NULL)
				) {
					throw new \FailException('financialYear\FinancialYear::incomeTax.general');
				}

				// Seul un changement se juge : un envoi qui renvoie le régime en place ne touche pas à l'impôt
				if($this->exists() === FALSE or $l->hasProperty('incomeTax') or $taxSystem === $this['taxSystem']) {
					return TRUE;
				}

				$isMicro = in_array($taxSystem, [FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE], TRUE);

				if($isMicro and $this['incomeTax'] !== NULL) {
					throw new \FailException('financialYear\FinancialYear::incomeTax.micro');
				}

				// L'accueil comptable ne demande pas l'impôt, ni à la création (`getPropertiesCreate()`) ni quand il
				// change la tenue : un réel sans impôt y reste admis, le panneau de l'exercice le propose ensuite
				// (`proposeIncomeTax()`), comme pour tout exercice créé par l'accueil.
				if($isMicro === FALSE and $this->isMicro() and $this['incomeTax'] === NULL and $l->origin !== 'onboarding') {
					throw new \FailException('financialYear\FinancialYear::incomeTax.required');
				}

				return TRUE;

			})
			// Le réel normal impose l'engagement (`accountingType.reelNormal`) : sans le type dans l'envoi, ou quand
			// les écritures le figent, celui qui est enregistré doit déjà l'être. Figé, le type ne se choisit plus
			// dans l'exercice, et le refus le dit plutôt que de demander un choix que l'écran ne donne pas.
			->addAfterCheck('accrual', function(?string $taxSystem, \PropertyList $l): bool {

				if(
					$this->exists() === FALSE or
					$l->hasProperty('accountingType') or
					in_array($taxSystem, FinancialYear::ACCRUAL_REQUIRED, TRUE) === FALSE or
					$taxSystem === $this['taxSystem'] or
					$this['accountingType'] === FinancialYear::ACCRUAL
				) {
					return TRUE;
				}

				if(($this['nOperation'] ?? \journal\OperationLib::countByFinancialYear($this)) > 0) {
					throw new \FailException('financialYear\FinancialYear::taxSystem.accrualFrozen');
				}

				return FALSE;

			});

		// Un régime refusé dans le même envoi n'est pas posé : son refus suffit, l'impôt qui en dépend ne se juge pas
		$l->property('incomeTax')
			->addAfterCheck('micro', function(?string $incomeTax, \PropertyList $l): bool {
				return ($l->isInvalid('taxSystem') or $this->isMicro() === FALSE or $incomeTax === NULL);
			})
			->addAfterCheck('required', function(?string $incomeTax, \PropertyList $l): bool {
				return ($l->isInvalid('taxSystem') or $this->isMicro() or $incomeTax !== NULL);
			});

		// La colonne est nullable pour qui n'a pas encore répondu, une réponse ne l'est jamais
		$l->property('ancillaryAttached')->required();

		// Comme l'activité annexe : NULL tant que le GAEC n'a pas choisi, jamais une fois qu'il répond
		$l->property('selfConsumptionVat')->required();

		$l->property('accountingMode')
			->addAfterCast('micro', function(?string &$accountingMode, \PropertyList $l): bool {

				// Sans le régime dans l'envoi, c'est le régime enregistré qui décide, et un livre des recettes demandé
				// sur un réel se refuse plutôt que de devenir en silence une comptabilité complète
				if($l->hasProperty('taxSystem') === FALSE) {
					return (
						$this->exists() === FALSE or
						$this->isMicro() or
						$accountingMode !== FinancialYear::CASH_RECEIPTS or
						$accountingMode === $this['accountingMode']
					);
				}

				if($l->isBuilt('taxSystem') === FALSE) {
					return TRUE;
				}

				if($this->isMicro() === FALSE) {
					$accountingMode = FinancialYear::ACCOUNTING;
				}

				return $accountingMode != NULL;

			})
			// Le livre des recettes se tient en trésorerie (`accountingType.cashReceipts`) : sans le type dans l'envoi,
			// celui qui est enregistré doit déjà l'être
			->addAfterCheck('accountingType', function(?string $accountingMode, \PropertyList $l): bool {

				return (
					$this->exists() === FALSE or
					$l->hasProperty('accountingType') or
					$accountingMode !== FinancialYear::CASH_RECEIPTS or
					$accountingMode === $this['accountingMode'] or
					$this['accountingType'] === FinancialYear::CASH
				);

			})
			->addAfterCheck('civilYear', function(?string $accountingMode, \PropertyList $l): bool {

				if($accountingMode !== FinancialYear::CASH_RECEIPTS) {
					return TRUE;
				}

				if($l->hasProperty('startDate')) {

					if($l->isBuilt(['startDate', 'endDate']) === FALSE or $this->isWithinCivilYear()) {
						return TRUE;
					}

					// Les dates se construisent avant la tenue : seule cette étape connaît les deux, mais c'est
					// la date de fin que l'utilisateur corrige, d'où le nom du fail qui en porte le champ.
					throw new \FailException('financialYear\FinancialYear::endDate.civilYear');

				}

				// `set` passe après cette étape : $this porte encore la tenue enregistrée, et seul un
				// passage au livre des recettes se contrôle sur les dates enregistrées.
				if($this->exists() === FALSE or $this['accountingMode'] === FinancialYear::CASH_RECEIPTS) {
					return TRUE;
				}

				if($this->isWithinCivilYear()) {
					return TRUE;
				}

				if(FinancialYearLib::getDatesLock($this) !== NULL) {
					throw new \FailException('financialYear\FinancialYear::accountingMode.civilYearLocked');
				}

				return FALSE;

			});

		// Le réel normal impose l'engagement (`ACCRUAL_REQUIRED`) ; le réel simplifié admet la trésorerie, sous le nom
		// de comptabilité super-simplifiée (CGI art. 74, BOI-BA-DECLA-30 § 40 ; hors agriculture,
		// CGI art. 302 septies A ter A), et le choix y reste donc ouvert comme au micro. Hors agriculture, une société commerçante contrôlée
		// par une société qui consolide n'y a pas droit (C. com. L123-25, al. 3) : le logiciel ne connaît pas ce contrôle,
		// et le choix reste à la structure, qui le déclare (décidé le 2026-12-06).
		$l->property('accountingType')
			->addAfterCast('reelNormal', function(?string &$accountingType, \PropertyList $l): bool {

				// Hors de l'envoi, le régime enregistré décide
				$isTaxSystemKnown = ($l->isBuilt('taxSystem') or ($this->exists() and $l->hasProperty('taxSystem') === FALSE));

				if($isTaxSystemKnown and $this->isAccrualRequired()) {
					$accountingType = FinancialYear::ACCRUAL;
				}

				return TRUE;

			})
			->addAfterCast('cashReceipts', function(?string &$accountingType, \PropertyList $l): bool {

				$l->skipIfInvalid('accountingMode');

				// Hors de l'envoi, la tenue enregistrée décide
				$isAccountingModeKnown = ($l->isBuilt('accountingMode') or ($this->exists() and $l->hasProperty('accountingMode') === FALSE));

				if($isAccountingModeKnown and $this['accountingMode'] === FinancialYear::CASH_RECEIPTS) {
					$accountingType = FinancialYear::CASH;
				}

				return TRUE;

			});

		// vatSystem et vatFrequency ne sont ni dans getPropertiesCreate() ni dans
		// getPropertiesUpdate(), et ces étapes tournent quand même : doUpdateProperties() construit sa
		// propre liste (framework/core/Module.php:5513). Même montage que
		// structureConfiguration.vatFrequency, contrôlée par Configuration.e.php:233 depuis
		// configuration.p.php:211 sans figurer dans ConfigurationLib::getPropertiesUpdate().
		$l->property('vatSystem')
			// NULL est refusé ici plutôt que par une étape « required » distincte : la matrice ne
			// contient jamais NULL, et un régime absent est aussi peu recevable qu'un régime interdit.
			->addAfterCheck('allowed', function(?string $vatSystem): bool {

				$this->expects(['taxSystem']);

				return in_array($vatSystem, FinancialYear::getVatSystems($this['taxSystem']), TRUE);

			})
			->addAfterCheck('abolished', function(?string $vatSystem): bool {

				if($vatSystem !== FinancialYear::REEL_SIMPLIFIE) {
					return TRUE;
				}

				$this->expects(['startDate']);

				return FinancialYear::acceptsSimplifiedVat($this['startDate']);

			});

		$l->property('vatFrequency')
			->addAfterCheck('allowed', function(?string $vatFrequency, \PropertyList $l): bool {

				if($l->isBuilt('vatSystem') === FALSE) {
					return TRUE;
				}

				return in_array($vatFrequency, FinancialYear::getVatFrequencies($this['vatSystem']), TRUE);

			})
			->addAfterCheck('covered', function(?string $vatFrequency): bool {

				$this->expects(['vatFrequenciesUncut']);

				return in_array($vatFrequency, $this['vatFrequenciesUncut'], TRUE);

			})
			->addAfterCheck('reopened', function(?string $vatFrequency): bool {

				$this->expects(['vatFrequencyLocked']);

				return ($this['vatFrequencyLocked'] === NULL or $vatFrequency === $this['vatFrequencyLocked']);

			});

		// L'option n'a de sens qu'avec une annuelle au simplifié agricole sur un exercice qui ne tient pas
		// dans une année civile. Ailleurs elle est effacée : choisir le trimestriel ou le mensuel y renonce
		// (§ 190), et le formulaire ne poste pas un champ qu'il cache.
		$l->property('vatOptionFinancialYear')
			->addAfterCast('scope', function(?bool &$vatOptionFinancialYear, \PropertyList $l): bool {

				if($l->isBuilt('vatSystem') === FALSE or $l->isBuilt('vatFrequency') === FALSE) {
					return TRUE;
				}

				if($this->isVatOptionFinancialYearAsked() === FALSE) {
					$vatOptionFinancialYear = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('required', function(?bool $vatOptionFinancialYear, \PropertyList $l): bool {

				if($l->isBuilt('vatSystem') === FALSE or $l->isBuilt('vatFrequency') === FALSE) {
					return TRUE;
				}

				return ($this->isVatOptionFinancialYearAsked() === FALSE or $vatOptionFinancialYear !== NULL);

			})
			->addAfterCheck('covered', function(?bool $vatOptionFinancialYear): bool {

				if($vatOptionFinancialYear === NULL) {
					return TRUE;
				}

				$this->expects(['vatOptionsFinancialYearUncut']);

				return in_array($vatOptionFinancialYear, $this['vatOptionsFinancialYearUncut'], TRUE);

			})
			->addAfterCheck('quarter', function(?bool $vatOptionFinancialYear): bool {

				if($vatOptionFinancialYear !== TRUE) {
					return TRUE;
				}

				return $this->isVatOptionFinancialYearPossibleAfterPrevious();

			});

		// La date n'a de sens qu'avec l'option mensuelle au simplifié agricole. Ailleurs elle est effacée
		// plutôt que refusée : le formulaire ne poste pas un champ qu'il cache, et un refus bloquerait le
		// passage du mensuel au trimestriel à cause d'une date que personne ne voit plus.
		$l->property('vatOptionDate')
			->addAfterCast('scope', function(?string &$vatOptionDate, \PropertyList $l): bool {

				if($l->isBuilt('vatSystem') === FALSE or $l->isBuilt('vatFrequency') === FALSE) {
					return TRUE;
				}

				if($this['vatSystem'] !== FinancialYear::SIMPLIFIE_AGRICOLE or $this['vatFrequency'] !== FinancialYear::MONTHLY) {
					$vatOptionDate = NULL;
				}

				return TRUE;

			})
			// La récapitulative appartient à l'année civile de l'option : un exercice qui ne gouverne aucune
			// année n'en porte pas, c'est celui qui la gouverne qui la reçoit
			->addAfterCheck('governed', function(?string $vatOptionDate): bool {

				$this->expects(['vatOptionDateWindows']);

				return ($vatOptionDate === NULL or $this['vatOptionDateWindows'] !== []);

			})
			->addAfterCheck('early', function(?string $vatOptionDate): bool {

				return ($vatOptionDate === NULL or $vatOptionDate >= $this->getVatOptionDateRange($vatOptionDate)[0]);

			})
			// Un exercice court peut clore avant le 5 mai : la récapitulative ne peut pas finir après lui
			->addAfterCheck('ended', function(?string $vatOptionDate): bool {

				$this->expects(['endDate']);

				return ($vatOptionDate === NULL or $vatOptionDate <= $this['endDate']);

			})
			// Notifiée à partir du 5 mai, l'option vaut pour l'année suivante (§ 130)
			->addAfterCheck('late', function(?string $vatOptionDate): bool {

				return ($vatOptionDate === NULL or $vatOptionDate <= $this->getVatOptionDateRange($vatOptionDate)[1]);

			});

	}

}
?>
