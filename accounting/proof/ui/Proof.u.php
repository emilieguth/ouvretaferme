<?php
namespace proof;

/**
 * La page Justificatifs et le panneau de dépôt (planche 3, direction DB, validée le
 * 2026-10-04).
 */
class ProofUi {

	/**
	 * Ce que le champ propose à la sélection. Le serveur reconnaît le type sur le fichier lui-même
	 * (`FileLib::detectType()`) : cette liste ne protège rien, elle évite seulement de choisir
	 * un fichier qui sera refusé.
	 */
	const ACCEPT = 'application/pdf,image/jpeg,image/png,image/heic,image/heif,.heic,.heif';

	/**
	 * Les critères d'une proposition, dans l'ordre des colonnes du rapprochement bancaire.
	 */
	const SUGGESTION_REASONS = [\preaccounting\Suggestion::DATE, \preaccounting\Suggestion::THIRD_PARTY, \preaccounting\Suggestion::REFERENCE, \preaccounting\Suggestion::AMOUNT, \preaccounting\Suggestion::PAYMENT_METHOD];

	public function __construct() {

		\Asset::css('proof', 'proof.css');
		\Asset::js('main', 'listPress.js');
		\Asset::js('proof', 'proof.js');

	}

	/**
	 * Une action sur un justificatif, servie à qui voit la comptabilité par la page de la comptabilité,
	 * et au déposant qui ne la voit pas par « Mes justificatifs », bornée à ses propres dépôts (DM-2).
	 */
	protected static function urlAction(string $action): string {
		return \structure\StructureUi::urlConnected(new Proof()->canRead() ? '/proof/proof:'.$action : '/proof/mine:'.$action);
	}

	/**
	 * Le fichier, affiché dans le navigateur. Il se sert par une page qui contrôle le droit de voir
	 * le justificatif, jamais par une adresse publique (R-30).
	 */
	public static function urlContent(Proof $eProof): string {
		return self::urlAction('content').'&id='.$eProof['id'];
	}

	public static function urlDownload(Proof $eProof): string {
		return self::urlAction('download').'&id='.$eProof['id'];
	}

	public static function urlFileContent(File $eFile): string {
		return self::urlAction('contentFile').'&id='.$eFile['id'];
	}

	public static function urlFileDownload(File $eFile): string {
		return self::urlAction('downloadFile').'&id='.$eFile['id'];
	}

	public static function urlMine(\structure\Structure $eStructure = new \structure\Structure()): string {
		return \structure\StructureUi::urlBase($eStructure).'/mes-justificatifs';
	}

	public static function urlMineProof(Proof $eProof, \structure\Structure $eStructure = new \structure\Structure()): string {
		return \structure\StructureUi::urlConnected('/proof/mine', $eStructure).'&id='.$eProof['id'];
	}

	public static function urlZip(\financialYear\FinancialYear $eFinancialYear): string {
		return \structure\StructureUi::urlProofs().':zip?financialYear='.$eFinancialYear['id'];
	}

	/** Le panneau « Corriger le justificatif », qui se referme sur l'écran que nomme `$origin`. */
	public static function urlComplete(Proof $eProof, string $origin): string {
		return \structure\StructureUi::urlConnected('/proof/proof:complete').'&id='.$eProof['id'].'&origin='.$origin;
	}

	/**
	 * « Mes justificatifs » sous Bureau, pour le membre qui dépose sans voir la comptabilité : celui qui
	 * la voit dépose depuis la page des justificatifs, où celle-ci le renvoie.
	 */
	public static function getPilotageEntry(\structure\Structure $eStructure, ?string $homeNav): string {

		if(
			$eStructure->hasAccounting() === FALSE or
			$eStructure->acceptProof() === FALSE or
			$eStructure->canDepositProof() === FALSE or
			$eStructure->canProof()
		) {
			return '';
		}

		$h = '<div class="structure-tab-wrapper" id="structure-pilotage-proof">';
			$h .= '<a href="'.self::urlMine($eStructure).'" class="structure-tab '.($homeNav === 'proof' ? 'selected' : '').'" data-home-nav="proof">';
				$h .= '<span class="structure-tab-icon">'.\Asset::icon('paperclip').'</span>';
				$h .= '<span class="structure-tab-label">'.s("Mes justificatifs").'</span>';
			$h .= '</a>';
		$h .= '</div>';

		return $h;

	}

	public function getFileName(File $eFile): string {

		$eFile->expects(['position', 'type', 'proof' => ['fileName', 'type', 'files']]);

		if($eFile['proof']['files'] === 1) {
			return $eFile['proof']->getDownloadName();
		}

		return $eFile['proof']->getBaseName().' '.s("page {value}", $eFile['position']).'.'.$eFile->getExtension();

	}

	/**
	 * Un poids en mégaoctets, à une décimale. Une chaîne est prise pour le nombre déjà écrit : le
	 * navigateur reçoit ainsi la phrase avec `{size}` à la place du nombre.
	 */
	public static function getSize(int|string $size): string {

		$value = is_int($size) ? \util\TextUi::number(round($size / 1024 / 1024, 1), NULL) : $size;

		return s("{value}\u{00A0}Mo", $value);

	}

	/**
	 * Le refus d'un fichier trop lourd, qui dit son poids pour qu'on sache de combien il dépasse. Le
	 * navigateur reprend la même phrase pour un fichier que le serveur ne pourrait pas recevoir, avec
	 * `{size}` à remplacer (`ProofDeposit`).
	 */
	public static function getTooBig(int|string $size): string {

		return s("{size}, au-delà de {max}", [
			'size' => self::getSize($size),
			'max' => self::getSize(ProofSetting::MAX_SIZE),
		]);

	}

	public static function getTooBigCompressed(int $size): string {

		return s("Ce PDF pèse encore {size} une fois compressé, au-delà de {max}.", [
			'size' => self::getSize($size),
			'max' => self::getSize(ProofSetting::MAX_SIZE),
		]);

	}

	/**
	 * Le refus d'un fichier déjà déposé (CL-25) mène au justificatif qui le porte. Le message est
	 * inséré dans un paragraphe par `Lime.Alert` : le lien est donc un `span`, mis en bloc par la
	 * feuille.
	 */
	public function getDuplicate(Proof $eProof): string {

		$date = \util\DateUi::numeric($eProof['createdAt'], \util\DateUi::DATE);
		$folder = self::getStoredFolderName($eProof);

		// L'espace sépare le lien du mot là où il suit en ligne ; dans un dépôt, le lien passe en bloc (`proof.css`)
		$h = s("Doublon").' ';
		$h .= '<span class="proof-deposit-link">';
			$h .= '<a href="'.self::url($eProof).'">'.(($folder === NULL) ? s("Voir le justificatif du {date}", ['date' => $date]) : s("Voir le justificatif du {date}, rangé dans {folder}", ['date' => $date, 'folder' => $folder])).'</a>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * Le dossier où un dépôt retrouve un justificatif existant, qu'il n'en sort pas : le nommer évite de
	 * croire le fichier perdu quand il n'apparaît pas là où on l'a déposé.
	 */
	protected static function getStoredFolderName(Proof $eProof): ?string {

		if($eProof['folder'] !== NULL) {
			return self::getFolderName($eProof['folder']);
		} else if($eProof['customFolder']->notEmpty()) {
			return self::getFolderName('customFolder', $eProof['customFolder']);
		} else {
			return NULL;
		}

	}

	protected static function getIcon(string $type, int $files = 1): string {
		return '<div class="util-icon util-icon-round util-icon-proof">'.\Asset::icon(self::getIconName($type, $files)).'</div>';
	}

	public static function getIconName(string $type, int $files): string {

		if($files > 1) {
			return 'images';
		}

		return match($type) {
			Proof::PDF => 'file-pdf',
			Proof::JPEG, Proof::PNG => 'image',
		};

	}

	/** Le dépôt est un disque de la fiche (`getRecord()`), et la tête ne garde que la recherche. */
	public function getHeader(string $search): string {

		return \main\DesignUi::getPageHeader(self::getPageTitle(), search: $search);

	}

	/** Public, à la différence de `getMineTitle()` : le test du dépôt par e-mail recompose l'en-tête de la page. */
	public static function getPageTitle(): string {
		return s("Les justificatifs").\structure\FeatureUi::getBetaStampMenu(\structure\Structure::getConnected(), 'betaProof');
	}

	/**
	 * Le bouton qui ouvre le panneau de dépôt, dans la tête de « Mes justificatifs ». Sur un écran tactile, le
	 * sélecteur du système propose déjà la photo et les fichiers : le bouton l'ouvre, et le panneau de dépôt
	 * reçoit ce qui a été choisi. Sous 450 px, il ne garde que son icône, pour tenir sur la ligne du titre.
	 * La page des justificatifs pose le même geste en disque (`getDepositDiscs()`).
	 */
	protected function getCreate(): string {

		$url = self::urlAction('create');
		$label = \Asset::icon('cloud-upload').'<span class="hide-xxs-down"> '.s("Déposer<span>des justificatifs</span>", ['span' => '<span class="hide-sm-down"> ']).'</span>';

		$h = '<a href="'.$url.'" class="btn btn-secondary proof-deposit-pointer proof-deposit-paste">'.$label.'</a>';
		$h .= new \util\FormUi()->fileButton('content', $label, [
			'accept' => self::ACCEPT,
			'multiple' => 'multiple',
			'onchange' => 'ProofDeposit.open(this)',
		], 'btn-secondary', ['class' => 'proof-deposit-touch', 'data-url' => $url]);

		return $h;

	}

	/**
	 * Le dépôt en premier disque de la fiche, sous ses deux formes comme `getCreate()` : au pointeur, le lien qui
	 * ouvre le panneau de dépôt, que le collage suit aussi (`ProofDeposit.paste()`) ; au doigt, le choix des fichiers
	 * du système, que le panneau reçoit (`ProofDeposit.open()`). `proof.css` montre l'un ou l'autre.
	 */
	protected function getDepositDiscs(): string {

		$url = self::urlAction('create');
		$label = s("Déposer des justificatifs");

		$h = '<a href="'.$url.'" class="util-disc-link proof-deposit-pointer proof-deposit-paste">'.\main\DesignUi::getDiscLabel($label, 'cloud-upload').'</a>';
		$h .= '<label class="util-disc-link proof-deposit-touch" data-url="'.$url.'">';
			$h .= \main\DesignUi::getDiscLabel($label, 'cloud-upload');
			$h .= new \util\FormUi()->file('content', [
				'accept' => self::ACCEPT,
				'multiple' => 'multiple',
				'onchange' => 'ProofDeposit.open(this)',
				'class' => 'hide',
			]);
		$h .= '</label>';

		return $h;

	}

	/**
	 * La fiche de la page en bloc à boules, ses gestes en disques à côté, sur la forme de celle des opérations
	 * bancaires (`\account\HeaderUi::getRecord()`) : l'adresse de dépôt par e-mail, que la fiche masque en partie.
	 * Le dépôt vient en premier (`$deposit`, demandé le 2026-12-11), sur l'écran qui dépose dans « Nouveaux » : il
	 * s'efface devant la zone de dépôt de la page et dans un dossier ouvert, qui dépose dans le sien.
	 * Le disque « Télécharger une archive » ne paraît qu'avec un justificatif hors de la corbeille (`$hasProofs`, décidé à la
	 * recette du 2026-12-08), et ouvre toujours le choix de l'exercice, même quand il n'y en a qu'un : le
	 * panneau dit ce que contient l'archive avant qu'elle parte (décidé le 2026-10-22). Un nouveau dossier se crée par
	 * l'onglet « + » (`getTabs()`), et par un disque quand la page n'a pas encore d'onglets. La fiche se rend dans
	 * `#proof-record` même vide : un geste qui fait paraître ou disparaître le premier justificatif, ou le premier
	 * hors de la corbeille, la redessine (`proof.v.php`).
	 */
	public function getRecord(\company\ProofAddress $eProofAddress, bool $hasProofs, bool $canCreateFolder, bool $hasTabs, bool $deposit): string {

		$actions = '';

		if($deposit) {
			$actions .= $this->getDepositDiscs();
		}

		if($hasProofs) {
			$actions .= \main\DesignUi::getDiscLink(s("Télécharger une archive"), 'download', ['href' => \structure\StructureUi::urlProofs().':archive']);
		}

		if($canCreateFolder and $hasTabs === FALSE) {
			$actions .= \main\DesignUi::getDiscLink(s("Nouveau dossier"), 'folder-plus', ['href' => FolderUi::urlCreate()]);
		}

		if($actions !== '') {
			$actions = '<div class="util-record-actions util-discs">'.$actions.'</div>';
		}

		$items = new \company\ProofAddressUi()->getRecordItem($eProofAddress);

		$h = '<div id="proof-record">';

			if($items !== '') {
				$h .= \main\DesignUi::getLayoutAside(\main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', fit: 'wide'), $actions, 'md', attributes: ['class' => 'mb-2']);
			} else if($actions !== '') {
				$h .= '<div class="mb-2">'.$actions.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les justificatifs à rapprocher en tuile, comme les paiements de la banque (`\bank\CashflowUi::getReconciliateTile()`),
	 * la flamme du bouton qu'elle remplace devant son intitulé. Rien à zéro.
	 */
	public static function getReconciliateTile(\structure\Structure $eStructure, int $nProof): string {

		if($nProof === 0) {
			return '';
		}

		$tile = \main\DesignUi::getFigure(
			p("{value} justificatif", "{value} justificatifs", $nProof),
			\Asset::icon('fire').' '.s("À rapprocher"),
			\preaccounting\ReconciliateUi::url('proof', eStructure: $eStructure),
			'order',
			labelTop: TRUE
		);

		return \main\DesignUi::getFigures([$tile], layout: 'overflow');

	}

	public function getArchive(\Collection $cFinancialYear): \Panel {

		$h = '<p>'.s("L'archive contient les justificatifs de l'exercice, rangés par mois ou dans leur dossier, et un tableur qui les décrit.").'</p>';

		$rows = '';

		foreach($cFinancialYear as $eFinancialYear) {

			$cells = '<div>';
				$cells .= '<b>'.s("Exercice {value}", \financialYear\FinancialYearUi::getYear($eFinancialYear)).'</b>';
				if($eFinancialYear->isClosed()) {
					$cells .= ' <span class="badge badge-outline">'.\Asset::icon('lock-fill').' '.s("Clôturé").'</span>';
				}
				$cells .= '<div class="util-annotation">'.s("Du {start} au {end}", [
					'start' => \util\DateUi::numeric($eFinancialYear['startDate']),
					'end' => \util\DateUi::numeric($eFinancialYear['endDate']),
				]).'</div>';
			$cells .= '</div>';

			$cells .= '<a href="'.self::urlZip($eFinancialYear).'" class="btn btn-outline-primary btn-sm" data-ajax-navigation="never">'.\Asset::icon('download').' '.s("Télécharger").'</a>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		$h .= \main\DesignUi::getRows($rows);

		return new \Panel(
			id: 'panel-proof-archive',
			title: s("Télécharger une archive"),
			body: $h
		);

	}

	public function getOffer(bool $acceptCreate, bool $acceptStorage): string {

		if($acceptCreate === FALSE) {
			return '<div class="util-block-info">'.s("Votre offre ne vous permet plus de déposer de justificatifs. Ceux déjà déposés restent consultables jusqu'à {eraseMonths} mois après la fin de leur conservation. Téléchargez-en une archive pour en garder une copie.", ['eraseMonths' => ProofSetting::ERASE_DELAY_MONTHS]).'</div>';
		}

		if($acceptStorage === FALSE) {
			return '<div class="util-block-info">'.$this->getStorageRuleManagement().'</div>';
		}

		return '';

	}

	// L'offre qui lit les justificatifs est celle qui les conserve longtemps
	protected function getStorageRule(): string {
		return $this->getStorageRuleManagement().' '.s("Avec <link>l'offre Pilotage</link>, tous vos justificatifs sont conservés {storageYears} ans après leur dépôt, ceux déjà déposés compris, et vous pouvez les déposer par e-mail.", [
			'storageYears' => ProofSetting::STORAGE_YEARS,
			'link' => '<a href="'.encode(first(\structure\StructureUi::getObserverEntries('getFeatureOfferLinks', \structure\Structure::getConnected(), \structure\Structure::FEATURE_PROOF_READ))['path']).'">'
		]);
	}

	protected function getStorageRuleManagement(): string {
		return s("L'offre Gestion conserve vos justificatifs {managementYears} ans après leur dépôt, puis les efface {eraseMonths} mois plus tard. Gardez-en une copie de votre côté.", [
			'eraseMonths' => ProofSetting::ERASE_DELAY_MONTHS,
			'managementYears' => ProofSetting::STORAGE_YEARS_MANAGEMENT,
		]);
	}

	/**
	 * Ce que l'offre Pilotage ajoute au dépôt, sous la phrase qui dit ce que fait l'offre actuelle : la
	 * lecture et la conservation, que la règle de conservation en tête des dossiers ne nomme pas. Le bouton
	 * ouvre la page Abonnement avec Pilotage dans le panier, et n'est qu'à qui peut souscrire.
	 */
	protected function getDepositPilotage(): string {

		$eStructure = \structure\Structure::getConnected();

		// L'offre qui lit les justificatifs est celle qui les conserve longtemps
		$offer = first(\structure\StructureUi::getObserverEntries('getFeatureOfferLinks', $eStructure, \structure\Structure::FEATURE_PROOF_READ));

		$h = '<div class="util-block-info mt-1">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("Avec l'offre {offer}, vos justificatifs peuvent être lus automatiquement !", ['offer' => $offer['inline']]).'</div>';
				$h .= '<div class="util-block-info-help">'.s("Tous vos justificatifs sont aussi conservés {storageYears} ans après leur dépôt, ceux déjà déposés compris, et vous pouvez les déposer par e-mail.", ['storageYears' => ProofSetting::STORAGE_YEARS]).'</div>';
			$h .= '</div>';
			if($eStructure->canManage()) {
				$h .= '<div class="util-block-info-actions">';
					$h .= '<a href="'.encode($offer['path']).'" class="btn btn-secondary">'.s("Voir les offres").'</a>';
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

	public function getZipName(\financialYear\FinancialYear $eFinancialYear): string {
		return s("justificatifs-{value}.zip", str_replace(' ', '', \financialYear\FinancialYearUi::getYear($eFinancialYear)));
	}

	// Un répertoire de l'archive par dossier, au nom que l'onglet lui donne (DO-9)
	public function getZipFolders(): array {
		return self::p('folder')->values;
	}

	/**
	 * Les noms qu'un dossier libre ne peut pas prendre (DL-1, AC-8) : ceux des dossiers fixes, et ceux des
	 * vues « Achats » et « Immobilisations », qui se montrent comme des cartes parmi eux.
	 */
	public static function getFolderNames(): array {
		return self::p('folder')->values + ['purchases' => s("Achats"), 'assets' => s("Immobilisations")];
	}

	/**
	 * Tous les dossiers, fixes et libres mêlés, par ordre alphabétique (décidé le 2026-10-22), indexés par
	 * la valeur qui les range : celle de l'enum pour un dossier fixe, l'id pour un dossier libre. Les vues
	 * « Achats » et « Immobilisations » s'y ajoutent là où elles se montrent comme des cartes, mais rien
	 * ne s'y range.
	 */
	public static function getFolderChoices(\Collection $cFolder, bool $hasAssets = FALSE, bool $hasPurchases = FALSE): array {

		$choices = self::p('folder')->values;

		if($hasPurchases) {
			$choices['purchases'] = self::getFolderName('purchases');
		}

		if($hasAssets) {
			$choices['assets'] = self::getFolderName('assets');
		}

		foreach($cFolder as $eFolder) {
			$choices[$eFolder['id']] = $eFolder['name'];
		}

		uasort($choices, fn(string $a, string $b) => strcmp(toFqn($a), toFqn($b)));

		return $choices;

	}

	public function getCsv(\Collection $cProof): array {

		$lines = [[
			s("Fichier"),
			s("Nom d'origine"),
			s("Déposé le"),
			s("Date du justificatif"),
			s("Tiers"),
			s("Référence"),
			s("Montant TTC"),
			s("TVA"),
			s("Rapproché de"),
			s("Date de l'opération"),
			s("Libellé de l'opération"),
			s("Montant de l'opération"),
		]];

		foreach($cProof as $eProof) {

			$start = [
				$eProof['exportPath'],
				$eProof['fileName'],
				\util\DateUi::numeric($eProof['createdAt'], \util\DateUi::DATE),
				($eProof['date'] === NULL) ? '' : \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE),
				$eProof->getThirdPartyName(),
				$eProof['number'],
				($eProof['amount'] === NULL) ? '' : \util\TextUi::csvNumber($eProof['amount']),
				($eProof['vat'] === NULL) ? '' : \util\TextUi::csvNumber($eProof['vat']),
			];

			$links = [];

			foreach($eProof['cProofCashflow'] as $eProofCashflow) {
				$eCashflow = $eProofCashflow['cashflow'];
				$links[] = [s("Opération bancaire"), $eCashflow['date'], $eCashflow->getMemo(), $eCashflow['amount']];
			}

			foreach($eProof['cProofCash'] as $eProofCash) {
				$eCash = $eProofCash['cash'];
				$links[] = [s("Cahier de caisse"), $eCash['date'], $eCash['description'] ?: \cash\CashUi::getText($eCash['source'], $eCash['type'], date: $eCash['date']), $eCash->getSignedAmountIncludingVat()];
			}

			foreach($eProof['cProofOperation'] as $eProofOperation) {
				$eOperation = $eProofOperation['eOperation'];
				$links[] = [s("Écritures comptables"), $eOperation['date'], $eProofOperation['description'], $eOperation['amount']];
			}

			foreach($eProof['cProofAsset'] as $eProofAsset) {
				$links[] = [s("Immobilisation"), NULL, $eProofAsset['asset']['description'], NULL];
			}

			if($links === []) {
				$lines[] = array_merge($start, ['', '', '', '']);
			}

			foreach($links as [$target, $date, $label, $amount]) {
				$lines[] = array_merge($start, [
					$target,
					($date === NULL) ? '' : \util\DateUi::numeric($date, \util\DateUi::DATE),
					$label,
					($amount === NULL) ? '' : \util\TextUi::csvNumber($amount)
				]);
			}

		}

		return $lines;

	}

	/**
	 * Sans onglet, le conteneur reste vide plutôt qu'absent : le premier dépôt le remplace par ses
	 * onglets, et c'est son `data-deposit` qui les lui fait demander.
	 */
	public function getTabs(string $tabSelected, string $tabShown, array $counts, \Search $search): string {

		$deposit = $search->empty() ? ' data-deposit="'.$tabSelected.'"' : '';

		if($counts === []) {
			return '<div id="proof-tabs"'.$deposit.'></div>';
		}

		$tabs = '';

		foreach($counts as $tab => $count) {

			$tabs .= '<a href="'.new ProofOmniboxUi()->getSearchUrl($tab, $search, tabFrom: $tabSelected).'" id="proof-tab-'.$tab.'" class="tab-item'.($tab === $tabShown ? ' selected' : '').'">';
				// « Dossiers » est un rangement, dont chaque carte porte son compte : un nombre sur l'onglet s'y
				// lisait comme un nombre de dossiers (décidé le 2026-10-22, sur une remarque)
				$tabs .= '<span class="tab-item-name">'.self::getTabName($tab).'</span>'.($tab === 'folders' ? '' : ' '.\main\DesignUi::getCounter($count));
			$tabs .= '</a>';

		}

		// Un dernier onglet « + » crée un dossier, depuis n'importe quel onglet (décidé le 2026-10-22), comme celui
		// qui ajoute un compte bancaire (`\account\HeaderUi::getAccountTabs()`)
		if(new Folder()->assertCreate()) {
			$tabs .= '<a href="'.FolderUi::urlCreate().'" class="tab-item">'.\Asset::icon('plus-lg').'</a>';
		}

		$attributes = ['id' => 'proof-tabs'];

		if($search->empty()) {
			$attributes['data-deposit'] = $tabSelected;
		}

		return \main\DesignUi::getPageTabs($tabs, attributes: $attributes, fold: TRUE);

	}

	protected static function getTabName(string $tab): string {

		return match($tab) {
			'todo' => s("Nouveaux"),
			'attached' => s("Rapprochés"),
			'statements' => s("Relevés"),
			'trash' => s("Corbeille"),
			'folders' => s("Dossiers"),
		};

	}

	/**
	 * L'étagère de l'onglet « Dossiers » : une carte par dossier, qui en montre les derniers dépôts. Son nom
	 * ouvre le dossier, son bouton y dépose ; un fichier glissé sur la carte ouvre le même dépôt, déjà
	 * chargé. Les dossiers fixes, puis les achats et les immobilisations, puis les dossiers libres par ordre
	 * alphabétique (DL-8). Un nouveau dossier se crée par l'onglet « + » (`getTabs()`).
	 */
	public function getFolders(\Collection $ccProof, array $counts, \Collection $cFolder, \Collection $ccProofCustom, array $folderCounts, \Search $search, bool $acceptCreate, array $purchases, int $purchasesCount, \Collection $cAsset, int $assetProofs, int $assetsDocumented, int $assets): string {

		$h = '<div id="proof-folders">';

			foreach(ProofLib::FOLDERS as $folder) {
				$h .= '<div class="proof-folders-item">'.$this->getFolder($folder, $ccProof[$folder], $counts[$folder], $search, $acceptCreate).'</div>';
			}

			$h .= '<div class="proof-folders-item">'.$this->getPurchaseFolder($purchases, $purchasesCount, $search, $acceptCreate).'</div>';

			// La carte des immobilisations vient après les quatre dossiers, qu'elle ne remplace pas
			if($assets > 0) {
				$h .= '<div class="proof-folders-item">'.$this->getAssetFolder($cAsset, $assetProofs, $assetsDocumented, $assets, $search).'</div>';
			}

			foreach($cFolder as $eFolder) {
				$h .= '<div class="proof-folders-item">'.$this->getFolder('customFolder', $ccProofCustom[$eFolder['id']], $folderCounts[$eFolder['id']], $search, $acceptCreate, $eFolder).'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La carte d'un dossier fixe dit ce qu'il attend. Celle d'un dossier libre n'a que son nom, que la
	 * structure a choisi, et porte la roue qui le renomme ou le supprime.
	 */
	protected function getFolder(string $folder, \Collection $cProof, int $count, \Search $search, bool $acceptCreate, Folder $eFolder = new Folder()): string {

		$drop = $acceptCreate ?
			' data-url="'.self::urlDeposit($folder, $eFolder).'" ondragover="ProofFolder.over(event, this)" ondragleave="ProofFolder.leave(this)" ondrop="ProofFolder.drop(event, this)"' :
			'';

		$url = new ProofOmniboxUi()->getSearchUrl($folder, $search, $eFolder);
		$gear = ($eFolder->notEmpty() and ($eFolder->assertUpdate() or $eFolder->assertDelete()));

		$aside = '';

		if($acceptCreate or $gear) {
			$aside .= '<div class="flex-buttons">';
				if($acceptCreate) {
					$aside .= $this->getFolderCreate($folder, $eFolder);
				}
				if($gear) {
					$aside .= new FolderUi()->getActions($eFolder);
				}
			$aside .= '</div>';
		}

		$h = '<div class="util-deck"'.$drop.'>';

			$h .= \main\DesignUi::getDeckHead(
				'archive',
				'accounting',
				self::getFolderName($folder, $eFolder).' '.\main\DesignUi::getCounter($count),
				$eFolder->empty() ? self::getFolderTexts($folder)['content'] : '',
				aside: $aside ?: NULL,
				url: $url
			);

			foreach($cProof as $eProof) {
				$h .= '<div class="util-deck-band">';
					$h .= '<span>'.$this->getLink($eProof).'</span>';
					$h .= '<span class="color-muted">'.\util\DateUi::numeric($eProof['createdAt'], \util\DateUi::DATE).'</span>';
				$h .= '</div>';
			}

			if($count > $cProof->count()) {
				$h .= '<div class="util-deck-band"><a href="'.$url.'">'.s("Voir plus").'</a></div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La carte « Achats » (AC-1), présente pour toute structure : elle n'est pas un dossier, mais on y dépose,
	 * et ce qu'on y dépose prend le sens d'achat (AC-4). Ses bandes mêlent justificatifs et factures
	 * électroniques reçues, par date de dépôt ou de réception. Ni renommée ni supprimée, elle n'a pas de roue.
	 */
	protected function getPurchaseFolder(array $purchases, int $count, \Search $search, bool $acceptCreate): string {

		$drop = $acceptCreate ?
			' data-url="'.self::urlDeposit('purchases').'" ondragover="ProofFolder.over(event, this)" ondragleave="ProofFolder.leave(this)" ondrop="ProofFolder.drop(event, this)"' :
			'';

		$url = new ProofOmniboxUi()->getSearchUrl('purchases', $search);

		$h = '<div class="util-deck"'.$drop.'>';

			$h .= \main\DesignUi::getDeckHead(
				'cart',
				'accounting',
				self::getFolderName('purchases').' '.\main\DesignUi::getCounter($count),
				self::getFolderTexts('purchases')['content'],
				aside: $acceptCreate ? $this->getFolderCreate('purchases') : NULL,
				url: $url
			);

			foreach($purchases as $purchase) {
				$h .= '<div class="util-deck-band">';
					if($purchase instanceof Proof) {
						$h .= '<span>'.$this->getLink($purchase).'</span>';
					} else {
						$h .= '<span>'.$this->getInvoicingLink($purchase).'</span>';
					}
					$h .= '<span class="color-muted">'.\util\DateUi::numeric($purchase['createdAt'], \util\DateUi::DATE).'</span>';
				$h .= '</div>';
			}

			if($count > count($purchases)) {
				$h .= '<div class="util-deck-band"><a href="'.$url.'">'.s("Voir plus").'</a></div>';
			}

		$h .= '</div>';

		return $h;

	}

	/** Une facture électronique reçue, nommée comme un justificatif lu, mène à sa fiche (AC-3). */
	protected function getInvoicingLink(\invoicing\Invoicing $eInvoicing): string {

		$url = \invoicing\InvoicingUi::url($eInvoicing);

		return '<a href="'.$url.'">'.\Asset::icon('receipt').'</a>&nbsp;<a href="'.$url.'" class="proof-name">'.$this->getInvoicingName($eInvoicing).'</a>';

	}

	/** Une facture reçue peut ne pas porter de vendeur reconnu : elle se nomme alors par sa nature seule. */
	protected function getInvoicingName(\invoicing\Invoicing $eInvoicing): string {

		$creditNote = $eInvoicing->isCreditNote();

		if($eInvoicing['seller']->empty()) {

			if($eInvoicing['number'] === NULL) {
				return $creditNote ? s("Avoir") : s("Facture");
			} else {
				return $creditNote ? s("Avoir {number}", ['number' => encode($eInvoicing['number'])]) : s("Facture {number}", ['number' => encode($eInvoicing['number'])]);
			}

		}

		$values = [
			'thirdParty' => encode($eInvoicing['seller']['name']),
			'nature' => $creditNote ? s("avoir") : s("facture"),
		];

		if($eInvoicing['number'] === NULL) {
			return s("{thirdParty}, {nature}", $values);
		} else {
			return s("{thirdParty}, {nature} {number}", $values + ['number' => encode($eInvoicing['number'])]);
		}

	}

	/**
	 * La carte « Immobilisations », sous les dossiers : elle n'en est pas un, rien ne s'y dépose. Elle
	 * montre les premiers biens qui ont un justificatif, chacun avec son nombre. Sans aucun bien, elle
	 * n'apprendrait rien et ne s'affiche pas.
	 */
	protected function getAssetFolder(\Collection $cAsset, int $proofs, int $assetsDocumented, int $assets, \Search $search): string {

		$url = new ProofOmniboxUi()->getSearchUrl('assets', $search);

		$h = '<div class="util-deck">';

			$h .= \main\DesignUi::getDeckHead(
				'house-door',
				'accounting',
				self::getFolderName('assets').' '.\main\DesignUi::getCounter($proofs),
				($assetsDocumented > 0) ? p("Justificatifs d'une immobilisation et de ses écritures", "Justificatifs de {value} immobilisations et de leurs écritures", $assetsDocumented) : s("Justificatifs de vos immobilisations et de leurs écritures"),
				url: $url
			);

			foreach($cAsset as $eAsset) {
				$h .= '<div class="util-deck-band">';
					$h .= '<span>'.$this->getAssetName($eAsset).'</span>';
					$h .= \main\DesignUi::getCounter($eAsset['proofs']);
				$h .= '</div>';
			}

			if($assetsDocumented > $cAsset->count()) {
				$h .= '<div class="util-deck-band"><a href="'.$url.'">'.s("Voir plus").'</a></div>';
			}

			if($assetsDocumented === 0) {
				$h .= '<div class="util-deck-band"><span class="util-empty">'.p("Aucun justificatif pour votre immobilisation", "Aucun justificatif pour vos {value} immobilisations", $assets).'</span></div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom d'un bien avec sa maison devant, deux liens vers sa fiche comme le nom d'un justificatif.
	 */
	protected function getAssetName(\asset\Asset $eAsset): string {

		$url = \structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id']);

		return '<a href="'.$url.'">'.\Asset::icon('house-door').'</a>&nbsp;<a href="'.$url.'">'.encode($eAsset['description']).'</a>';

	}

	/**
	 * Le nom d'un justificatif avec son picto devant, comme au livre journal : deux liens, pour que
	 * l'espace qui les sépare ne se souligne pas.
	 */
	protected function getLink(Proof $eProof): string {

		return '<a href="'.self::url($eProof).'">'.\Asset::icon(self::getIconName($eProof['type'], $eProof['files'])).'</a>&nbsp;'.self::getOriginMark($eProof).'<a href="'.self::url($eProof).'" class="proof-name">'.encode(self::getName($eProof)).'</a>';

	}

	/**
	 * Le picto que porte, devant son nom, un justificatif qui n'a pas été déposé depuis l'écran, dans
	 * toute liste qui le nomme : l'enveloppe s'il est arrivé par e-mail, la prise s'il est arrivé par
	 * l'API. Un dépôt par clé est signé du compte d'API (`main/Lime.s.php:288`), qui ne dépose rien
	 * autrement, d'où l'origine lue sur `createdBy`.
	 */
	public static function getOriginMark(Proof $eProof): string {

		if($eProof['email']->notEmpty()) {
			return \Asset::icon('envelope').' ';
		}

		if($eProof->isDepositedByApi()) {
			return \Asset::icon('plug').' ';
		}

		return '';

	}

	/**
	 * Ce que montre la case d'une date ou d'un montant que le justificatif n'a pas. Tant que sa lecture court, la valeur
	 * n'est pas encore arrivée : la case reste vide. Une fois la lecture finie, fermée par l'offre ou jamais lancée,
	 * la valeur manque, et la case prend le tiret.
	 */
	public static function getMissing(Proof $eProof): string {

		return $eProof->isReading() ? '' : \util\TextUi::none();

	}

	/**
	 * Le nom affiché d'un justificatif : celui que la structure lui a donné (R-40), sinon celui que
	 * composent ses valeurs (R-39), sinon le nom de son fichier.
	 */
	public static function getName(Proof $eProof): string {

		$eProof->expects(['name', 'fileName']);

		return $eProof['name'] ?? self::getReadingName($eProof) ?? $eProof['fileName'];

	}

	/**
	 * Le tiers et la nature, puis la référence (R-39a) : « Intermarché, ticket 050127 00023 00 02 ».
	 * La date a sa colonne dans la liste et sa ligne sur la fiche, elle ne revient dans l'intitulé que
	 * sans tiers, faute de quoi il ne dirait rien : « Ticket du 22/10/2026 » (décidé le 2026-10-22).
	 * Calculé à l'affichage, il suit une correction de lecture. Rien sans valeurs, ni sans tiers et sans
	 * date.
	 */
	protected static function getReadingName(Proof $eProof): ?string {

		$eProof->expects(['nature', 'number', 'date']);

		if($eProof->hasValues() === FALSE) {
			return NULL;
		}

		$thirdParty = $eProof->getThirdPartyName();
		$nature = self::getNature($eProof);

		if($thirdParty !== NULL) {

			if($eProof['number'] === NULL) {
				return s("{thirdParty}, {nature}", ['thirdParty' => $thirdParty, 'nature' => mb_strtolower($nature)]);
			} else {
				return s("{thirdParty}, {nature} {number}", ['thirdParty' => $thirdParty, 'nature' => mb_strtolower($nature), 'number' => $eProof['number']]);
			}

		} else if($eProof['date'] !== NULL) {

			$date = \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE);

			if($eProof['number'] === NULL) {
				return s("{nature} du {date}", ['nature' => $nature, 'date' => $date]);
			} else {
				return s("{nature} du {date}, {number}", ['nature' => $nature, 'date' => $date, 'number' => $eProof['number']]);
			}

		} else {
			return NULL;
		}

	}

	/**
	 * La nature et la référence, sans le tiers, là où une colonne voisine le porte déjà : « Ticket 0412 ».
	 */
	public static function getNatureNumber(Proof $eProof): string {

		$eProof->expects(['nature', 'number']);

		$nature = self::getNature($eProof);

		if($eProof['number'] === NULL) {
			return $nature;
		} else {
			return s("{nature} {number}", ['nature' => $nature, 'number' => $eProof['number']]);
		}

	}

	protected static function getNature(Proof $eProof): string {
		return ($eProof['nature'] === NULL) ? s("Justificatif") : self::p('nature')->values[$eProof['nature']];
	}

	/**
	 * « Facture d'achat », « Avoir de vente ». Un document de dossier ne règle rien tant qu'on ne le rattache
	 * pas : son sens ne dit alors rien (DO-2). Un mouvement d'espèces n'est ni un achat ni une vente, et un
	 * avis de versement n'est jamais qu'une recette. Un relevé bancaire porte les deux sens à la fois.
	 */
	protected static function getNatureDirection(Proof $eProof): string {

		$eProof->expects(['direction', 'folder', 'linked']);

		$nature = self::getNature($eProof);

		if(
			($eProof['folder'] !== NULL and $eProof['linked'] === 0) or
			$eProof->isCashMovement() or
			$eProof->isBankStatement() or
			Proof::getNatureDirection($eProof['nature']) !== NULL
		) {
			return $nature;
		}

		return match($eProof['direction']) {
			Proof::IN => s("{nature} d'achat", ['nature' => $nature]),
			Proof::OUT => s("{nature} de vente", ['nature' => $nature]),
		};

	}

	/**
	 * Un nom composé par la lecture porte déjà le tiers, qui ne se répète pas à côté. Le nom lu que rien
	 * n'a confirmé n'entre jamais dans ce nom, `getReadingName()` ne composant qu'avec le tiers : il se
	 * montre toujours à part.
	 */
	protected static function hasThirdPartyApart(Proof $eProof): bool {

		// Un relevé bancaire n'a pas de tiers, même lu sous une autre nature avant sa correction
		if($eProof->isBankStatement()) {
			return FALSE;
		}

		// Un mouvement d'espèces n'a pas de tiers, pas même douteux (`Proof::isCashMovement()`)
		if($eProof->getThirdPartyName() === NULL) {
			return ($eProof->isCashMovement() === FALSE and $eProof->isDoubted(Proof::THIRD_PARTY));
		}

		return ($eProof['name'] !== NULL or self::getReadingName($eProof) === NULL);

	}

	// Le nom du fichier reste celui qu'on retrouve sur son disque, que le nom affiché soit donné ou lu
	protected static function hasFileNameApart(Proof $eProof): bool {

		return self::getName($eProof) !== $eProof['fileName'];

	}

	/**
	 * Un dossier ouvert se nomme sous l'onglet « Dossiers », et l'on revient aux cartes par ce nom. Un
	 * dossier libre s'y renomme par la même roue que sa carte (décidé le 2026-10-22).
	 */
	public function getFolderTitle(string $folder, int $count, \Search $search, bool $deposit, Folder $eFolder = new Folder()): string {

		$gear = ($eFolder->notEmpty() and ($eFolder->assertUpdate() or $eFolder->assertDelete()));

		$h = \main\DesignUi::getTitle(
			'h3',
			'<a href="'.new ProofOmniboxUi()->getSearchUrl('folders', $search).'">'.s("Dossiers").'</a> '.\Asset::icon('chevron-right').' '.self::getFolderName($folder, $eFolder).' '.\main\DesignUi::getCounter($count),
			($deposit or $gear) ?
				'<div class="flex-buttons">'.
					($deposit ? $this->getFolderCreate($folder, $eFolder, paste: TRUE) : '').
					($gear ? new FolderUi()->getActions($eFolder) : '').
				'</div>' :
				''
		);

		return $h;

	}

	/**
	 * Le nom d'un dossier, fixe, libre ou la vue « Immobilisations ». Celui d'un dossier libre vient de la
	 * structure, il s'encode.
	 */
	public static function getFolderName(string $folder, Folder $eFolder = new Folder()): string {

		if($folder === 'customFolder') {
			return encode($eFolder['name']);
		}

		return self::getFolderNames()[$folder];

	}

	/**
	 * Le bouton d'un dossier ouvert reçoit aussi les collages (`ProofDeposit.paste()`), ceux des cartes non :
	 * l'onglet Dossiers garde le dépôt de la fiche, qui va dans « Nouveaux ».
	 */
	protected function getFolderCreate(string $folder, Folder $eFolder = new Folder(), bool $paste = FALSE): string {
		return '<a href="'.self::urlDeposit($folder, $eFolder).'" class="btn btn-outline-primary btn-sm'.($paste ? ' proof-deposit-paste' : '').'">'.\Asset::icon('plus-circle').' '.s("Déposer").'</a>';
	}

	/**
	 * Un dépôt range dans un dossier fixe par sa valeur, dans un dossier libre par son id : `folder` est la
	 * seule porte du rangement (`Proof::properties()`, DL-2). Celui de la vue « Achats » ne range rien, il
	 * donne le sens (AC-4).
	 */
	public static function urlDeposit(string $folder, Folder $eFolder = new Folder()): string {

		$url = \structure\StructureUi::urlConnected('/proof/proof:create');

		return ($folder === 'purchases') ? $url.'&purchase=1' : $url.'&folder='.self::getDepositFolder($folder, $eFolder);

	}

	protected static function getDepositFolder(string $folder, Folder $eFolder): string {
		return ($folder === 'customFolder') ? (string)$eFolder['id'] : $folder;
	}

	/**
	 * Les trois textes d'un dossier : la phrase de sa zone de dépôt, le bouton du téléphone, et ce qu'il
	 * attend, que dit sa carte. Hors dossier, la zone de « Nouveaux ». Un dossier libre ne dit pas ce qu'il
	 * attend : la structure seule le sait.
	 */
	protected static function getFolderTexts(string $folder, Folder $eFolder = new Folder()): array {

		return match($folder) {
			'' => ['drop' => s("Glissez vos factures et vos tickets ici"), 'paper' => s("Un ticket, une facture papier"), 'content' => ''],
			'customFolder' => ['drop' => s("Glissez ici les justificatifs à ranger dans {value}", encode($eFolder['name'])), 'paper' => s("Un ticket, une facture papier"), 'content' => ''],
			'purchases' => ['drop' => s("Glissez ici vos factures et vos tickets d'achat"), 'paper' => s("Un ticket, une facture papier"), 'content' => s("Justificatifs d'achat et factures électroniques reçues")],
			Proof::INSURANCE => ['drop' => s("Glissez ici vos contrats et attestations d'assurance"), 'paper' => s("Un contrat, une attestation papier"), 'content' => s("Contrats et attestations d'assurance")],
			Proof::PAYROLL => ['drop' => s("Glissez ici vos bulletins de paie et vos déclarations sociales"), 'paper' => s("Un bulletin, une déclaration papier"), 'content' => s("Bulletins de paie et déclarations sociales")],
			Proof::LOAN => ['drop' => s("Glissez ici vos contrats d'emprunt et leurs garanties"), 'paper' => s("Un contrat, une garantie papier"), 'content' => s("Contrats d'emprunt et leurs garanties")],
			Proof::LEASE => ['drop' => s("Glissez ici vos contrats de location et de crédit-bail"), 'paper' => s("Un contrat papier"), 'content' => s("Contrats de location et de crédit-bail")],
		};

	}

	/**
	 * La bande qui présente les justificatifs tant que rien n'est déposé. Elle ne porte pas de bouton :
	 * elle annonce la zone de dépôt, et c'est cette zone qui est le geste. Une structure de formation, ou de
	 * test sur le bac à sable, ne fait rien lire : `$readOpen` faux, la phrase ne lui promet pas la lecture.
	 *
	 * `$salesImport` : la présentation renvoie à l'import de ventes, à la place de la phrase de la zone de dépôt (`getDeposit()`).
	 */
	public function getStart(bool $readOpen, bool $salesImport = FALSE): string {

		$content = s("Rassemblez ici vos factures et vos tickets d'achat qui vous permettent de justifier les mouvements comptables. Les factures de vente sont déjà dans le module de vente, vous n'avez pas besoin de les envoyer.");

		if($salesImport) {
			$content .= ' '.$this->getSalesImport();
		}

		$content .= ' '.($readOpen ?
			s("{siteName} vous propose de rapprocher vos justificatifs de l'opération bancaire ou de l'opération de caisse qui semble correspondre, vous n'avez plus qu'à confirmer.") :
			s("Rapprochez chaque justificatif de l'opération bancaire, de l'opération de caisse ou de l'écriture comptable correspondante."));

		return \main\DesignUi::getStartPoster(
			title: s("Déposez vos justificatifs"),
			word: s("justificatifs"),
			content: '<p>'.$content.'</p>'
		);

	}

	protected function getSalesImport(): string {
		return s("Si vous souhaitez importer une vente faite hors de {siteName}, ticket de balance, facture émise ou bon de livraison, rendez-vous dans <link>l'import de ventes</link>.", ['link' => '<a href="'.\external\DocumentUi::route('/external/document:create').'">']);
	}

	/**
	 * La tête de « Mes justificatifs », où dépose un membre qui ne voit pas la comptabilité (DM-1, DM-2) :
	 * la copie de l'adresse de dépôt par e-mail et le dépôt, sans recherche, pages sœurs ni roue, qui servent la
	 * comptabilité. Un rôle qui ne dépose plus garde la tête seule : un e-mail envoyé à l'adresse ne lui
	 * serait plus attribué.
	 */
	public function getMineHeader(\company\ProofAddress $eProofAddress, bool $canDeposit): string {

		if($canDeposit === FALSE) {
			return \main\DesignUi::getPageHeader(self::getMineTitle());
		}

		return \main\DesignUi::getPageHeader(self::getMineTitle(), tools: new \company\ProofAddressUi()->getCopyButton($eProofAddress), create: $this->getCreate());

	}

	private static function getMineTitle(): string {
		return s("Mes justificatifs").\structure\FeatureUi::getBetaStampMenu(\structure\Structure::getConnected(), 'betaProof');
	}

	/** Le texte de `getStart()` parle de rapprocher, ce que le déposant ne fait pas. */
	public function getMineStart(\structure\Structure $eStructure, bool $canDeposit): string {

		if($canDeposit === FALSE) {
			return '<div id="proof-list" class="util-empty">'.s("Vous n'avez aucun justificatif déposé.").'</div>';
		}

		return \main\DesignUi::getStartPoster(
			title: s("Déposez vos justificatifs"),
			word: s("justificatifs"),
			content: '<p>'.s("Déposez ici les factures et les tickets des achats que vous faites pour {value}. Vous voyez ensuite où en est chacun d'eux.", encode($eStructure['name'])).'</p>'
		);

	}

	/**
	 * La liste de « Mes justificatifs », rangée par mois de dépôt comme « Nouveaux » (R-45). Elle ne montre
	 * que ce que le déposant a à suivre (DM-3) : ni case, ni dossier, ni rapprochement, et sa roue ne
	 * porte que la suppression de ce qu'il peut encore retirer (DM-4).
	 */
	public function getMineList(\Collection $cProof, bool $acceptStorage, int $page, float $nPage): string {

		$h = '<div id="proof-list">';

			$h .= '<div class="'.self::getListClass(check: FALSE, state: TRUE, target: FALSE, write: FALSE).'">';

				$h .= $this->getListHead('todo', FALSE, NULL);

				$period = NULL;

				foreach($cProof as $eProof) {

					if($eProof->getDepositMonth() !== $period) {
						$period = $eProof->getDepositMonth();
						$h .= $this->getPeriodTitle($period, deposited: TRUE);
					}

					$h .= $this->getMineRow($eProof, $acceptStorage);

				}

			$h .= '</div>';

			$h .= \util\TextUi::pagination($page, $nPage);

		$h .= '</div>';

		return $h;

	}

	public function getMineRow(Proof $eProof, bool $acceptStorage): string {

		$reading = $eProof->isReading() ?
			' data-reading="'.$eProof['id'].'" onrender="ProofList.watch(this, \''.\structure\StructureUi::urlConnected('/proof/mine:checkReadingList').'\')"' :
			'';

		$h = '<div class="util-table-row util-table-stack-lead" id="proof-row-'.$eProof['id'].'"'.$reading.'>';
			$h .= '<div class="proof-list-icon util-table-stack-lead-cell">'.self::getIcon($eProof['type'], $eProof['files']).'</div>';
			$h .= '<div class="proof-list-what">';
				$h .= self::getOriginMark($eProof);
				$h .= '<a href="'.self::urlMineProof($eProof).'" class="proof-name util-list-subject">'.encode(self::getName($eProof)).'</a>';
				if(self::hasFileNameApart($eProof)) {
					$h .= '<div class="util-annotation util-table-stack-table-only">'.encode($eProof['fileName']).'</div>';
				}
			$h .= '</div>';
			$h .= '<div class="proof-list-state"><div>'.$this->getMineState($eProof).'</div></div>';
			$h .= '<div class="proof-list-document-date">'.(($eProof['date'] === NULL) ? self::getMissing($eProof) : \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE)).'</div>';
			$h .= '<div class="proof-list-date util-table-stack-table-only">'.\util\DateUi::numeric($eProof['createdAt'], \util\DateUi::DATE).'</div>';
			$h .= '<div class="proof-list-amount text-end util-table-veil util-table-stack-action util-table-stack-action-strong">'.(($eProof['amount'] === NULL) ? self::getMissing($eProof) : \util\TextUi::money($eProof['amount'], $eProof->getCurrency())).'</div>';
			$h .= '<div class="proof-list-gear text-end util-table-stack-action util-table-stack-action-below">'.$this->getMineGear($eProof, $acceptStorage, 'list').'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'état que le déposant suit (DM-3), sans le dossier ni ce à quoi le justificatif est rapproché.
	 * Rangé l'emporte, comme dans `ProofLib::getTab()` : un dossier dit que la comptabilité l'a traité.
	 */
	protected function getMineState(Proof $eProof): string {

		if($eProof['folder'] !== NULL or $eProof['customFolder']->notEmpty()) {
			return '<span class="badge badge-neutral">'.s("Rangé").'</span>';
		}

		if($eProof['isAttached']) {
			return '<span class="badge badge-success">'.s("Rapproché").'</span>';
		}

		if($eProof->isBankStatement() and $eProof['bankImport']->notEmpty()) {
			return '<span class="badge badge-neutral">'.s("Importé").'</span>';
		}

		return '<span class="badge badge-info">'.s("Nouveau").'</span>';

	}

	/**
	 * La roue d'un dépôt que son déposant peut encore retirer. « Supprimer » se confirme : la comptabilité
	 * le garde dans sa corbeille quand l'offre conserve les fichiers, et sinon il disparaît (Q4).
	 */
	protected function getMineGear(Proof $eProof, bool $acceptStorage, string $origin): string {

		if($eProof->assertDeleteDeposit() === FALSE) {
			return '';
		}

		$confirm = $acceptStorage ?
			s("Voulez-vous vraiment supprimer ce justificatif ?") :
			s("Ce justificatif sera supprimé définitivement. Voulez-vous vraiment le supprimer ?");

		$h = '<a data-ajax="'.\structure\StructureUi::urlConnected('/proof/mine:doDelete').'" post-id="'.$eProof['id'].'" post-origin="'.$origin.'" class="dropdown-item" data-confirm="'.$confirm.'" data-waiter="'.s("Suppression en cours...").'">'.s("Supprimer").'</a>';

		return \main\DesignUi::getGear($h, s("Justificatif"));

	}

	/**
	 * La fiche d'un dépôt pour son déposant (DM-11), en lecture : ni tiers, ni dossier, ni
	 * rapprochements, et seulement les valeurs que la lecture a rendues.
	 */
	public function getMineReadHeader(Proof $eProof, bool $acceptStorage): string {

		$h = '<div id="proof-read-header">';
			$h .= \main\DesignUi::getPageHeader(
				'<span class="proof-name">'.encode(self::getName($eProof)).'</span>',
				state: $this->getMineState($eProof),
				back: self::urlMine(),
				settings: $this->getMineGear($eProof, $acceptStorage, 'read')
			);
		$h .= '</div>';

		return $h;

	}

	public function getMineRead(Proof $eProof): string {

		$reading = $eProof->isReading() ?
			' data-reading="'.\structure\StructureUi::urlConnected('/proof/mine:checkReading').'&id='.$eProof['id'].'" onrender="ProofRead.watch()"' :
			'';

		$h = '<div class="util-block stick-xs" id="proof-read-presentation"'.$reading.'>';
			$h .= '<dl class="util-presentation util-presentation-2">';

				if($eProof->isReading()) {
					$h .= '<dt>'.s("Statut").'</dt>';
					$h .= '<dd>'.\Asset::icon('hourglass-split', ['class' => 'color-accounting util-animate-turn']).' '.s("Lecture en cours").'</dd>';
				}

				// Un document de dossier ne règle rien tant qu'on ne le rattache pas : son sens ne dit alors rien (DO-2)
				if($eProof['folder'] === NULL or $eProof['isAttached']) {
					$h .= '<dt>'.s("Sens").'</dt>';
					$h .= '<dd>'.self::p('direction')->values[$eProof['direction']].'</dd>';
				}

				if($eProof['date'] !== NULL) {
					$h .= '<dt>'.s("Date").'</dt>';
					$h .= '<dd>'.\util\DateUi::numeric($eProof['date'], \util\DateUi::DATE).'</dd>';
				}

				if($eProof['amount'] !== NULL) {
					$h .= '<dt>'.s("Montant").'</dt>';
					$h .= '<dd>'.\util\TextUi::money($eProof['amount'], $eProof->getCurrency()).($eProof->hasNatureProperty('vatByRate') ? ' <span class="util-annotation">'.s("TTC").'</span>' : '').'</dd>';
				}

				// Le reste à régler d'un relevé de versements est le versé, le brut moins ce que la plateforme retient,
				// celui d'un bulletin de paie le net payé au salarié
				if($eProof->isPayoutStatement()) {
					if($eProof['amountDueForPayment'] !== NULL) {
						$h .= '<dt>'.s("Versé").'</dt>';
						$h .= '<dd>'.\util\TextUi::money($eProof['amountDueForPayment'], $eProof->getCurrency()).'</dd>';
						$h .= '<dt>'.s("Frais et retenues").'</dt>';
						$h .= '<dd>'.\util\TextUi::money($eProof->getPayoutRetained(), $eProof->getCurrency()).'</dd>';
					}
				} else if($eProof->isPayslip()) {
					if($eProof['amountDueForPayment'] !== NULL) {
						$h .= '<dt>'.s("Net payé").'</dt>';
						$h .= '<dd>'.\util\TextUi::money($eProof['amountDueForPayment'], $eProof->getCurrency()).'</dd>';
					}
				} else if($eProof['amountDueForPayment'] !== NULL and $eProof->hasNatureProperty('amountDueForPayment')) {
					$h .= '<dt>'.s("Reste à régler").'</dt>';
					$h .= '<dd>'.\util\TextUi::money($eProof['amountDueForPayment'], $eProof->getCurrency()).'</dd>';
				}

				if(self::hasFileNameApart($eProof)) {
					$h .= '<dt>'.s("Fichier").'</dt>';
					$h .= '<dd>'.encode($eProof['fileName']).'</dd>';
				}

			$h .= '</dl>';
		$h .= '</div>';

		$h .= '<div id="proof-read-preview">'.$this->getPreview($eProof, 'mine').'</div>';

		return $h;

	}

	/**
	 * La liste d'un onglet, dans l'ordre du tri choisi, les derniers dépôts en tête par défaut (R-45), en table du
	 * socle sous un intertitre par période (`getGroupTitle()`). Le rang ouvre la fiche, qui porte les gestes. Sans le
	 * droit d'écrire, la liste perd la case de la barre (L1).
	 *
	 * Un dépôt ne s'insère à sa place que dans la liste triée par défaut et sans recherche, `data-deposit`
	 * ne se pose donc que là : `DepositLib::getPosition()` place la ligne par jour de dépôt.
	 */
	public function getList(\Collection $cProof, string $tab, string $tabShown, array $tabs, int $page, float $nPage, \Search $search, bool $isDepositInline, bool $hasFolder, \Collection $cFolder, Folder $eFolder = new Folder(), bool $salesImport = FALSE, bool $tosFeature = FALSE, bool $readLocked = FALSE): string {

		$isFolder = in_array($tab, ProofLib::FOLDERS, TRUE);

		if($isDepositInline) {
			return ($tabShown === 'folders') ?
				$this->getFolderDeposit($tab, $eFolder, $salesImport, $tosFeature, $readLocked) :
				$this->getDeposit(FALSE, '<a href="'.\structure\StructureUi::urlProofs().'" class="btn btn-primary">'.s("Terminé").'</a>', salesImport: $salesImport, tosFeature: $tosFeature, readLocked: $readLocked);
		}

		if($cProof->empty()) {
			return $search->empty() ? $this->getEmpty($tab) : $this->getSearchEmpty($tabShown, $tabs, $search);
		}

		$write = $cProof->first()->canWrite();

		$h = '<div id="proof-list" data-tab="'.$tab.'"'.($eFolder->empty() ? '' : ' data-custom-folder="'.$eFolder['id'].'"').' data-page="'.$page.'" data-search="'.encode($search->get('text')).'" data-nature="'.encode($search->get('nature') ?? '').'" data-deposit-month="'.encode($search->get('deposit') ?? '').'" data-document-month="'.encode($search->get('document') ?? '').'" data-sort="'.encode($search->getSort()).'"'.(($tab === 'todo' and $page === 0 and $search->empty() and $search->getSort() === ProofLib::SORT_DEFAULT) ? ' data-deposit' : '').'>';

		$trash = ($tab === 'trash');
		$batch = ($write and $trash === FALSE);

		$h .= $this->getListTable($batch, $hasFolder);

			$h .= $this->getListTableHead($batch, $trash, $search, $tab, $eFolder);

			$deposited = Proof::isDepositSort($search->getSort());

			// Un dossier court sur des années sans se découper par exercice : ses intertitres sont des années (DO-7)
			$groups = [];

			foreach($cProof as $eProof) {

				$period = $eProof->getPeriod($search->getSort(), $isFolder);

				if($groups === [] or $groups[array_key_last($groups)]['period'] !== $period) {
					$groups[] = ['period' => $period, 'rows' => ''];
				}

				$groups[array_key_last($groups)]['rows'] .= $this->getRow($eProof, $write, $eProof['excerpt'], $tab);

			}

			foreach($groups as ['period' => $period, 'rows' => $rows]) {
				$h .= ($period === NULL) ? '' : $this->getGroupTitle($period, self::getPeriodName($period, $deposited), $batch, $batch);
				$h .= $this->getGroupRows($period, $batch, $rows);
			}

		$h .= '</table>';

		$h .= \util\TextUi::pagination($page, $nPage);

		if($batch) {
			$h .= $this->getBatch($tab, $page, $search, $eFolder, $cFolder);
		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La table d'une liste de justificatifs. `$batch` la lie à la barre de sélection. Sans rang rangé sur la page
	 * (`$hasFolder`), la colonne Dossier se masque (`proof.css`) : ses cellules restent, parce qu'une réponse
	 * redessine un rang sans savoir quelles colonnes sa liste montre.
	 */
	protected function getListTable(bool $batch, bool $hasFolder): string {

		return '<table class="tr-even util-table-stack util-list-cards util-list-cards-surface util-list-cards-value-regular util-table-stack-same-size'.($hasFolder ? '' : ' proof-list-no-folder').'"'.($batch ? ' data-batch="#batch-proof"' : '').'>';

	}

	/**
	 * L'en-tête trie la liste, sauf dans les vues « Achats », fusionnée sur deux sources, et « Immobilisations »,
	 * rangée par bien (`$search` nul). Son adresse est celle de l'onglet et non celle de la requête, la liste se
	 * rendant aussi en réponse d'une action, et elle repart de la première page. Le tri par dépôt, celui de « Nouveaux »,
	 * n'a pas de colonne : ses intertitres le disent. `$check` dit que les rangs portent la colonne de la case, que
	 * la corbeille n'a pas : la sienne porte « Restaurer » à la place du dossier.
	 */
	protected function getListTableHead(bool $check, bool $trash, ?\Search $search, string $tab, Folder $eFolder = new Folder()): string {

		$url = ($search === NULL) ? NULL : new ProofOmniboxUi()->getSearchUrl($tab, $search, $eFolder);
		$sort = fn(string $property, string $label, int $direction) => ($search === NULL) ? $label : $search->linkSort($property, $label, $direction, $url);

		$h = '<thead>';
			$h .= '<tr>';
				if($check) {
					$h .= '<th class="td-min-content"></th>';
				}
				$h .= '<th class="td-fill">'.$sort('name', s("Justificatif"), SORT_ASC).'</th>';
				$h .= '<th class="td-min-content proof-list-suggestion"></th>';
				$h .= '<th>'.$sort('date', s("Date"), SORT_DESC).'</th>';
				$h .= '<th class="text-end util-unit">'.$sort('amount', s("Montant"), SORT_DESC).'</th>';
				$h .= $trash ? '<th class="hide-sm-down"></th>' : '<th class="proof-list-folder">'.s("Dossier").'</th>';
				$h .= '<th class="td-min-content"></th>';
				$h .= '<th class="td-min-content"></th>';
			$h .= '</tr>';
		$h .= '</thead>';

		return $h;

	}

	/**
	 * L'intertitre d'une période de la liste, dans son propre `tbody`, qui porte la période : une réponse le retire
	 * quand la période se vide. `$check` dit que la table a la colonne de la case, `$batch` que l'intertitre y
	 * coche tout son groupe (`ProofList.toggleGroup()`).
	 */
	public function getGroupTitle(string $period, string $title, bool $check, bool $batch): string {

		$h = '<tbody class="tbody-group-head" id="proof-period-'.$period.'">';
			$h .= '<tr class="tr-title">';
				if($check) {
					$h .= '<td class="td-checkbox">';
						if($batch) {
							$h .= '<label>';
								$h .= new \util\FormUi()->inputCheckbox(NULL, '1', ['class' => 'batch-all', 'onclick' => 'ProofList.toggleGroup(this)']);
							$h .= '</label>';
						}
					$h .= '</td>';
				}
				// Les sept colonnes que la case laisse (`getListTableHead()`)
				$h .= '<td colspan="7">'.$title.'</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Les rangs d'une période, sous son intertitre (`getGroupTitle()`), ou seuls sous un tri sans intertitre
	 * (`$period` nul). Le dépôt insère un rang dans le groupe de son jour (`proof.v.php`).
	 */
	public function getGroupRows(?string $period, bool $batch, string $rows): string {

		return '<tbody class="tbody-group-sub"'.(($period === NULL) ? '' : ' id="proof-group-'.$period.'"').($batch ? ' '.\main\DesignUi::getListPress() : '').'>'.$rows.'</tbody>';

	}

	/**
	 * Les colonnes facultatives de la liste de « Mes justificatifs » (`proof.css`) : la case de la barre de
	 * sélection, le statut, et la dernière, qui dit la suppression à la corbeille. Sous 768 px, chaque
	 * rang devient une carte du socle (`util-table-stack-compact`) ; de 768 à 1599 px, la table laisse la date de
	 * dépôt, pour que le nom garde sa place (`proof.css`).
	 *
	 * La liste qui ne montre pas une colonne le dit au socle, qui la masque et ne la compte plus dans la carte.
	 * `$write` dit que ses rangs portent la cellule de la case. `$sort` dit que l'en-tête trie la liste
	 * (`getListHead()`) : le socle le garde dans la carte, en rangée de liens de tri (`util-table-stack-sort`).
	 */
	protected static function getListClass(bool $check, bool $state, bool $target, bool $write, bool $sort = FALSE): string {

		$class = 'util-table util-table-even util-table-hover util-table-sticky util-table-middle util-table-stack util-table-stack-compact util-list-cards proof-list';
		$class .= $sort ? ' util-table-stack-sort' : '';
		$class .= $check ? ' proof-list-with-check' : '';
		$class .= ($write and $check === FALSE) ? ' util-table-stack-hide-checkbox' : '';
		$class .= $state ? ' proof-list-with-state' : '';
		$class .= $target ? ' proof-list-with-target' : '';

		return $class;

	}

	/**
	 * La barre porte ce que la liste montre, comme la corbeille (`ProofListQuery`) : la réponse ne retire
	 * que les lignes qui en sortent. Ses entrées se montrent d'après les jetons des cases cochées
	 * (`getRowCheck()`) : « Rattacher » dès qu'une se rattache, avec le compte de celles qui le peuvent
	 * comme « Rapprocher » au rapprochement bancaire (`ReconciliateUi::getBatch()`), et la sortie d'un
	 * dossier prévient dès qu'une l'effacerait. « Rattacher » ne poste que les cases qui se rattachent,
	 * et non le formulaire : un justificatif coché sans proposition à rattacher serait compté parmi ceux
	 * qui ont changé depuis leur proposition (`SuggestionLib::attachBatch()`).
	 */
	protected function getBatch(string $tab, int $page, \Search $search, Folder $eFolder, \Collection $cFolder): string {

		$form = new \util\FormUi();

		$menu = $form->hidden('tab', $tab);
		$menu .= $form->hidden('customFolder', $eFolder);
		$menu .= $form->hidden('page', $page);
		$menu .= $form->hidden('search', $search->get('text'));
		$menu .= $form->hidden('nature', $search->get('nature') ?? '');
		$menu .= $form->hidden('deposit', $search->get('deposit') ?? '');
		$menu .= $form->hidden('document', $search->get('document') ?? '');
		$menu .= $form->hidden('sort', $search->getSort());

		// Au téléphone, la carte cache la case du rang et celle de l'intertitre hors de la sélection : la case de tête passe dans la barre.
		$menu .= '<label class="batch-item hide-md-up">'; // au bureau, chaque rang montre sa case et la barre n'a pas à tout cocher
			$menu .= $form->inputCheckbox(NULL, '1', ['class' => 'batch-all', 'oninput' => 'CheckboxField.all(document.qs(\'[data-batch="#batch-proof"]\'), this.checked, \'[name="batch[]"]:not(:disabled)\'); ProofList.changeSelection()']);
			$menu .= '<span>'.s("Tout sélectionner").'</span>';
		$menu .= '</label>';

		if($tab === 'todo') {
			$menu .= '<a data-ajax="'.\structure\StructureUi::urlProofs().':doAttachBatch" data-ajax-class="ProofListQuery" data-batch-test="attach" data-batch-contains="post" data-batch-not-contains="hide" class="batch-item" data-waiter="'.s("Rapprochement en cours...").'">';
				$menu .= \Asset::icon('hand-thumbs-up');
				$menu .= '<span>'.s("Rapprocher").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'attach', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
			$menu .= '</a>';
			$menu .= $this->getBatchTodo();
		}

		$url = \structure\StructureUi::urlProofs().':doUpdateFolderBatch';
		$item = fn(string $folder, string $label, string $attributes = '') => '<a data-ajax-submit="'.$url.'" data-ajax-target="#batch-proof-form" post-folder="'.$folder.'" class="dropdown-item"'.$attributes.'>'.$label.'</a>';

		$menu .= '<a data-dropdown="top-start" class="batch-item">';
			$menu .= \Asset::icon('folder');
			$menu .= '<span>'.s("Ranger dans").'</span>';
		$menu .= '</a>';
		$menu .= '<div class="dropdown-list">';
			$menu .= '<div class="dropdown-title">'.s("Ranger dans").'</div>';
			$menu .= $item('', s("Aucun"), ' data-batch-test="erasable" data-batch-contains="hide"');
			$menu .= $item('', s("Aucun"), ' data-batch-test="erasable" data-batch-not-contains="hide" data-confirm="'.self::getErasableConfirm().'"');
			$menu .= '<div class="dropdown-divider"></div>';
			foreach(self::getFolderChoices($cFolder) as $folder => $name) {
				if(in_array($folder, ProofLib::FOLDERS, TRUE)) {
					$menu .= $item($folder, encode($name));
				} else {
					$menu .= $item((string)$folder, encode($name), ' data-batch-test="erasable" data-batch-contains="hide"');
					$menu .= $item((string)$folder, encode($name), ' data-batch-test="erasable" data-batch-not-contains="hide" data-confirm="'.self::getErasableConfirm().'"');
				}
			}
			if(new Folder()->assertCreate()) {
				$menu .= '<div class="dropdown-divider"></div>';
				$menu .= '<a data-ajax-submit="'.\structure\StructureUi::urlConnected('/proof/folder:create').'" data-ajax-method="get" data-ajax-target="#batch-proof-form" class="dropdown-item">'.\Asset::icon('plus-circle').' '.s("Nouveau dossier…").'</a>';
			}
		$menu .= '</div>';

		return \util\BatchUi::group('batch-proof', $menu, title: s("Pour les justificatifs sélectionnés"), hide: 'ProofList.hideSelection()');

	}

	/**
	 * Les gestes de masse de Nouveaux (`BatchUi`), chacun ouvrant son panneau sur la sélection, qui juge ce qu'il fera
	 * de chaque justificatif. « Créer les écritures » est à plat, pour qui tient la comptabilité d'une structure qui a
	 * un exercice ouvert (`Proof::acceptBatchWriting()`). Au bureau, les corrections et la corbeille le sont aussi,
	 * chacune sous son nom : un menu « Modifier » ne dit pas ce qu'il fera (décidé le 2026-12-14). Au téléphone
	 * seulement, il les réunit, pour que la barre tienne sans défiler.
	 */
	protected function getBatchTodo(): string {

		$open = fn(string $url, string $class, string $content, string $attributes = '') => '<a data-ajax-submit="'.\structure\StructureUi::urlConnected($url).'" data-ajax-method="get" data-ajax-target="#batch-proof-form" class="'.$class.'"'.$attributes.'>'.$content.'</a>';

		$h = '';

		if(Proof::acceptBatchWriting(\structure\Structure::getConnected())) {
			$h .= $open('/proof/batch:writing', 'batch-item', \Asset::icon('journal-text').'<span>'.s("Créer les écritures").'</span>');
		}

		$h .= $open('/proof/batch:correct', 'batch-item hide-sm-down', \Asset::icon('person').'<span>'.s("Corriger le tiers").'</span>', ' post-property="thirdParty"');
		$h .= $open('/proof/batch:correct', 'batch-item hide-sm-down', \Asset::icon('tag').'<span>'.s("Corriger le type").'</span>', ' post-property="nature"');
		$h .= $open('/proof/batch:trash', 'batch-item hide-sm-down', \Asset::icon('trash').'<span>'.s("Mettre à la corbeille").'</span>');

		$h .= '<a data-dropdown="top-start" class="batch-item hide-md-up">'; // le CSS ne fait pas d'un bouton de la barre un rang d'un menu déroulant
			$h .= \Asset::icon('pencil');
			$h .= '<span>'.s("Modifier").'</span>';
		$h .= '</a>';
		$h .= '<div class="dropdown-list">';
			$h .= $open('/proof/batch:correct', 'dropdown-item', s("Corriger le tiers"), ' post-property="thirdParty"');
			$h .= $open('/proof/batch:correct', 'dropdown-item', s("Corriger le type"), ' post-property="nature"');
			$h .= '<div class="dropdown-divider"></div>';
			$h .= $open('/proof/batch:trash', 'dropdown-item', s("Mettre à la corbeille"));
		$h .= '</div>';

		return $h;

	}

	/** Ce que rappelle une sortie de dossier qui livrerait le fichier à l'effacement (DO-8). */
	public static function getErasableConfirm(): string {
		return s("Si vous le retirez du dossier, ce justificatif ne sera plus conservé, car sa durée de conservation, fixée par l'offre au moment de son dépôt, est passée. Son fichier sera effacé.");
	}

	/**
	 * La vue « Immobilisations » : la liste de « Rattachés », groupée par bien sous un intertitre qui mène à sa
	 * fiche. Un justificatif de deux biens y a deux rangs, que la réponse d'un geste redessine ensemble. La vue
	 * n'a pas de barre : la colonne de la case reste vide, comme dans les autres listes qui la montrent.
	 */
	public function getAssets(\Collection $cAsset, array $tabs, int $page, float $nPage, \Search $search): string {

		if($cAsset->empty()) {
			return $search->empty() ? $this->getEmpty('assets') : $this->getSearchEmpty('folders', $tabs, $search);
		}

		$write = $cAsset->first()['cProof']->first()->canWrite();

		$h = '<div id="proof-list" data-tab="assets" data-page="'.$page.'" data-search="'.encode($search->get('text')).'" data-nature="'.encode($search->get('nature') ?? '').'" data-deposit-month="'.encode($search->get('deposit') ?? '').'" data-document-month="'.encode($search->get('document') ?? '').'">';

		$h .= $this->getListTable(FALSE, FALSE);

			$h .= $this->getListTableHead($write, FALSE, NULL, 'assets');

			foreach($cAsset as $eAsset) {

				$rows = '';

				foreach($eAsset['cProof'] as $eProof) {
					$rows .= $this->getRow($eProof, $write, $eProof['excerpt'], 'assets');
				}

				$h .= $this->getGroupTitle('asset-'.$eAsset['id'], $this->getAssetName($eAsset), $write, FALSE);
				$h .= $this->getGroupRows('asset-'.$eAsset['id'], FALSE, $rows);

			}

		$h .= '</table>';

		$h .= \util\TextUi::pagination($page, $nPage);

		$h .= '</div>';

		return $h;

	}

	/**
	 * La vue « Achats » : justificatifs et factures électroniques reçues dans une seule liste, par date de
	 * dépôt ou de réception, sous un intertitre par mois (AC-3). Fusionnée sur deux sources, elle ne se trie
	 * pas autrement. Une facture se lit ici et se gère depuis sa fiche : son rang n'a ni case ni dossier.
	 */
	public function getPurchases(array $purchases, array $tabs, int $page, float $nPage, \Search $search, bool $write, \Collection $cFolder): string {

		if($purchases === []) {
			return $search->empty() ? $this->getEmpty('purchases') : $this->getSearchEmpty('folders', $tabs, $search);
		}

		$h = '<div id="proof-list" data-tab="purchases" data-page="'.$page.'" data-search="'.encode($search->get('text')).'" data-nature="'.encode($search->get('nature') ?? '').'" data-deposit-month="'.encode($search->get('deposit') ?? '').'" data-document-month="'.encode($search->get('document') ?? '').'">';

		$h .= $this->getListTable($write, FALSE);

			$h .= $this->getListTableHead($write, FALSE, NULL, 'purchases');

			// Le mois range aussi les factures reçues, qu'on ne dépose pas
			$groups = [];

			foreach($purchases as $purchase) {

				$period = substr($purchase['createdAt'], 0, 7);

				if($groups === [] or $groups[array_key_last($groups)]['period'] !== $period) {
					$groups[] = ['period' => $period, 'rows' => ''];
				}

				$groups[array_key_last($groups)]['rows'] .= ($purchase instanceof Proof) ?
					$this->getRow($purchase, $write, $purchase['excerpt'], 'purchases') :
					$this->getInvoicingRow($purchase, $write);

			}

			foreach($groups as ['period' => $period, 'rows' => $rows]) {
				$h .= $this->getGroupTitle($period, self::getPeriodName($period, deposited: FALSE), $write, $write);
				$h .= $this->getGroupRows($period, $write, $rows);
			}

		$h .= '</table>';

		$h .= \util\TextUi::pagination($page, $nPage);

		if($write) {
			$h .= $this->getBatch('purchases', $page, $search, new Folder(), $cFolder);
		}

		$h .= '</div>';

		return $h;

	}

	/** Le rang d'une facture reçue, aux colonnes d'un justificatif (`getRowCells()`), case, suggestion, dossier et roue vides. */
	protected function getInvoicingRow(\invoicing\Invoicing $eInvoicing, bool $check): string {

		$url = \invoicing\InvoicingUi::url($eInvoicing);

		$h = '<tr id="proof-invoicing-'.$eInvoicing['id'].'" class="util-table-row-open">';
			if($check) {
				$h .= '<td class="td-checkbox"></td>';
			}
			$h .= '<td class="util-list-subject">';
				$h .= '<div class="util-text-ellipsis">'.$this->getInvoicingName($eInvoicing).'</div>';
				$h .= '<div class="util-annotation">'.s("Facture électronique reçue").'</div>';
			$h .= '</td>';
			$h .= '<td class="td-min-content proof-list-suggestion"></td>';
			$h .= '<td class="td-min-content" data-label="'.s("Date").'">'.(($eInvoicing['date'] === NULL) ? \util\TextUi::none() : \util\DateUi::numeric($eInvoicing['date'], \util\DateUi::DATE)).'</td>';
			// Le montant ouvre le rang et en prend l'anneau (component.css). Le chevron reste une icône : un lien de plus
			// vers la même facture ferait un second arrêt de Tab.
			$h .= '<td class="text-end td-min-content util-table-stack-action util-table-stack-action-text util-table-stack-action-open"><a href="'.$url.'"><b>'.\util\TextUi::money($eInvoicing['priceIncludingVat']).'</b></a></td>';
			$h .= '<td class="td-min-content proof-list-folder"></td>';
			$h .= '<td class="td-min-content"></td>';
			$h .= '<td class="td-min-content util-table-stack-action">'.\Asset::icon('chevron-right').'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * L'en-tête de « Mes justificatifs », qui ne trie pas sa liste (`$search` nul). Dans la carte, un en-tête qui
	 * trie reste en rangée de liens de tri (`util-table-stack-sort`), où seules ses colonnes triées se lisent.
	 */
	protected function getListHead(string $tab, bool $write, ?\Search $search, Folder $eFolder = new Folder()): string {

		$url = ($search === NULL) ? NULL : new ProofOmniboxUi()->getSearchUrl($tab, $search, $eFolder);
		$sort = fn(string $property, string $label, int $direction) => ($search === NULL) ? $label : $search->linkSort($property, $label, $direction, $url);

		$h = '<div class="util-table-head"'.(($search === NULL) ? '' : ' data-label="'.s("Trier par").'"').'>';
			if($write) {
				$h .= '<div class="proof-list-check util-table-stack-table-only"></div>';
			}
			$h .= '<div class="util-table-stack-table-only"></div>';
			$h .= '<div>'.$sort('name', s("Justificatif"), SORT_ASC).'</div>';
			$h .= '<div class="proof-list-state util-table-stack-table-only"></div>';
			$h .= '<div>'.$sort('date', s("Date"), SORT_DESC).'</div>';
			$h .= '<div class="proof-list-date">'.$sort('createdAt', s("Date de dépôt"), SORT_DESC).'</div>';
			$h .= '<div class="text-end util-table-veil">'.$sort('amount', s("Montant"), SORT_DESC).'</div>';
			if($write) {
				$h .= '<div class="proof-list-target util-table-stack-table-only">'.s("Suppression").'</div>';
			}
			$h .= '<div class="util-table-stack-table-only"></div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'intertitre d'une période de « Mes justificatifs », rangée par mois de dépôt (`getPeriodName()`).
	 */
	public function getPeriodTitle(string $period, bool $deposited): string {

		return '<div class="util-table-title" id="proof-period-'.$period.'">'.self::getPeriodName($period, $deposited).'</div>';

	}

	/**
	 * Le nom d'une période, selon ce qui range la liste : une année, un mois, un jour, ou les documents sans date.
	 * `$deposited` dit que la période est celle du dépôt, que l'intertitre nomme pour qu'on ne la prenne pas
	 * pour la date du document.
	 */
	public static function getPeriodName(string $period, bool $deposited): string {

		if($deposited) {
			return match(strlen($period)) {
				4 => s("Déposés en {year}", ['year' => $period]),
				7 => s("Déposés en {month}", ['month' => \util\DateUi::textual($period.'-01', \util\DateUi::MONTH_YEAR)]),
				10 => s("Déposés le {date}", ['date' => \util\DateUi::textual($period, \util\DateUi::DATE)]),
			};
		}

		return match(strlen($period)) {
			0 => s("Sans date"),
			4 => $period,
			7 => mb_ucfirst(\util\DateUi::textual($period.'-01', \util\DateUi::MONTH_YEAR)),
		};

	}

	/**
	 * Le rang d'un justificatif, qui ouvre sa fiche, et dont la roue porte les gestes de la fiche (`getRowGear()`). Il lit ce que
	 * `ProofLib::fillList()` pose. Une réponse le redessine par ses cellules (`getRowCells()`) : le cadriciel ne
	 * remplace pas un `tr` entier, qu'il lit hors de toute table.
	 */
	public function getRow(Proof $eProof, bool $write, ?array $excerpt = NULL, ?string $tab = NULL): string {

		return '<tr id="proof-row-'.$eProof['id'].'" class="util-table-row-open">'.$this->getRowCells($eProof, $write, $excerpt, $tab).'</tr>';

	}

	/**
	 * Les cellules d'un rang, aux colonnes de `getListTableHead()`, toutes rendues, vides au besoin, parce qu'une réponse
	 * redessine le rang sans savoir quelles colonnes sa liste montre (`$tab` nul). La case, dès qu'on écrit sur un
	 * justificatif actif, reste vide en vue « Immobilisations », qui n'a pas de barre ; la corbeille n'en a pas et
	 * porte « Restaurer » à la place du dossier, et pas de roue. La flamme d'une suggestion de rapprochement a sa colonne, avant la
	 * date au bureau, et dans la carte sur la rangée du nom, devant le montant (`proof.css`).
	 *
	 * Sous le nom, la ligne grise ne se lit qu'au bureau, comme la nature et le tiers de la carte d'une facture.
	 * Ce qui la remplace reste dans la carte : la lecture en cours ou manquée, l'extrait d'une recherche. La cellule
	 * du nom porte aussi le guet de la lecture : le cadriciel relance `onrender` sur ce qu'il redessine.
	 */
	public function getRowCells(Proof $eProof, bool $write, ?array $excerpt, ?string $tab): string {

		$url = self::url($eProof);
		$trash = ($eProof['status'] === Proof::DELETED);

		$h = '';

		if($write and $trash === FALSE) {
			$h .= '<td class="td-checkbox">'.(($tab === 'assets') ? '' : $this->getRowCheck($eProof)).'</td>';
		}

		$reading = $eProof->isReading() ?
			' data-reading="'.$eProof['id'].'" onrender="ProofList.watch(this, \''.\structure\StructureUi::urlConnected('/proof/index:checkReading').'\')"' :
			'';

		$state = $this->getReadingState($eProof);

		$h .= '<td class="util-list-subject proof-list-subject td-fill"'.$reading.'>';

			$h .= '<div class="util-text-ellipsis proof-list-name">'.encode(self::getTitle($eProof)).'</div>';

			if($state !== '') {
				$h .= $state;
			} else if($excerpt !== NULL) {
				$h .= $this->getExcerpt($excerpt);
			} else {
				$h .= $this->getRowAnnotation($eProof, $write);
			}

			if($trash) {
				// Cité à la corbeille, il n'a pas de date de purge (`ProofLib::fillPurgeDates()`) : sa fiche dit
				// qu'une écriture repose sur lui (`getReadBlocks()`) et la montre (`getLinks()`)
				$h .= '<div class="util-annotation">'.($eProof['documented'] ? s("Pas de suppression définitive") : s("Suppression définitive le {value}", \util\DateUi::numeric($eProof['purgeDate'], \util\DateUi::DATE))).'</div>';
			}

			$h .= $this->getMatchState($eProof);

		$h .= '</td>';

		// Le nœud de la flamme se remplit aussi par la réponse d'un geste qui change la répartition
		// (`ReconciliateUi::getRefresh()`), qui le réécrit en entier : le panier de la vente à créer se pose à côté,
		// pas dedans. Vides, la flamme et le panier laissent la carte taire la colonne (`proof.css`)
		$h .= '<td class="td-min-content proof-list-suggestion"><div class="proof-list-marks">';

			if($state === '' and $eProof->isTodo()) {
				$h .= '<span id="reconciliate-tag-proof-'.$eProof['id'].'">'.self::getReconciliateState($eProof, $eProof['reconciliateWaiting']).'</span>';
			}

			if($eProof['saleCreate']) {
				$h .= \bank\CashflowUi::getStateIcon(self::url($eProof).'#proof-sale', 'basket', 'var(--commercialisation)', s("Vente à créer"));
			}

		$h .= '</div></td>';

		$h .= '<td class="td-min-content" data-label="'.s("Date").'">'.(($eProof['date'] === NULL) ? self::getMissing($eProof) : \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE)).'</td>';

		// Le montant ouvre le rang et en prend l'anneau (component.css). Un justificatif sans montant laisse ce rôle au
		// chevron, qui devient alors le seul lien du rang.
		$h .= '<td class="text-end td-min-content util-table-stack-action util-table-stack-action-text'.(($eProof['amount'] === NULL) ? '' : ' util-table-stack-action-open').'">';
			if($eProof['amount'] !== NULL) {
				$h .= '<a href="'.$url.'"><b>'.\util\TextUi::money($eProof['amount'], $eProof->getCurrency()).'</b></a>';
			} else {
				$h .= self::getMissing($eProof);
			}
		$h .= '</td>';

		if($trash) {

			$h .= '<td class="td-min-content hide-sm-down">';
				if($eProof->assertRestore()) {
					$h .= '<a '.attrs($this->getRestoreAttributes($eProof) + ['class' => 'btn btn-sm btn-outline-primary']).'>'.s("Restaurer").'</a>';
				}
			$h .= '</td>';

		} else {

			$folder = $this->getFolderLink($eProof, $write);

			$h .= '<td class="td-min-content proof-list-folder"'.(($folder === '') ? '' : ' data-label="'.s("Dossier").'"').'>'.$folder.'</td>';

		}

		$gear = $trash ? '' : $this->getRowGear($eProof, $write);

		$h .= '<td class="td-min-content'.(($gear === '') ? '' : ' util-table-stack-action').'">'.$gear.'</td>';

		// Au téléphone, le glissé du rang découvre « Écritures » et le dossier
		if($trash === FALSE) {
			$h .= \main\DesignUi::getListSwipe($this->getRowSwipe($eProof, $write));
		}

		$h .= '<td class="td-min-content util-table-stack-action">'.(($eProof['amount'] === NULL) ? '<a href="'.$url.'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>' : \Asset::icon('chevron-right')).'</td>';

		return $h;

	}

	/**
	 * Les gestes de la roue d'un rang : ceux de la fiche (`getGestures()`), mêmes droits et mêmes libellés, dans
	 * l'ordre demandé le 2026-12-05. Qui n'écrit pas n'y trouve que la suppression de son dépôt. Un geste refusé n'a
	 * pas d'entrée, comme sur la fiche (`getReadActions()`). Le dossier y est la saisie rapide de la fiche, dont la
	 * réponse recharge la liste.
	 */
	public function getRowGestures(Proof $eProof, bool $write): array {

		$gestures = $this->getGestures($eProof, $eProof['acceptStorage'], 'list');

		$rowGestures = [];

		foreach($write ? ['download', 'correct', 'rename', 'folder', 'delete'] : ['delete'] as $key) {

			if(isset($gestures[$key]) and $gestures[$key]['disabled'] === FALSE) {
				$rowGestures[$key] = $gestures[$key];
			}

		}

		return $rowGestures;

	}

	/** La roue d'un rang, à toutes les largeurs, la corbeille séparée des autres gestes (`getRowGestures()`). */
	protected function getRowGear(Proof $eProof, bool $write): string {

		$items = '';

		foreach($this->getRowGestures($eProof, $write) as $key => $gesture) {

			if($key === 'delete' and $items !== '') {
				$items .= '<div class="dropdown-divider"></div>';
			}

			$items .= '<a '.attrs($gesture['attributes'] + ['class' => 'dropdown-item']).(($gesture['quick'] === NULL) ? '' : ' '.$gesture['quick']).'>'.$gesture['label'].'</a>';

		}

		if($items === '') {
			return '';
		}

		return \main\DesignUi::getGear($items, encode(self::getTitle($eProof)), 'btn-sm');

	}

	/**
	 * Les gestes du glissé d'un rang, au téléphone (demandé le 2026-12-05) : la création des écritures quand la liste
	 * sait qu'elle est ouverte (`WritingLib::fillWritable()`), comme le glissé d'une opération bancaire, puis le
	 * dossier. Ce sont les gestes de la fiche (`getGestures()`) : un geste qu'elle ne propose pas n'a pas de bouton,
	 * et qui n'écrit pas n'en a aucun. Le plateau, étroit, dit « Ranger » là où la roue et la fiche disent « Ranger dans
	 * un dossier » (demandé le 2026-12-05).
	 */
	public function getRowSwipeGestures(Proof $eProof, bool $write): array {

		if($write === FALSE) {
			return [];
		}

		$gestures = array_intersect_key($this->getGestures($eProof, $eProof['acceptStorage'], 'list'), ['writing' => TRUE, 'folder' => TRUE]);

		if(isset($gestures['folder']) and $eProof['folder'] === NULL and $eProof['customFolder']->empty()) {
			$gestures['folder']['label'] = s("Ranger");
		}

		return $gestures;

	}

	/**
	 * Le plateau du glissé d'un rang (`getRowSwipeGestures()`) : « Écritures », comme sur une opération bancaire, puis
	 * le dossier au bord, qu'il découvre en premier. Un rang sans geste ne glisse pas.
	 */
	protected function getRowSwipe(Proof $eProof, bool $write): string {

		$gestures = $this->getRowSwipeGestures($eProof, $write);

		$h = '';

		if(isset($gestures['writing'])) {
			$h .= \main\DesignUi::getListSwipeAction('plus-lg', s("Écritures"), 'success', attrs($gestures['writing']['attributes']));
		}

		if(isset($gestures['folder'])) {
			$h .= \main\DesignUi::getListSwipeAction($gestures['folder']['icon'], $gestures['folder']['label'], 'secondary', $gestures['folder']['quick']);
		}

		return $h;

	}

	/**
	 * La ligne grise sous le nom : la marque d'origine et les cibles qui s'appuient sur le justificatif
	 * (`getRowLinks()`), puis sa nature, le tiers et le nom du fichier quand le nom affiché ne les porte pas, ses
	 * pages et la perte de son fichier. Le tiers n'y est pas un lien : le rang entier ouvre la fiche.
	 */
	protected function getRowAnnotation(Proof $eProof, bool $write): string {

		$marks = self::getOriginMark($eProof);

		$notes = $write ? $this->getRowLinks($eProof) : [];

		if($eProof->hasValues()) {
			$notes[] = encode(self::getNatureDirection($eProof));
		}

		if(self::hasThirdPartyApart($eProof)) {
			$notes[] = self::getThirdPartyLabel($eProof);
		}

		if(self::getTitle($eProof) !== $eProof['fileName']) {
			$notes[] = encode($eProof['fileName']);
		}

		if($eProof['files'] > 1) {
			$notes[] = self::getPages($eProof['files']);
		}

		if($eProof->isErased()) {
			$notes[] = s("Justificatif non conservé");
		}

		if($marks === '' and $notes === []) {
			return '';
		}

		return '<div class="util-annotation util-text-ellipsis util-table-stack-table-only">'.$marks.implode(' · ', $notes).'</div>';

	}

	/**
	 * L'immobilisation et l'emprunt qui s'appuient sur le justificatif, chacun en lien vers sa fiche, nommé à côté de
	 * son icône pour se lire aussi au doigt. Ses rapprochements ne s'y montrent pas, sa fiche les donne (`getLinks()`,
	 * le 2026-11-30), avec les écritures qui portent sa pièce sans lui être rattachées.
	 */
	protected function getRowLinks(Proof $eProof): array {

		$links = [];

		foreach($eProof['cProofAsset'] as $eProofAsset) {
			$links[] = \Asset::icon('house-door').' <a href="'.AssetUi::urlAsset($eProofAsset['asset']).'">'.encode($eProofAsset['asset']['description']).'</a>';
		}

		if($eProof['eLoan']->notEmpty()) {
			$links[] = \Asset::icon('bank2').' <a href="'.\loan\LoanUi::url($eProof['eLoan']).'">'.encode($eProof['eLoan']['name']).'</a>';
		}

		return $links;

	}

	/**
	 * La case de la barre de sélection, sur tout justificatif qu'on peut ranger. Ses jetons disent à la
	 * barre ce que la sélection permet (`getBatch()`) : se rattacher à sa seule proposition, et perdre son
	 * fichier en sortant de son dossier. Un justificatif qu'on ne range pas garde sa cellule, vide.
	 */
	protected function getRowCheck(Proof $eProof): string {

		if($eProof->assertFolder() === FALSE) {
			return '';
		}

		$tokens = array_keys(array_filter([
			'attach' => $eProof->assertAttachSuggestion(),
			'erasable' => $eProof['isErasableOutsideFolder'],
		]));

		$h = '<label>';
			$h .= new \util\FormUi()->inputCheckbox('batch[]', $eProof['id'], ['oninput' => 'ProofList.changeSelection()', 'data-batch' => implode(' ', $tokens)]);
		$h .= '</label>';

		return $h;

	}

	/**
	 * Le dossier d'un justificatif rangé, et rien sur un autre : « Ranger dans » de la barre ou de la fiche le
	 * range. Qui peut ranger ouvre le choix du dossier sur le rang, « Aucun » compris, qui sort du dossier.
	 */
	protected function getFolderLink(Proof $eProof, bool $write): string {

		if($eProof['folder'] !== NULL) {
			$folder = $eProof['folder'];
		} else if($eProof['customFolder']->notEmpty()) {
			$folder = 'customFolder';
		} else {
			return '';
		}

		if($write and $eProof->assertFolder()) {

			$h = '<a data-dropdown="bottom-start" class="proof-list-folder-link dropdown-toggle">'.\Asset::icon('folder').' '.self::getFolderName($folder, $eProof['customFolder']).'</a>';
			$h .= $this->getFolderMenu($eProof, $folder);

			return $h;

		}

		$url = new ProofOmniboxUi()->getUrl($folder, eFolder: $eProof['customFolder']);

		return '<a href="'.$url.'" class="proof-list-folder-link">'.\Asset::icon('archive').'</a>&nbsp;<a href="'.$url.'" class="proof-list-folder-link">'.self::getFolderName($folder, $eProof['customFolder']).'</a>';

	}

	/**
	 * Les dossiers où ranger un justificatif, les fixes puis ceux de la structure, que le menu d'un rang propose.
	 */
	protected function getFolderItems(\Collection $cFolder): array {
		return array_map(encode(...), self::getFolderChoices($cFolder));
	}

	/**
	 * Le choix posté tel quel au champ rapide du dossier, sans formulaire à valider. Seul un dossier
	 * fixe garde un fichier que son exercice laisserait effacer (DO-8) : tout autre choix le rappelle.
	 */
	protected function getFolderMenu(Proof $eProof, ?string $folder): string {

		$current = ($folder === 'customFolder') ? (string)$eProof['customFolder']['id'] : $folder;

		$item = function(string $value, string $label) use($eProof, $current): string {

			$confirm = ($eProof['isErasableOutsideFolder'] and in_array($value, ProofLib::FOLDERS, TRUE) === FALSE) ?
				' data-confirm="'.self::getErasableConfirm().'"' :
				'';

			return '<a data-ajax="'.\util\FormUi::getQuickUrl($eProof).'" data-ajax-class="ProofListQuery" post-structure="'.\structure\Structure::getConnected()['id'].'" post-id="'.$eProof['id'].'" post-property="folder" post-folder="'.$value.'" post-origin="list" class="dropdown-item'.(($value === $current) ? ' selected' : '').'"'.$confirm.'>'.$label.'</a>';

		};

		$h = '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.s("Ranger dans").'</div>';
			if($folder !== NULL) {
				$h .= $item('', s("Aucun"));
				$h .= '<div class="dropdown-divider"></div>';
			}
			foreach($this->getFolderItems($eProof['cFolder']) as $value => $label) {
				$h .= $item((string)$value, $label);
			}
			if(new Folder()->assertCreate()) {
				$h .= '<div class="dropdown-divider"></div>';
				$h .= '<a href="'.\structure\StructureUi::urlConnected('/proof/folder:create').'&ids[]='.$eProof['id'].'" class="dropdown-item">'.\Asset::icon('plus-circle').' '.s("Nouveau dossier…").'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function getListDate(Proof $eProof): string {

		if($eProof['date'] === NULL) {
			return '<span class="color-muted">'.s("Déposé le {value}", \util\DateUi::numeric($eProof->getDate(), \util\DateUi::DATE)).'</span>';
		}

		return \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE);

	}

	protected function getMatchState(Proof $eProof): string {

		$h = '';

		if($eProof['duplicateOf']->notEmpty()) {
			$h .= '<div class="color-warning font-sm">'.\Asset::icon('exclamation-triangle').' '.s("Doublon probable").'</div>';
		}

		if($eProof['invoicing']->notEmpty()) {
			$h .= '<div class="color-warning font-sm">'.\Asset::icon('exclamation-triangle').' '.s("Déjà reçue en facture électronique").'</div>';
		}

		return $h;

	}

	/**
	 * Sous le dossier de la fiche, l'emprunt créé depuis un justificatif du dossier Emprunts, ou le geste qui le
	 * crée. La valeur d'un `dd` est en gras et ses liens en prennent la couleur : le libellé et le geste restent en
	 * graisse normale, et le geste garde la couleur d'un lien, pour ne pas se lire comme le nom d'un emprunt.
	 */
	protected function getLoanPresentation(Proof $eProof): string {

		if($eProof['loanLink'] === FALSE) {
			return '';
		}

		$h = '<div class="font-sm">';

			$h .= \Asset::icon('bank').' ';

			if($eProof['eLoan']->notEmpty()) {
				$h .= s("<detail>Justificatif de l'emprunt</detail> {value}", ['detail' => '<span class="util-presentation-detail">', 'value' => '<a href="'.\loan\LoanUi::url($eProof['eLoan']).'">'.encode($eProof['eLoan']['name']).'</a>']);
			} else {

				$h .= '<span class="util-presentation-detail">';
					$h .= s("Aucun emprunt n'est rattaché à ce justificatif.");
					if($eProof['loanCreate']) {
						$h .= ' <a data-ajax="'.\structure\StructureUi::urlConnected('/loan/reading:doCreateFromProof').'" post-proof="'.$eProof['id'].'" class="color-secondary">'.s("Créer l'emprunt depuis ce document").'</a>';
					}
				$h .= '</span>';

				if($eProof['loanTos']) {
					$h .= new \user\TosUi()->getFeature(\user\Tos::LOAN);
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La flamme d'un justificatif nouveau, à la couleur de l'indice, quand la page des rapprochements lui donne un
	 * paiement : elle mène à la suggestion de sa fiche. Rien sinon, l'onglet « Nouveaux » disant déjà ce qui reste à
	 * rapprocher. Le nœud qui la porte se remplit aussi par la réponse d'un geste (`ReconciliateUi::getRefresh()`).
	 *
	 * @param array{confidence: int, target: string}|null $waiting
	 */
	public static function getReconciliateState(Proof $eProof, ?array $waiting): string {

		if($waiting === NULL) {
			return '';
		}

		$color = 'var(--'.\preaccounting\ReconciliateUi::confidenceClass($waiting['confidence']).')';

		return \bank\CashflowUi::getStateIcon(self::url($eProof).'#proof-proposed', 'fire', $color, s("Rapprochement suggéré"));

	}

	protected function getReadingState(Proof $eProof): string {

		if($eProof->isReading()) {
			return '<div class="util-annotation">'.\Asset::icon('hourglass-split', ['class' => 'util-animate-turn']).' '.s("Lecture en cours").'</div>';
		}

		if($eProof->isUnreadable()) {
			return '<div class="util-annotation">'.s("N'a pas pu être lu").'</div>';
		}

		return '';

	}

	public static function getRowSelector(Proof $eProof): string {
		return '#proof-row-'.$eProof['id'];
	}

	protected static function getAssetLabel(Asset $eProofAsset): string {
		return \asset\AssetUi::getIcon($eProofAsset['asset']).' <a href="'.AssetUi::urlAsset($eProofAsset['asset']).'">'.s("Immobilisation {value}", encode($eProofAsset['asset']['description'])).'</a>';
	}

	public static function urlLink(Cashflow|Cash|Operation $eLink): string {

		return match($eLink::class) {
			Cashflow::class => \bank\CashflowUi::url($eLink['cashflow']),
			Cash::class => \cash\CashUi::getUrl($eLink['cash']),
			Operation::class => self::urlOperationGroup($eLink['eFinancialYear'], $eLink['hash']),
		};

	}

	public static function urlOperationGroup(\financialYear\FinancialYear $eFinancialYear, string $hash): string {
		return \structure\StructureUi::urlJournal(eFinancialYear: $eFinancialYear).'/livre-journal?hash='.$hash;
	}

	/**
	 * Ce qu'ajoute à son adresse un élément que le rapprochement manuel de la fiche ouvre (opération bancaire, ligne
	 * de caisse ou écritures) : sa page ramène à la fiche par sa flèche, au lieu de sa liste (2026-12-13). Le paramètre
	 * ne peut pas s'appeler `origin` : la réécriture des écrans de structure pose son propre `origin=internal`
	 * (main/main/conf/rewrite), qui recouvre celui du lien.
	 */
	public static function getOriginQuery(Proof $eProof): string {
		return 'proofOrigin='.$eProof['id'];
	}

	/**
	 * Où ramène la flèche d'une page ouverte depuis le rapprochement manuel (`CandidateLib::getProofOrigin()`) : la fiche,
	 * le rapprochement manuel ouvert et en vue, avec l'onglet, les recherches et les lignes cochées qu'on y avait
	 * laissés (le 2026-12-13).
	 */
	public static function urlOrigin(Proof $eProof): string {
		return self::url($eProof).'&attach=1&'.http_build_query($eProof['attachState']).'#proof-manual';
	}

	/**
	 * Les gestes sur un justificatif, que `getReadActions()` rend en disques sur la fiche et `getRowGear()` en roue sur
	 * le rang de la liste (`$origin` à `list`). Un geste éteint porte la
	 * raison qui l'interdit (`more`). Une saisie rapide porte sa chaîne d'attributs (`quick`), que
	 * `getQuickAttributes()` rend déjà assemblée. `group` sépare les gestes.
	 */
	public function getGestures(Proof $eProof, bool $acceptStorage, string $origin): array {

		$gesture = fn(string $group, string $label, string $icon, array $attributes, ?string $quick = NULL): array => [
			'label' => $label,
			'icon' => $icon,
			'group' => $group,
			'disabled' => FALSE,
			'more' => NULL,
			'attributes' => $attributes,
			'quick' => $quick,
		];

		$gestures = [];

		// La fiche et la liste savent si l'écriture est à créer (`WritingLib::fillWritable()`). Une écriture qui
		// porte déjà le numéro du justificatif s'atteint par sa ligne rattachée (R-53), sauf pour un échéancier,
		// qui en porte une par échéance écrite et garde la saisie de la suivante
		if(
			in_array($origin, ['proof', 'list'], TRUE) and
			$eProof->assertAttach() and
			($eProof['eOperationDocumented']->empty() or $eProof->isPaymentSchedule()) and
			$eProof['isWritable']
		) {
			$gestures['writing'] = $gesture('accounting', s("Créer les écritures comptables"), 'journal-text', ['href' => \structure\StructureUi::urlConnected('/journal/operation:create').'&proof='.$eProof['id']]);
		}

		if($eProof->assertComplete() or $eProof->assertModify()) {
			$gestures['correct'] = $gesture('main', s("Corriger"), 'pencil', ['href' => self::urlComplete($eProof, $origin)]);
		}

		if($eProof->assertRename()) {
			$gestures['rename'] = $gesture('main', s("Renommer"), 'input-cursor-text', ['href' => \structure\StructureUi::urlConnected('/proof/proof:updateName').'&id='.$eProof['id']]);
		}

		if($eProof->isErased() === FALSE) {
			$gestures['download'] = $gesture('main', s("Télécharger"), 'download', ['href' => self::urlDownload($eProof), 'data-ajax-download' => '']);
		}

		// Le champ rapide du dossier porte « Aucun » et prévient quand la sortie efface le fichier
		if($eProof->assertFolder()) {
			$eProof->setQuickAttribute('structure', \structure\Structure::getConnected()['id']);
			$label = ($eProof['folder'] === NULL and $eProof['customFolder']->empty()) ? s("Ranger dans un dossier") : s("Sortir du dossier");
			$gestures['folder'] = $gesture('main', $label, 'folder-symlink', [], $eProof->getQuickAttributes('folder'));
		}

		if($eProof->assertRestore()) {
			$gestures['restore'] = $gesture('main', s("Restaurer"), 'arrow-counterclockwise', $this->getRestoreAttributes($eProof));
		}

		$purgeRefusal = $eProof->getPurgeRefusal();

		if($eProof->assertPurge()) {
			$gestures['purge'] = $this->getPurgeGesture($eProof, $origin);
		} else if($purgeRefusal !== NULL) {
			$gestures['purge'] = $gesture('purge', s("Supprimer définitivement"), 'x-circle', []);
			$gestures['purge']['disabled'] = TRUE;
			$gestures['purge']['more'] = s("Une écriture repose sur ce justificatif");
		}

		$deleteRefusal = $eProof->getDeleteRefusal();

		if($eProof->assertDelete()) {
			$gestures['delete'] = $this->getDeleteGesture($eProof, $acceptStorage, $origin);
		} else if($deleteRefusal !== NULL) {
			$gestures['delete'] = $gesture('delete', $acceptStorage ? s("Mettre à la corbeille") : s("Supprimer"), 'trash', []);
			$gestures['delete']['disabled'] = TRUE;
			$gestures['delete']['more'] = match($deleteRefusal) {
				'documented' => s("Une écriture repose sur ce justificatif"),
				'attached' => $eProof->canWrite() ? s("Rapproché, annulez le rapprochement avant de le supprimer") : s("Rapproché par la structure, il ne se supprime plus"),
				'declared' => s("Déclaré dans la demande de remboursement de la {declaration}", ['declaration' => new \vat\RefundUi()->getDeclarationName($eProof['cDeclarationProof']->first()['declaration'])]),
			};
		}

		return $gestures;

	}

	/** La restauration d'un justificatif de la corbeille, depuis son rang (`getRowCells()`) ou sa fiche. */
	protected function getRestoreAttributes(Proof $eProof): array {

		return [
			'data-ajax' => \structure\StructureUi::urlConnected('/proof/proof:doRestore'),
			'post-id' => $eProof['id'],
			'data-waiter' => s("Restauration en cours..."),
		];

	}

	/**
	 * Avec la conservation des fichiers, le seul geste est la corbeille, confirmé par la phrase qui dit
	 * combien de jours le justificatif peut y être restauré ; la purge suit seule, ou est demandée depuis
	 * la corbeille (`getPurgeGesture()`). Sans elle, la suppression est immédiate et confirmée.
	 */
	protected function getDeleteGesture(Proof $eProof, bool $acceptStorage, string $origin): array {

		// Depuis la liste, la suppression poste ce que la liste montre (`ProofListQuery`), dont la réponse retire le rang
		$attributes = [
			'data-ajax' => \structure\StructureUi::urlConnected('/proof/proof:doDelete'),
			'data-ajax-class' => ($origin === 'list') ? 'ProofListQuery' : NULL,
			'post-id' => $eProof['id'],
			'post-origin' => $origin,
		];

		if($acceptStorage) {
			$label = s("Mettre à la corbeille");
			$attributes['data-confirm'] = s("Ce justificatif sera mis à la corbeille et supprimé définitivement au bout de {value} jours. Vous pourrez le restaurer d'ici là.", ProofSetting::TRASH_DAYS);
			$attributes['data-waiter'] = s("Mise à la corbeille en cours...");
		} else {
			$label = s("Supprimer");
			$attributes['data-confirm'] = s("Voulez-vous vraiment supprimer ce justificatif ?");
			$attributes['data-waiter'] = s("Suppression en cours...");
		}

		return ['label' => $label, 'icon' => 'trash', 'group' => 'delete', 'disabled' => FALSE, 'more' => NULL, 'attributes' => $attributes, 'quick' => NULL];

	}

	/**
	 * Le bouton de suppression de la fiche, rendu depuis le même geste que ses disques (`getDeleteGesture()`).
	 */
	protected function getDelete(Proof $eProof, bool $acceptStorage, string $origin, string $class): string {

		$gesture = $this->getDeleteGesture($eProof, $acceptStorage, $origin);

		return '<a '.attrs($gesture['attributes'] + ['class' => $class]).'>'.$gesture['label'].'</a>';

	}

	/**
	 * La suppression définitive d'un justificatif de la corbeille (R-46), qui ne se défait pas et se
	 * confirme donc.
	 */
	protected function getPurgeGesture(Proof $eProof, string $origin): array {

		$attributes = [
			'data-ajax' => \structure\StructureUi::urlConnected('/proof/proof:doPurge'),
			'post-id' => $eProof['id'],
			'post-origin' => $origin,
			'data-confirm' => s("Ce justificatif sera supprimé définitivement. Vous ne pourrez plus le restaurer."),
		];

		return ['label' => s("Supprimer définitivement"), 'icon' => 'x-circle', 'group' => 'purge', 'disabled' => FALSE, 'more' => NULL, 'attributes' => $attributes, 'quick' => NULL];

	}

	/**
	 * Une recherche vide dans l'onglet ouvert mène aux onglets où elle trouve quelque chose, que
	 * leurs compteurs signalaient sans qu'on les regarde. Un dossier et la vue « Immobilisations » sont
	 * sous l'onglet « Dossiers », qui est alors l'onglet ouvert et ne se propose pas.
	 */
	protected function getSearchEmpty(string $tabShown, array $tabs, \Search $search): string {

		$links = '';

		foreach($tabs as $tabFound => $count) {
			if($tabFound !== $tabShown and $count > 0) {
				$links .= '<a href="'.new ProofOmniboxUi()->getSearchUrl($tabFound, $search, tabFrom: $tabShown).'" class="btn btn-outline-primary">'.self::getTabName($tabFound).' '.\main\DesignUi::getCounter($count).'</a> ';
			}
		}

		return \main\DesignUi::getBlockEmpty(
			s("Aucun justificatif ne correspond à votre recherche"),
			($links !== '') ? s("Elle en trouve dans d'autres onglets.") : '',
			$links
		);

	}

	protected function getEmpty(string $tab): string {

		[$title, $text] = match($tab) {
			'todo' => [s("Aucun nouveau justificatif"), ''],
			'attached' => [s("Aucun justificatif rapproché"), s("Un justificatif rapproché d'une opération bancaire, d'une ligne de caisse ou d'une écriture se retrouve ici.")],
			'statements' => [s("Aucun relevé bancaire"), s("Vous retrouvez ici les relevés bancaires partis dans les imports de la banque.")],
			'trash' => [s("La corbeille est vide"), s("Les justificatifs dans la corbeille sont définitivement supprimés au bout de {value} jours. Vous pouvez les restaurer avant leur suppression définitive.", ProofSetting::TRASH_DAYS)],
			Proof::INSURANCE, Proof::PAYROLL, Proof::LOAN, Proof::LEASE, 'customFolder' => [s("Aucun justificatif dans ce dossier"), ''],
			'purchases' => [s("Aucun justificatif d'achat"), s("Un justificatif lu comme un achat, ou déposé ici, se retrouve avec vos factures électroniques reçues.")],
			'assets' => [s("Aucun justificatif pour vos immobilisations"), s("Un justificatif rapproché d'une immobilisation, ou d'une écriture qui la concerne, se retrouve ici.")],
		};

		return \main\DesignUi::getBlockEmpty($title, $text);

	}

	/**
	 * Le panneau de dépôt. Chaque fichier part par sa propre requête et a sa ligne dans la table, qui
	 * dit son état (`ProofDeposit`) : un refus ne retient pas les autres (CL-33). Au téléphone, deux
	 * grands choix remplacent la zone où glisser (P1). Ouvert depuis un dossier, il dit où il dépose (R-47).
	 */
	public function create(bool $acceptStorage, string $folder = '', Folder $eFolder = new Folder(), bool $salesImport = FALSE, bool $tosFeature = FALSE, bool $readLocked = FALSE): \Panel {

		return new \Panel(
			id: 'panel-proof-create',
			title: ($folder === '') ? s("Déposer des justificatifs") : s("Déposer dans {value}", self::getFolderName($folder, $eFolder)),
			body: $this->getDeposit($acceptStorage === FALSE, '<a onclick="Lime.Panel.closeLast()" class="btn btn-primary">'.s("Terminé").'</a>', $folder, $eFolder, $salesImport, $tosFeature, $readLocked),
			close: 'reload'
		);

	}

	/**
	 * La zone de dépôt d'un dossier vide, seule forme du dépôt de l'écran : un dossier qui porte des
	 * justificatifs dépose par le bouton de son titre. « Terminé » recharge le dossier, que les dépôts
	 * ne remplissent pas au fil de l'eau comme « Nouveaux ».
	 */
	public function getFolderDeposit(string $folder, Folder $eFolder = new Folder(), bool $salesImport = FALSE, bool $tosFeature = FALSE, bool $readLocked = FALSE): string {

		return '<div class="mt-2">'.$this->getDeposit(FALSE, '<a href="'.new ProofOmniboxUi()->getUrl($folder, eFolder: $eFolder).'" class="btn btn-primary">'.s("Terminé").'</a>', $folder, $eFolder, $salesImport, $tosFeature, $readLocked).'</div>';

	}

	/**
	 * La zone empile les fichiers reçus sous leur compte (`DropUi::getPile()`) et ne nomme que ceux à
	 * refaire, puis porte le justificatif photographié en cours et le pied où se termine le dépôt
	 * (`getDepositFoot()`).
	 *
	 * Sur un écran tactile, le sélecteur du système propose déjà la photo à côté des fichiers : « Prendre
	 * une photo » n'y paraît pas, et le choix des fichiers fait d'une image seule un justificatif en
	 * cours (`ProofDeposit.pick()`).
	 *
	 * `$salesImport` : le dépôt renvoie à l'import de ventes la vente faite ailleurs, qui n'est pas un
	 * justificatif (`ProofLib::hasSalesImport()`). Le renvoi mène à une autre page : il va sous la zone, en texte
	 * secondaire, et la zone garde le seul dépôt.
	 *
	 * `$tosFeature` : la dernière version des CGU n'est pas acceptée, et un dépôt qui se lit l'accepte
	 * (`TosLib::acceptOnFeature()`). La ligne qui le dit va sous la zone, dont la tête disparaît au téléphone.
	 *
	 * `$readLocked` : l'offre ne donne pas la lecture, et ce qui se dépose ici sera gardé sans être lu
	 * (`ReadLib::push()`). La phrase qui le dit va sous la zone, pour la même raison, avec la règle de
	 * conservation, et ce que l'offre Pilotage ajoute aux deux se lit ensuite dans un seul bloc.
	 */
	protected function getDeposit(bool $storageRule, string $done, string $folder = '', Folder $eFolder = new Folder(), bool $salesImport = FALSE, bool $tosFeature = FALSE, bool $readLocked = FALSE): string {

		$form = new \util\FormUi();

		$fileAttributes = fn(array $attributes) => $attributes + [
			'accept' => self::ACCEPT,
			'onchange' => 'ProofDeposit.choose(this)',
		];
		$input = fn(array $attributes) => $form->file('content', $fileAttributes($attributes + ['class' => 'hide']));

		['drop' => $text, 'paper' => $paper] = self::getFolderTexts($folder, $eFolder);

		// Un dépôt dans un dossier fixe ne se lit pas (DO-5), dans un dossier libre il se lit (DL-3), comme
		// celui de la vue « Achats », qui ne range rien (AC-4)
		$attributes = match($folder) {
			'' => '',
			'purchases' => ' data-purchase',
			default => ' data-folder="'.self::getDepositFolder($folder, $eFolder).'"',
		};
		$attributes .= in_array($folder, ProofLib::FOLDERS, TRUE) ? '' : ' data-read';

		// La vente faite ailleurs a son renvoi sous la zone : la tête dit que la zone reçoit les achats
		if($salesImport and $folder !== 'purchases') {
			$text = s("Glissez ici vos factures d'achat, vos tickets et vos avoirs");
		}

		$h = '<div id="proof-deposit"'.$attributes.' data-url="'.self::urlAction('doCreate').'" data-url-page="'.self::urlAction('doCreateFile').'" data-url-read="'.self::urlAction('doRead').'" data-max-files="'.ProofSetting::MAX_FILES.'" '.$this->getSendAttributes().'>';

			$camera = \Asset::icon('camera');
			$camera .= '<div>'.s("Prendre une photo").'</div>';
			$camera .= '<span>'.$paper.'</span>';
			$camera .= $input(['accept' => 'image/*', 'capture' => 'environment', 'onchange' => 'ProofDeposit.capture(this)']);

			$files = \Asset::icon('folder2-open');
			$files .= '<div>'.\main\DropUi::getChoose(s("Choisir des fichiers")).'</div>';
			$files .= '<span>'.s("PDF, photos du téléphone").'</span>';
			$files .= $input(['multiple' => 'multiple', 'onchange' => 'ProofDeposit.pick(this)']);

			$tiles = \main\DesignUi::getTileLink('label', $camera, 'proof-deposit-pointer').\main\DesignUi::getTileLink('label', $files, 'proof-deposit-choose');

			$h .= \main\DesignUi::getTiles($tiles, ['touch'], 'hide-md-up');

			$h .= \main\DropUi::open('ProofDeposit.drop(event, this)', 'util-drop-stacked');

				$h .= \main\DropUi::getHead($text, s("PDF, JPEG, PNG ou HEIC"), s("Choisir des fichiers"), $form, 'content', $fileAttributes(['multiple' => 'multiple', 'onchange' => 'ProofDeposit.pick(this)']), TRUE);
				$h .= \main\DropUi::getPile(
					['none' => s("Aucun justificatif déposé"), 'one' => s("{value} justificatif déposé", ['value' => '{value}']), 'many' => s("{value} justificatifs déposés", ['value' => '{value}'])],
					['one' => s("{value} en cours d'envoi", ['value' => '{value}']), 'many' => s("{value} en cours d'envoi", ['value' => '{value}'])]
				);
				$h .= \main\DropUi::getList();

				$h .= '<div class="proof-deposit-current hide">';
					$h .= \main\DesignUi::getTitle('h3', s("Justificatif en cours"));
					// La vignette qui ajoute une page reste la dernière : les pages s'insèrent avant elle
					$h .= \main\DesignUi::getPreviews(\main\DesignUi::getPreviewsAdd('camera', s("Ajouter une page"), $input(['accept' => 'image/*', 'capture' => 'environment', 'onchange' => 'ProofDeposit.capture(this)']), class: 'proof-deposit-next'));
					$h .= \main\DesignUi::getCallout('info', self::getLimit().' '.s("Terminez celui-ci pour photographier la suite dans un autre."), 'hide proof-deposit-full');
				$h .= '</div>';

				$h .= $this->getDepositFoot($done);

			$h .= '</div>';

			// Sous la zone, qui reste au dépôt, et sous les cases au téléphone, où la zone vide ne s'affiche pas. Le renvoi se
			// cache avec les cases pendant un justificatif en cours.
			if($salesImport) {
				$h .= '<p class="util-annotation mt-1 proof-deposit-help">'.$this->getSalesImport().'</p>';
			}

			if($tosFeature and in_array($folder, ProofLib::FOLDERS, TRUE) === FALSE) {
				$h .= new \user\TosUi()->getFeature(\user\Tos::PROOF);
			}

			if($readLocked and in_array($folder, ProofLib::FOLDERS, TRUE) === FALSE) {

				$content = s("Avec votre offre actuelle, vos justificatifs sont déposés sans être lus. Vous saisissez leur montant et leur date vous-même, depuis « Corriger » dans le menu de chaque justificatif.");
				if($storageRule) {
					$content .= ' '.$this->getStorageRuleManagement();
				}

				$h .= \main\DesignUi::getCallout('info', $content);

				$h .= $this->getDepositPilotage();

			} else if($storageRule) {
				$h .= \main\DesignUi::getCallout('info', $this->getStorageRule());
			}

			$h .= $this->getDepositTemplates();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le pied termine le dépôt : `$done` quand aucun justificatif n'est en cours, « Envoyer » sinon, et
	 * il compte alors les pages du justificatif en cours (`ProofDeposit.refresh()`), la pile comptant
	 * les justificatifs reçus.
	 *
	 * Au téléphone, il porte aussi le choix des fichiers, que la case du haut lui laisse au premier
	 * fichier : les deux gestes restent ensemble sous la pile. Au bureau, l'appel de la zone le porte.
	 */
	protected function getDepositFoot(string $done): string {

		// Au bureau, l'appel en tête de la zone porte ce bouton ; au téléphone l'appel disparaît, et le CSS ne
		// passe pas un bouton de la tête de la zone à son pied
		$more = new \util\FormUi()->fileButton('content', \main\DropUi::getChoose(s("Choisir des fichiers")), ['accept' => self::ACCEPT, 'multiple' => 'multiple', 'onchange' => 'ProofDeposit.pick(this)'], 'btn-outline-primary', ['class' => 'hide-md-up']);

		return \main\DropUi::getFoot('<span class="proof-deposit-done">'.$more.' '.$done.'</span><a class="btn btn-primary hide proof-deposit-finish" onclick="ProofDeposit.finish(this)">'.s("Envoyer").'</a>', [
			'pages' => ['one' => s("{value} page", ['value' => '{value}']), 'many' => s("{value} pages", ['value' => '{value}'])],
		]);

	}

	/**
	 * Les modèles que `ProofDeposit` recopie : la ligne d'un fichier avant sa réponse, et le bloc qui
	 * compte les refus ou annonce la coupure, posé entre l'appel et la liste. Les phrases sont données
	 * au singulier et au pluriel, le nombre ne se connaissant qu'à la fin de l'envoi.
	 */
	protected function getDepositTemplates(): string {

		$h = $this->getDepositRowTemplate();

		$h .= $this->getPageTemplate();

		$h .= '<template class="proof-deposit-refused-template">';
			$h .= '<div class="util-block-danger proof-deposit-summary">';
				$h .= '<p><b>'.self::getCounter(
					s("{value} fichier n'a pas pu être déposé.", ['value' => '{value}']),
					s("{value} fichiers n'ont pas pu être déposés.", ['value' => '{value}'])
				).'</b></p>';
			$h .= '</div>';
		$h .= '</template>';

		$h .= '<template class="proof-deposit-cut-template">';
			$h .= '<div class="util-block-danger proof-deposit-summary">';
				$h .= '<p>';
					$h .= '<b>'.s("La connexion a été interrompue.").'</b> ';
					$h .= self::getCounter(
						s("{value} fichier n'a pas été envoyé.", ['value' => '{value}']),
						s("{value} fichiers n'ont pas été envoyés.", ['value' => '{value}'])
					);
				$h .= '</p>';
			$h .= '</div>';
			$h .= '<p class="mt-1 proof-deposit-summary">';
				$h .= '<a class="btn btn-sm btn-outline-primary" onclick="ProofDeposit.resume(this)">';
					$h .= \Asset::icon('arrow-clockwise').' '.self::getCounter(s("Renvoyer le fichier"), s("Renvoyer les {value} fichiers", ['value' => '{value}']));
				$h .= '</a>';
			$h .= '</p>';
		$h .= '</template>';

		return $h;

	}

	/**
	 * La ligne d'un fichier qui part, avec ses trois états, un seul visible à la fois (util-drop). Le
	 * refus tombe dans la cellule d'état, que nomme `data-wrapper`.
	 */
	protected function getDepositRowTemplate(): string {

		$h = '<template class="proof-deposit-row-template">';
			$h .= '<div class="util-table-row proof-deposit-row">';
				$h .= $this->getDepositCellsStart();
				$h .= '<div class="util-drop-state" data-wrapper="content fileName">';
					$h .= '<span class="color-muted" data-drop-state="pending">'.s("Envoi en cours").'</span>';
					$h .= '<span class="color-muted" data-drop-state="waiting">'.s("En attente").'</span>';
					$h .= '<span data-drop-state="refused">'.\Asset::icon('x-circle').' </span>';
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</template>';

		return $h;

	}

	protected static function getCounter(string $singular, string $plural): string {
		return '<span class="proof-deposit-counter" data-singular="'.encode($singular).'" data-plural="'.encode($plural).'"></span>';
	}

	/**
	 * Les premières cellules d'une ligne de la liste de dépôt. Le modèle porte les trois icônes,
	 * `ProofDeposit` garde celle du fichier choisi.
	 */
	protected function getDepositCellsStart(Proof $eProof = new Proof(), string $name = '', string $extra = ''): string {

		$h = '<div>';
			if($eProof->empty()) {
				$h .= '<span data-kind="pdf">'.self::getIcon(Proof::PDF).'</span>';
				$h .= '<span data-kind="image">'.self::getIcon(Proof::JPEG).'</span>';
				$h .= '<span data-kind="file"><div class="util-icon util-icon-round util-icon-proof">'.\Asset::icon('file-earmark').'</div></span>';
			} else {
				$h .= self::getIcon($eProof['type'], $eProof['files']);
			}
		$h .= '</div>';
		$h .= '<div class="util-drop-name">'.encode($name).$extra.'</div>';

		return $h;

	}

	/**
	 * Les cellules d'un fichier déposé, rendues par le serveur dans la ligne qui attendait sa
	 * réponse : déposé, ou rendu au justificatif dont le fichier avait été effacé (CL-25). Seul le
	 * contenu de la ligne est remplacé, la ligne gardant ce que `ProofDeposit` y a posé : son numéro
	 * (`data-proof-deposit`), son état, et le fichier qui part.
	 */
	public function getDepositCells(Proof $eProof, string $name, bool $givenBack, bool $converted): string {

		$extra = '';

		if($givenBack) {

			$extra .= '<div class="font-sm">';
				$values = ['name' => encode(self::getName($eProof)), 'date' => \util\DateUi::numeric($eProof['createdAt'], \util\DateUi::DATE)];
				$folder = self::getStoredFolderName($eProof);
				$extra .= '<a href="'.self::url($eProof).'">'.(($folder === NULL) ? s("Au justificatif {name} du {date}", $values) : s("Au justificatif {name} du {date}, rangé dans {folder}", $values + ['folder' => $folder])).'</a>';
			$extra .= '</div>';

			$state = \Asset::icon('arrow-counterclockwise').' '.s("Fichier rendu");

		} else {
			$state = '<span class="color-success">'.\Asset::icon('check-lg').' '.s("Déposé").'</span>';
		}

		if($eProof['files'] > 1) {
			$extra .= '<div class="util-annotation">'.self::getPages($eProof['files']).'</div>';
		}

		if($converted) {
			$extra .= '<div class="util-annotation">'.s("Photo HEIC convertie en JPEG").'</div>';
		}

		$h = $this->getDepositCellsStart($eProof, $name, $extra);
		// Un fichier rendu à un justificatif existant n'en fait pas un de plus : la pile ne le cache pas
		$h .= '<div class="util-drop-state" data-proof="'.$eProof['id'].'"'.($givenBack ? ' data-drop-shown' : '').'>'.$state.'</div>';

		return $h;

	}


	/**
	 * La fiche du justificatif (E2, scènes cl15, cl10a, l2, nc1 de la planche 3).
	 */
	public static function url(Proof $eProof, \structure\Structure $eStructure = new \structure\Structure()): string {
		return \structure\StructureUi::urlConnected('/proof/proof', $eStructure).'&id='.$eProof['id'];
	}

	/**
	 * L'aperçu du fichier. Un PDF s'affiche dans une `iframe`, que le navigateur lit avec sa propre
	 * visionneuse ; une photo dans une image, ses pages en vignettes dessous. Un fichier effacé laisse
	 * sa place, à la même forme, avec sa date (NC-A). `$origin` dit où l'aperçu est montré : seule la
	 * fenêtre de la fiche (`read`, `getPreviewPanel()`) retire et ajoute des pages, et elle pose le
	 * téléchargement du PDF au-dessus du document, la page d'une photo à côté de ce qui la commande.
	 */
	public function getPreview(Proof $eProof, string $origin): string {

		$kind = match($eProof['type']) {
			Proof::PDF => 'util-preview-pdf',
			Proof::JPEG, Proof::PNG => 'util-preview-photo',
		};

		if($eProof->isErased()) {

			$h = '<div class="util-preview '.$kind.' util-preview-erased">';
				$h .= '<div class="util-empty"><p>'.s("Fichier effacé le {date}", ['date' => \util\DateUi::numeric($eProof['erasedAt'], \util\DateUi::DATE)]).'</p></div>';
			$h .= '</div>';

			return $h;

		}

		if($eProof['type'] === Proof::PDF) {

			$h = '<div class="util-preview util-preview-pdf">';
				$h .= '<iframe src="'.self::urlContent($eProof).'"></iframe>';
			$h .= '</div>';

			if($origin === 'read') {
				return $this->getDownload($eProof, 'mb-1').$h;
			}

			return $h.$this->getDownload($eProof);

		}

		$eProof->expects(['cFile']);

		$eFileSelected = $eProof['cFile']->first();

		$open = '<a href="'.self::urlFileContent($eFileSelected).'" target="_blank" class="util-preview util-preview-photo proof-pages-open">';
			$open .= '<img src="'.self::urlFileContent($eFileSelected).'" alt="'.encode($eProof['fileName']).'"/>';
		$open .= '</a>';

		$pages = $this->getDownload($eProof);
		$pages .= $this->getDownloadPage($eFileSelected);

		$items = '';
		foreach($eProof['cFile'] as $eFile) {
			$items .= $this->getPage($eFile, $origin, $eFile->is($eFileSelected));
		}

		$pages .= \main\DesignUi::getPreviews($items, class: 'mt-1'.($eProof['files'] === 1 ? ' hide' : ''));

		// À la lecture, la page ouverte se lit à gauche, et son téléchargement et les autres pages dans la colonne de côté,
		// avec le geste qui en ajoute
		if($origin === 'read') {
			return \main\DesignUi::getLayoutAside($open, $pages.$this->getAddPages($eProof), NULL, attributes: ['class' => 'proof-pages']);
		}

		return '<div class="proof-pages">'.$open.$pages.'</div>';

	}

	/**
	 * Le justificatif entier, ses pages assemblées en un PDF quand il en a plusieurs (T1).
	 */
	public function getDownload(Proof $eProof, string $margin = 'mt-1'): string {

		$weight = self::getWeight($eProof['size']);

		if($eProof['files'] > 1) {
			$weight = self::getPages($eProof['files']).' · '.$weight;
		}

		$h = '<p class="'.$margin.' proof-download">';
			$h .= '<a href="'.self::urlDownload($eProof).'" data-ajax-download class="proof-name">'.\Asset::icon('download').' '.encode($eProof['fileName']).'</a> ';
			$h .= '<span class="color-muted">'.$weight.'</span>';
		$h .= '</p>';

		return $h;

	}

	/**
	 * La page montrée en grand, telle qu'elle a été déposée (T2). Un justificatif d'une seule page
	 * n'en a pas besoin, la ligne du dessus donnant déjà son fichier.
	 */
	protected function getDownloadPage(File $eFile): string {

		$h = '<p class="font-sm proof-download-page'.($eFile['proof']['files'] === 1 ? ' hide' : '').'">';
			$h .= '<a href="'.self::urlFileDownload($eFile).'" data-ajax-download>'.\Asset::icon('download').' <span>'.s("Page {value} seule", $eFile['position']).'</span></a> ';
			$h .= '<span class="color-muted">'.self::getWeight($eFile['size']).'</span>';
		$h .= '</p>';

		return $h;

	}

	/**
	 * Une page en vignette. Dans la fiche et les panneaux de rattachement, elle passe en grand quand
	 * on la touche (`ProofPages`). Sa croix ne paraît que dans la fiche, confirmée, et dans le
	 * justificatif en cours du dépôt, sans confirmation puisque rien n'y est terminé.
	 */
	public function getPage(File $eFile, string $origin, bool $selected = FALSE): string {

		$eFile->expects(['position', 'size', 'proof' => ['files']]);

		if($origin === 'deposit') {
			$attributes = ['data-proof-file' => $eFile['id']];
		} else {
			$attributes = [
				'data-proof-file' => $eFile['id'],
				'data-content' => self::urlFileContent($eFile),
				'data-download' => self::urlFileDownload($eFile),
				'data-download-label' => s("Page {value} seule", $eFile['position']),
				'data-weight' => self::getWeight($eFile['size']),
				'onclick' => 'ProofPages.select(event, this)',
			];
		}

		$remove = '';

		if(
			in_array($origin, ['read', 'deposit']) and
			$eFile->assertDelete()
		) {

			$url = self::urlAction('doDeleteFile');
			$name = s("Retirer la page {value}", $eFile['position']);

			if($origin === 'deposit') {
				$remove = \main\DesignUi::getPreviewsRemove($name, ['data-url' => $url, 'data-id' => $eFile['id'], 'onclick' => 'ProofDeposit.remove(this)']);
			} else {

				$confirm = ($eFile['proof']['files'] === 1) ?
					s("Ce justificatif n'a qu'une page, il sera supprimé avec elle. Retirer la page ?") :
					s("Retirer la page {value} de ce justificatif ?", $eFile['position']);

				$remove = \main\DesignUi::getPreviewsRemove($name, ['data-ajax' => $url, 'post-id' => $eFile['id'], 'post-origin' => 'read', 'data-confirm' => $confirm]);

			}

		}

		return \main\DesignUi::getPreviewsItem('<img src="'.self::urlFileContent($eFile).'" alt=""/>', s("Page {value}", $eFile['position']), remove: $remove, selected: ($origin !== 'deposit' and $selected), attributes: $attributes);

	}

	/**
	 * Une page en attente de sa réponse, recopiée par `ProofDeposit` et `ProofPages` : refusée, elle
	 * garde sa place avec le message et se retire par sa croix, sans requête.
	 */
	protected function getPageTemplate(): string {

		$h = '<template class="proof-page-template">';
			$label = '<span data-wrapper="content fileName proof">';
				$label .= '<span class="color-muted proof-page-pending">'.s("Envoi en cours").'</span>';
				$label .= '<span class="color-danger proof-page-refused hide">'.\Asset::icon('x-circle').' </span>';
			$label .= '</span>';

			$h .= \main\DesignUi::getPreviewsItem('', $label, remove: \main\DesignUi::getPreviewsRemove(s("Retirer la page"), ['onclick' => 'ProofPages.forget(this)'], TRUE));
		$h .= '</template>';

		return $h;

	}

	/**
	 * « Ajouter des pages », sur un justificatif photo dont les pages peuvent encore changer. À
	 * quinze pages, le bouton reste à sa place, éteint, avec la phrase qui dit pourquoi.
	 */
	public function getAddPages(Proof $eProof): string {

		$eFile = new File(['proof' => $eProof]);

		if(
			$eFile->canCreate() === FALSE or
			$eProof->acceptFiles() === FALSE
		) {
			return '';
		}

		// Le refus d'une page trop lourde dit son poids par MainDrop, que la fiche, sans zone de dépôt, ne charge pas d'elle-même
		\Asset::js('main', 'drop.js');

		$h = '<div class="mt-1 proof-pages-add"data-url="'.\structure\StructureUi::urlConnected('/proof/proof:doCreateFile').'" data-proof="'.$eProof['id'].'" data-max-files="'.ProofSetting::MAX_FILES.'" '.$this->getSendAttributes().'>';

			if($eProof['files'] >= ProofSetting::MAX_FILES) {

				$h .= '<a class="btn btn-outline-primary disabled">'.\Asset::icon('camera').' '.s("Ajouter des pages").'</a>';
				$h .= \main\DesignUi::getCallout('info', self::getLimit());

			} else {

				$h .= new \util\FormUi()->fileButton('content', \Asset::icon('camera').' '.s("Ajouter des pages"), [
					'accept' => 'image/*',
					'multiple' => 'multiple',
					'onchange' => 'ProofPages.add(this)',
				]);
				$h .= \main\DesignUi::getCallout('info', self::getLimit().' '.s("Seules les premières photos choisies ont été ajoutées."), 'hide proof-pages-cut');
				$h .= $this->getPageTemplate();

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que lisent `ProofDeposit` et `ProofPages` avant d'envoyer un fichier : la photo à réduire,
	 * le poids que nginx laisse passer, et les refus qui ne viennent pas de PHP.
	 */
	protected function getSendAttributes(): string {
		return 'data-size-max="'.ProofSetting::UPLOAD_SIZE.'" data-too-big="'.encode(self::getTooBig('{size}')).'" data-server-error="'.encode(s("Refusé par le serveur")).'" data-photo-size="'.ProofSetting::PHOTO_SIZE.'" data-photo-weight="'.ProofSetting::MAX_SIZE.'" data-photo-quality="'.ProofSetting::PHOTO_QUALITY.'"';
	}

	public static function getLimit(): string {
		return p("Un justificatif porte {value} page au plus.", "Un justificatif porte {value} pages au plus.", ProofSetting::MAX_FILES);
	}

	public static function getPages(int $files): string {
		return p("{value} page", "{value} pages", $files);
	}

	/**
	 * Le poids d'un justificatif, en kilo-octets sous le mégaoctet.
	 */
	public static function getWeight(int $size): string {

		if($size < 1024 * 1024) {
			return s("{value}\u{00A0}Ko", max(1, (int)round($size / 1024)));
		}

		return self::getSize($size);

	}

	/**
	 * Ce qui s'écrit sous le nom d'un justificatif dans une liste : le nom de son fichier quand il en
	 * porte un autre, son nombre de pages et l'effacement de son fichier (NC-A), après lequel il se
	 * rattache encore, sans fichier à montrer.
	 */
	protected function getNameNotes(Proof $eProof, string $title): string {

		$h = '';

		if($title !== $eProof['fileName']) {
			$h .= '<div class="util-annotation text-break">'.encode($eProof['fileName']).'</div>';
		}

		if($eProof['files'] > 1) {
			$h .= '<div class="util-annotation">'.self::getPages($eProof['files']).'</div>';
		}

		if($eProof->isErased()) {
			$h .= '<div class="util-annotation">'.\Asset::icon('file-earmark-x').' '.s("Justificatif non conservé").'</div>';
		}

		return $h;

	}

	/**
	 * La tête de la page d'un justificatif, d'où qu'on vienne (le 2026-10-13) : son nom, sa nature et l'onglet où il
	 * vit. Les écritures qui reposent sur lui se lisent dans la table de ses rapprochements (`getLinks()`), sans
	 * pastille dans la tête (le 2026-12-01). Ses gestes sont dans la colonne de côté
	 * (`getReadActions()`, le 2026-11-28), comme ceux d'une facture.
	 */
	public function getReadHeader(Proof $eProof): string {

		// Le titre dit ce qu'est la page, comme celle d'une écriture comptable : le nom donné par la structure (R-40),
		// le tiers et la référence se lisent dans la fiche (`getPresentation()`)
		$state = self::getNatureBadge($eProof).' '.$this->getReadState($eProof);

		$h = '<div id="proof-read-header">';
			$h .= \main\DesignUi::getPageHeader(
				s("Justificatif"),
				state: $state,
				back: \structure\StructureUi::urlProofs()
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre d'un justificatif dans sa liste et dans son menu : le nom que la structure lui a donné (R-40),
	 * sinon le tiers et la référence, sinon le nom de son fichier. La nature et son sens n'y entrent pas, ils
	 * se lisent dans le badge qui le suit (`getNatureBadge()`, décidé le 2026-11-15).
	 */
	protected static function getTitle(Proof $eProof): string {

		$identity = $eProof->hasValues() ? self::getIdentity($eProof) : NULL;

		return $eProof['name'] ?? $identity ?? $eProof['fileName'];

	}

	/** « Facture d'achat », en badge à la suite du titre, et rien tant que le justificatif n'a pas de valeurs. */
	protected static function getNatureBadge(Proof $eProof): string {

		if($eProof->hasValues() === FALSE) {
			return '';
		}

		return ' <span class="badge badge-neutral">'.encode(self::getNatureDirection($eProof)).'</span>';

	}

	/** « Auer GmbH, AR2147791 » : le tiers et la référence, l'un ou l'autre seul, ou rien sans aucun des deux. */
	protected static function getIdentity(Proof $eProof): ?string {

		$eProof->expects(['number']);

		$thirdParty = $eProof->getThirdPartyName();

		if($thirdParty === NULL) {
			return $eProof['number'];
		} else if($eProof['number'] === NULL) {
			return $thirdParty;
		} else {
			return s("{thirdParty}, {number}", ['thirdParty' => $thirdParty, 'number' => $eProof['number']]);
		}

	}

	/**
	 * Le badge nomme, au singulier, l'onglet de la liste où vit le justificatif (`ProofLib::getTab()`, R-55). Celui d'un
	 * relevé bancaire parti, « Relevés », ne dit rien au singulier : il se dit importé, comme la fiche le raconte.
	 */
	protected function getReadState(Proof $eProof): string {

		return match($eProof['tab']) {
			'todo' => '<span class="badge badge-info">'.s("Nouveau").'</span>',
			'attached' => '<span class="badge badge-success">'.s("Rapproché").'</span>',
			'statements' => '<span class="badge badge-neutral">'.s("Importé").'</span>',
			'trash' => '<span class="badge badge-danger">'.s("À la corbeille").'</span>',
			Proof::INSURANCE, Proof::PAYROLL, Proof::LOAN, Proof::LEASE => '<span class="badge badge-neutral">'.self::p('folder')->values[$eProof['tab']].'</span>',
		};

	}

	/**
	 * La fiche, agencée comme celle d'une facture (`selling\InvoiceUi::view()`, le 2026-11-28) : à gauche ce que
	 * porte le document, puis ses rapprochements quand la section existe (`$links`, `ProofLib::hasReadLinks()`) ; à
	 * droite ce qui se signale, les gestes et l'historique. Le document s'ouvre dans sa fenêtre (`getPreviewPanel()`).
	 * Au téléphone, les deux colonnes se fondent en une, où chaque bloc prend son rang par `order`. Les gestes tiennent
	 * le leur du socle, qui les range après la fiche, et chaque autre bloc porte le sien pour qu'une réponse qui le
	 * redessine le garde.
	 */
	public function getRead(Proof $eProof, bool $acceptStorage, bool $acceptRead, bool $links, \Collection $cCashflow, \Collection $cCash, \Collection $cOperation): string {

		$content = $this->getReadPresentation($eProof, $acceptRead);
		if($links) {
			$content .= $this->getReadLinks($eProof, $cCashflow, $cCash, $cOperation);
		}

		$side = $this->getReadBlocks($eProof, $acceptStorage);
		$side .= $this->getReadActions($eProof, $acceptStorage);
		$side .= $this->getReadHistory($eProof);

		return \main\DesignUi::getLayoutAside($content, $side, 'md');

	}

	/**
	 * Les gestes en disques légendés (`getGestures()`), dans leur ordre, après « Voir le justificatif » qui ouvre sa
	 * fenêtre. Un geste refusé n'a pas de disque (le 2026-11-28). La corbeille d'un doublon probable ne vit que dans son
	 * alerte (`getDistinctBlock()`).
	 * Les pages d'une photo s'ajoutent et se retirent dans la fenêtre.
	 */
	public function getReadActions(Proof $eProof, bool $acceptStorage): string {

		$h = '';

		if($eProof->isErased() === FALSE) {
			$h .= \main\DesignUi::getDiscLink(s("Voir le justificatif"), 'eye', ['href' => self::urlPreview($eProof)]);
		}

		foreach($this->getGestures($eProof, $acceptStorage, 'proof') as $key => $gesture) {

			if($gesture['disabled']) {
				continue;
			}

			if($key === 'delete' and $eProof['duplicateOf']->notEmpty()) {
				continue;
			}

			$h .= \main\DesignUi::getDiscLink($gesture['label'], $gesture['icon'], $gesture['attributes'], $gesture['quick']);

		}

		return '<div id="proof-read-actions" class="util-record-actions util-discs">'.$h.'</div>';

	}

	public static function urlPreview(Proof $eProof): string {
		return \structure\StructureUi::urlConnected('/proof/proof:preview').'&id='.$eProof['id'];
	}

	public static function urlCompare(Proof $eProof, string $source): string {
		return \structure\StructureUi::urlConnected('/proof/proof:compare').'&id='.$eProof['id'].'&source='.$source;
	}

	/**
	 * La fenêtre du document : le PDF à la hauteur de la fenêtre, sous la ligne qui le télécharge, ou la page d'une
	 * photo en grand, ses vignettes et leurs croix à côté, avec l'ajout de pages (`getPreview()`, origine `read`).
	 */
	public function getPreviewPanel(Proof $eProof): \Panel {

		return new \Panel(
			id: 'panel-proof-preview',
			title: encode(self::getTitle($eProof)),
			subTitle: $this->getPanelSubTitle($eProof),
			body: '<div id="proof-read-preview">'.$this->getPreview($eProof, 'read').'</div>'
		);

	}

	/** « Facture d'achat · 1 836,00 € · 14/08/2026 », ce que la personne reconnaît du document, sans ce qui manque. */
	protected function getPanelSubTitle(Proof $eProof): ?string {

		if($eProof->hasValues() === FALSE) {
			return NULL;
		}

		$values = [encode(self::getNatureDirection($eProof))];

		if($eProof['amount'] !== NULL) {
			$values[] = \util\TextUi::money($eProof['amount'], $eProof->getCurrency());
		}

		if($eProof['date'] !== NULL) {
			$values[] = \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE);
		}

		return implode(' · ', $values);

	}

	/**
	 * Les deux documents côte à côte, celui-ci et son doublon probable ou la facture électronique déjà reçue : leurs
	 * valeurs face à face, ce qui diffère en gras, puis les deux documents, chacun avec sa corbeille, et dans le pied
	 * « Garder les deux ».
	 */
	public function getComparePanel(Proof $eProof, string $source, bool $acceptStorage): \Panel {

		$rows = [];

		$date = fn(?string $date) => ($date === NULL) ? '' : \util\DateUi::numeric($date, \util\DateUi::DATE);

		if($source === Distinct::PROOF) {

			$eProofOther = $eProof['duplicateOf'];
			$otherTitle = s("Déjà déposé");
			$title = s("Comparer avec le justificatif déjà déposé");

			$rows[] = [s("Déposé"), $this->getCompareArrival($eProof), $this->getCompareArrival($eProofOther), FALSE];
			$rows[] = [s("Tiers"), encode($eProof->getThirdPartyName() ?? ''), encode($eProofOther->getThirdPartyName() ?? ''), TRUE];
			$rows[] = [s("Numéro"), encode($eProof['number'] ?? ''), encode($eProofOther['number'] ?? ''), TRUE];
			$rows[] = [s("Date"), $date($eProof['date']), $date($eProofOther['date']), TRUE];
			$rows[] = [s("Montant"), $this->getCompareAmount($eProof['amount'], $eProof->getCurrency()), $this->getCompareAmount($eProofOther['amount'], $eProofOther->getCurrency()), TRUE];

			$other = '<h4>'.encode(self::getName($eProofOther)).'</h4>';
			$other .= $eProofOther->isErased() ? $this->getPreview($eProofOther, 'attach') : $this->getComparePreview($eProofOther);
			$other .= $this->getCompareDelete($eProofOther, $eProof, $acceptStorage);

		} else {

			$eInvoicing = $eProof['invoicing'];
			$otherTitle = s("Facture électronique");
			$title = s("Comparer avec la facture électronique");

			$rows[] = [s("Déposé / Reçue"), $this->getCompareArrival($eProof), \util\DateUi::numeric($eInvoicing['createdAt'], \util\DateUi::DATE), FALSE];
			$rows[] = [s("Tiers"), encode($eProof->getThirdPartyName() ?? ''), encode($eInvoicing['seller']['name'] ?? ''), TRUE];
			$rows[] = [s("Numéro"), encode($eProof['number'] ?? ''), encode($eInvoicing['number'] ?? ''), TRUE];
			$rows[] = [s("Date"), $date($eProof['date']), $date($eInvoicing['date']), TRUE];
			$rows[] = [s("Montant"), $this->getCompareAmount($eProof['amount'], $eProof->getCurrency()), $this->getCompareAmount($eInvoicing['priceIncludingVat'], 'EUR'), TRUE];

			$other = '<h4>'.s("La facture électronique reçue le {date}", ['date' => \util\DateUi::numeric($eInvoicing['createdAt'], \util\DateUi::DATE)]).'</h4>';
			// L'aperçu et le téléchargement passent par la même garde que leurs routes (`contentPdf`, `downloadPdf`)
			if($eInvoicing->acceptDownloadPdf()) {
				$other .= '<div class="util-preview util-preview-pdf">';
					$other .= '<iframe src="'.\invoicing\InvoicingUi::urlContentPdf($eInvoicing).'"></iframe>';
				$other .= '</div>';
				// Nommé comme le justificatif d'à côté, par le fichier que le téléchargement rend
				$other .= '<p class="mt-1 mb-0 proof-download"><a href="'.\structure\StructureUi::urlConnected('/invoicing/invoicing:downloadPdf').'&id='.$eInvoicing['id'].'" data-ajax-download class="proof-name">'.\Asset::icon('download').' '.encode(new \invoicing\PdfUi()->getFilename($eInvoicing)).'</a></p>';
			} else {
				$other .= '<div class="util-empty">'.s("Le PDF de cette facture électronique ne peut pas être affiché ici.").'</div>';
			}

		}

		$h = '<table class="util-table-cross tr-bordered">';
			$h .= '<thead><tr><th></th><td><h4>'.s("Ce justificatif").'</h4></td><td><h4>'.$otherTitle.'</h4></td></tr></thead>';
			$h .= '<tbody>';
				// La dernière colonne dit si la ligne se compare : deux dépôts n'ont pas à tomber le même jour
				foreach($rows as [$label, $value, $valueOther, $compared]) {
					// Une valeur absente d'un côté n'est pas une différence à lire : elle manque
					$different = ($compared and $value !== '' and $valueOther !== '' and $value !== $valueOther);
					$format = fn(string $value) => ($value === '') ? '<span class="util-empty">'.s("Non renseigné").'</span>' : ($different ? '<b>'.$value.'</b>' : $value);
					$h .= '<tr><td>'.$label.'</td><td data-label="'.encode(s("Ce justificatif")).'">'.$format($value).'</td><td data-label="'.encode($otherTitle).'">'.$format($valueOther).'</td></tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		$h .= '<div class="util-split util-split-equal mt-2">';
			$h .= '<div><h4>'.s("Ce justificatif").'</h4>'.($eProof->isErased() ? $this->getPreview($eProof, 'attach') : $this->getComparePreview($eProof)).$this->getCompareDelete($eProof, $eProof, $acceptStorage).'</div>';
			$h .= '<div>'.$other.'</div>';
		$h .= '</div>';

		$keep = $this->getDistinctKeep($eProof, $source, 'btn btn-outline-primary');

		return new \Panel(
			id: 'panel-proof-compare',
			title: $title,
			subTitle: $this->getPanelSubTitle($eProof),
			body: $h,
			footer: ($keep === '') ? '' : '<div class="flex-buttons">'.$keep.'</div>'
		);

	}

	/** Un document de la comparaison : le PDF dans sa visionneuse, ou la première page d'une photo, et son téléchargement. */
	protected function getComparePreview(Proof $eProof): string {

		if($eProof['type'] === Proof::PDF) {
			return $this->getPreview($eProof, 'attach');
		}

		$eFile = $eProof['cFile']->first();

		$h = '<a href="'.self::urlFileContent($eFile).'" target="_blank" class="util-preview util-preview-photo proof-pages-open">';
			$h .= '<img src="'.self::urlFileContent($eFile).'" alt="'.encode($eProof['fileName']).'"/>';
		$h .= '</a>';
		$h .= $this->getDownload($eProof);

		return $h;

	}

	protected function getCompareArrival(Proof $eProof): string {

		$date = \util\DateUi::numeric($eProof['createdAt'], \util\DateUi::DATE);

		return $eProof['attached'] ? s("{date}, rapproché", ['date' => $date]) : s("{date}, à rapprocher", ['date' => $date]);

	}

	protected function getCompareAmount(?float $amount, string $currency): string {
		return ($amount === NULL) ? '' : \util\TextUi::money($amount, $currency);
	}

	/**
	 * Ce qui se signale au-dessus de la fiche, la suppression définitive d'un justificatif de la
	 * corbeille comprise.
	 */
	public function getReadBlocks(Proof $eProof, bool $acceptStorage): string {

		$h = $this->getDistinct($eProof, $acceptStorage);
		$h .= $this->getSaleBlock($eProof);
		$h .= $this->getWithoutProofVatBlock($eProof);

		// « Restaurer » est un disque (`getReadActions()`) : un geste, une place
		if($eProof['status'] === Proof::DELETED) {

			$h .= '<div class="util-block mb-1">';
				// Cité à la corbeille, il n'a pas de date de purge (`ProofLib::fillPurgeDates()`)
				if($eProof['documented']) {
					$h .= '<p class="mb-0">'.s("Une écriture repose sur ce justificatif.").'</p>';
				} else {
					$text = s("Ce justificatif sera supprimé définitivement le {value}.", \util\DateUi::numeric($eProof['purgeDate'], \util\DateUi::DATE));
					if($eProof->assertRestore()) {
						$text .= ' '.s("Restaurez-le avant cette date pour le garder.");
					}
					$h .= '<p class="mb-0">'.$text.'</p>';
				}
			$h .= '</div>';

		}

		// Vide, le bloc reste pour qu'une réponse le redessine, sans prendre de place dans la colonne fondue
		$h = '<div id="proof-read-blocks"'.($h === '' ? ' class="hide"' : '').' style="order: var(--util-layout-aside-rank-alert)">'.$h.'</div>';

		return $h;

	}

	/**
	 * Le contenu du justificatif, en fiche à branches, comme celle d'une personne de l'équipe
	 * (`\structure\MemberUi::getUserRecord()`), et sous la carte ce qui s'en déduit.
	 */
	public function getReadPresentation(Proof $eProof, bool $acceptRead): string {

		$reading = $eProof->isReading() ?
			' data-reading="'.\structure\StructureUi::urlConnected('/proof/proof:checkReading').'&id='.$eProof['id'].'" onrender="ProofRead.watch()"' :
			'';

		$h = '<div id="proof-read-presentation" style="order: var(--util-layout-aside-rank-record)"'.$reading.'>';
			$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.$this->getPresentation($eProof, $acceptRead).'</ul>', fit: 'wide');
			if($eProof['cashReceiptsUnmatched']) {
				$h .= \main\DesignUi::getCallout('info', s("Ce justificatif n'écrit rien dans votre livre des recettes. C'est son règlement qui y entre, quand vous enregistrez l'opération bancaire, ou quand vous importez la ligne validée de votre cahier de caisse."), 'mt-1');
			}
			$h .= $this->getThirdPartyCashflow($eProof);
			$h .= $this->getAutoLiquidationInfo($eProof);
			$h .= $this->getBankStatement($eProof);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Où est allé un relevé bancaire (`BankStatementLib::send()`) : l'import qu'il a fait naître, avec ce que sa lecture
	 * en dit et le lien vers les imports du compte ; ou ce qui l'a retenu, avec le choix du compte où l'envoyer.
	 */
	protected function getBankStatement(Proof $eProof): string {

		if($eProof->isBankStatement() === FALSE) {
			return '';
		}

		$eImport = $eProof['eBankImport'];

		if($eImport->notEmpty()) {

			$text = s("Ce relevé est parti dans les imports de {account}.", ['account' => encode(new \bank\BankAccountUi()->getName($eImport['account']))]);
			$text .= ' '.match($eImport['status']) {
				\bank\Import::PROCESSING => s("Sa lecture est en cours."),
				\bank\Import::FULL => s("Ses opérations sont importées."),
				\bank\Import::PARTIAL => s("Une partie de ses opérations est importée, l'import du compte attend votre choix pour le reste."),
				\bank\Import::NONE => s("Ses opérations étaient déjà importées."),
				\bank\Import::ERROR => s("Son import a échoué."),
				\bank\Import::REFUSED => \bank\ImportUi::p('refusal')->values[$eImport['refusal']],
			};

			$link = '<a href="'.\structure\StructureUi::urlConnected('/banque/imports').'&id='.$eImport['account']['id'].'">'.s("Voir les imports du compte").'</a>';

			$tone = ($eImport['status'] === \bank\Import::REFUSED or $eImport['status'] === \bank\Import::ERROR) ? 'warning' : 'info';

			return \main\DesignUi::getCallout($tone, '<p>'.$text.'</p>'.$link.$this->getBankStatementForm($eProof), 'mt-1');

		}

		if($eProof['bankImport']->notEmpty()) {
			$text = s("Ce relevé est parti dans les imports de la banque, qui n'en gardent plus la trace.");
		} else if($eProof['bankImportRefusal'] === NULL) {
			$text = s("Ce relevé part dans les imports de la banque.");
		} else {
			$text = self::p('bankImportRefusal')->values[$eProof['bankImportRefusal']];
		}

		return \main\DesignUi::getCallout(($eProof['bankImportRefusal'] === NULL) ? 'info' : 'warning', '<p>'.$text.'</p>'.$this->getBankStatementForm($eProof), 'mt-1');

	}

	/**
	 * Le choix du compte où envoyer le relevé, tant qu'il n'est parti dans aucun import que la banque garde : la page ne
	 * pose les comptes (`BankStatementLib::fillProof()`) que dans ce cas, et pour qui gère la comptabilité.
	 */
	protected function getBankStatementForm(Proof $eProof): string {

		if($eProof['cBankAccount']->empty() or $eProof->acceptBankStatement() === FALSE) {
			return '';
		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/proof:doBankStatement'));
			$h .= $form->hidden('id', $eProof);
			$h .= $form->group(s("Compte bancaire"), $form->select('bankAccount', $eProof['cBankAccount']->makeArray(function(\bank\BankAccount $eBankAccount, &$key) {
				$key = $eBankAccount['id'];
				return new \bank\BankAccountUi()->getName($eBankAccount);
			})));
			$h .= $form->group(content: $form->submit(s("Envoyer aux imports")));
		$h .= $form->close();

		return $h;

	}

	/**
	 * L'adresse porte le rapprochement manuel que le lien sous les rapprochements a ouvert : un geste qui
	 * recharge la page, comme un détachement, y ramène.
	 */
	public function getReadLocation(Proof $eProof): string {

		$attach = ($eProof['attachOpen'] and $eProof['linked'] > 0);

		return $attach ? 'history.updateArgument("attach", 1)' : 'history.removeArgument("attach")';

	}

	/**
	 * Les rapprochements de la fiche, dans l'ordre : ce qui est rattaché, les propositions, puis le
	 * rapprochement manuel quand il est ouvert (`$prepareLinks`, `proof/proof`).
	 */
	public function getReadLinks(Proof $eProof, \Collection $cCashflow, \Collection $cCash, \Collection $cOperation): string {

		$h = '<div id="proof-read-links" style="order: var(--util-layout-aside-rank-content)" onrender="'.encode($this->getReadLocation($eProof)).'">';

			// Sans rattachement, la table ne porte que les écritures qui portent sa pièce
			$hasTable = ($eProof['linked'] > 0 or $eProof['cOperationDocumented']->notEmpty());

			if($hasTable) {
				// Le titre compte les rangs de la table (`getLinks()`), pas les rattachements : une opération bancaire mène à
				// plusieurs groupes d'écritures, et les écritures qui portent la pièce y prennent leur rang (le 2026-12-01)
				$rows = $eProof['cOperationGroup']->count() + $eProof['cOperationDocumented']->count() + $eProof['cProofCashflowPending']->count() + $eProof['cProofCashPending']->count() + $eProof['cProofAsset']->count();
				$h .= \main\DesignUi::getTitle('h4', ($eProof['linked'] > 0) ? p("Rapprochement", "Rapprochements", $rows) : s("Écritures comptables"));
				$h .= $this->getLinks($eProof);

				// Un justificatif rapproché garde le rapprochement manuel fermé, ce lien le rouvre pour un de plus
				if($eProof->assertAttach() and $eProof['attachOpen'] === FALSE) {
					$h .= '<a href="'.self::url($eProof).'&attach=1#proof-manual" class="btn btn-sm btn-outline-primary">'.\Asset::icon('plus-lg').' '.s("Ajouter un rapprochement").'</a>';
				}
			}

			if($eProof->isProposed()) {
				$h .= '<div id="proof-proposed"'.($hasTable ? ' class="mt-2"' : '').'>';
					$h .= \main\DesignUi::getTitle('h4', p("Rapprochement suggéré", "Rapprochements suggérés", $eProof['cSuggestion']->count()));
					$h .= $this->getSuggestionTable($eProof);
				$h .= '</div>';
			}

			if($eProof['attachOpen']) {
				$h .= \main\DesignUi::getTitle('h4', s("Rapprochement manuel"), class: ($hasTable or $eProof->isProposed()) ? 'mt-2' : '', attributes: ['id' => 'proof-manual']);
				$h .= $this->getAttachForm($eProof, $cCashflow, $cCash, $cOperation);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le rattachement à la main, une opération à la fois : chaque ligne des trois cibles porte son
	 * bouton « Rapprocher », comme chaque proposition (le 2026-10-14). Il suit les propositions dans la
	 * section des rapprochements (le 2026-10-31). La fiche se redessine après le rattachement, et on y
	 * rattache la suivante.
	 *
	 * Au téléphone, les lignes sont les cartes de la page des rapprochements (`\preaccounting\ReconciliateUi::getTable()`) :
	 * leur case remplit la barre de sélection, dont « Rapprocher » rattache toutes les lignes cochées, et le glissé de
	 * la carte rattache la sienne (demandé le 2026-12-13). La case ne paraît qu'en carte, donc la barre aussi.
	 */
	public function getAttachForm(Proof $eProof, \Collection $cCashflow, \Collection $cCash, \Collection $cOperation): string {

		// Revenue par la flèche d'un élément ouvert d'ici, la fiche recoche les lignes qu'on avait laissées cochées
		// (`ProofAttach.restore()`), une fois les recherches de chaque onglet rejouées
		$state = $eProof['attachState'];
		$checked = array_filter([
			'cashflow[]' => array_map(strval(...), $state['proofCashflow']),
			'cash[]' => array_map(strval(...), $state['proofCash']),
			'hash[]' => $state['proofHash'],
		]);
		$restore = ($checked !== [] or $state['proofSearch'] !== []) ? ' data-restore="'.encode(json_encode((object)$checked)).'" onrender="ProofAttach.restore(this)"' : '';

		$h = '<div id="proof-attach" data-attach="operation" data-batch="#batch-proof-attach"'.$restore.'>';
			$h .= '<div class="proof-attach-hand">';
				$h .= $this->getTargets($eProof, $cCashflow, $cCash, $cOperation);
			$h .= '</div>';
		$h .= '</div>';

		$h .= $this->getAttachBatch($eProof);

		return $h;

	}

	/**
	 * La barre des lignes cochées, celle de la page des rapprochements : la somme des montants, puis « Rapprocher », qui
	 * poste chaque case sous le nom de sa cible (`ProofAttach.changeSelection()`) et rattache sans confirmer, comme le
	 * bouton d'une ligne au bureau.
	 */
	protected function getAttachBatch(Proof $eProof): string {

		$menu = '<div class="batch-amount batch-item">';
			$menu .= '<span class="batch-item-number"></span>';
			$menu .= '<span>'.s("Synthèse").'</span>';
		$menu .= '</div>';

		$menu .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/proof/proof:doAttach').'" post-id="'.$eProof['id'].'" data-batch-test="attach" data-batch-contains="post" data-batch-not-contains="hide" data-waiter="'.s("Rapprochement en cours...").'" class="batch-item">';
			$menu .= \Asset::icon('hand-thumbs-up');
			$menu .= '<span>'.s("Rapprocher").'</span>';
		$menu .= '</a>';

		return \util\BatchUi::group('batch-proof-attach', $menu);

	}

	/**
	 * « Corriger » ouvre le même panneau qu'il manque des valeurs ou non (G4-5). Les champs sont ceux que le
	 * justificatif laisse changer, `$properties` : libre, tous ; rattaché, les seules valeurs vides, sous
	 * « À compléter », les valeurs remplies se lisant au-dessus comme sur la fiche (direction B).
	 */
	public function complete(Proof $eProof, array $properties, array $propertiesFilled, string $origin): \Panel {

		$form = new \util\FormUi();

		$dsCallback = [
			'nature' => function(\PropertyDescriber $d) {
				$d->field = 'select';
				$d->placeholder = s("Aucun");
			},
			'amountDueForPayment' => function(\PropertyDescriber $d) use($eProof) {
				$d->label = self::getPaidAmountLabel($eProof);
			},
			'thirdParty' => function(\PropertyDescriber $d) use($eProof) {
				$d->autocompleteBody = [];
				$d->attributes['data-proof-complete'] = 'thirdParty';
				// Le SIREN du tiers, que l'écran compare à celui saisi (`ProofComplete.refreshSiren()`)
				$d->attributes['data-siren'] = $eProof['thirdParty']->getSiren() ?? '';
			},
			// Le SIREN tapé propose les tiers qui le portent, et le choix d'une ligne pose aussi le tiers
			// (`ProofComplete.selectSiren()`). Le texte tapé reste le SIREN posté, choisi ou non.
			'siren' => function(\PropertyDescriber $d) use($eProof, $properties) {
				$d->field = 'autocomplete';
				$d->autocompleteTextual = TRUE;
				$d->autocompleteUrl = \structure\StructureUi::urlConnected('/proof/proof:querySiren');
				$d->autocompleteBody = ['id' => $eProof['id']];
				// Le SIREN douteux arrive vide, comme dans le champ simple
				$d->autocompleteDefault = $eProof->getSiren() ?? '';
				$d->autocompleteResults = fn(string $siren) => [
					'value' => $siren,
					'itemText' => $siren
				];
				$d->attributes['data-proof-complete'] = 'siren';
				// Montré par `ProofComplete.refreshSiren()` quand le SIREN saisi et celui du tiers diffèrent, les deux
				// s'enregistrant tels quels
				if(in_array('thirdParty', $properties, TRUE)) {
					$d->after = \util\FormUi::info(s("Le tiers choisi porte un autre SIREN, {value}.", ['value' => '<span class="proof-complete-siren-other-value"></span>']), 'proof-complete-siren-other hide');
				}
			}
		];

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/proof:doComplete'), ['class' => 'form-columns form-columns-33 form-columns-xs', 'onrender' => 'ProofComplete.refreshSiren(this)']);

			$h .= $form->hidden('id', $eProof);
			$h .= $form->hidden('origin', $origin);

			foreach($propertiesFilled as $property) {
				$h .= $form->hidden('filled[]', $property);
			}

			if($eProof['attached']) {
				$h .= $this->getCompleteReading($eProof, $properties);
			}

			$h .= $form->dynamicGroups($eProof, array_values(array_intersect(['direction', 'nature', 'thirdParty', 'siren', 'date', 'amount', 'amountDueForPayment', 'vatByRate'], $properties)), $dsCallback);

			// Un mouvement d'espèces ou un avis de versement n'a pas de TVA, donc pas de HT à distinguer de son montant
			if(in_array('amount', $properties, TRUE) and $eProof->hasNatureProperty('vatByRate')) {
				$h .= $form->group(s("Montant HT"), '<div class="proof-complete-ht"></div>');
			}

			$h .= $form->dynamicGroups($eProof, array_values(array_intersect(['number', 'dueDate', 'paymentMethod'], $properties)), $dsCallback);
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-proof-complete',
			title: s("Corriger le justificatif"),
			body: $this->getLayout($h, $this->getPreview($eProof, 'complete'))
		);

	}

	public function updateName(Proof $eProof): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/proof:doUpdateName'));

			$h .= $form->hidden('id', $eProof);
			$h .= $form->dynamicGroup($eProof, 'name');
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-proof-update-name',
			title: s("Renommer le justificatif"),
			body: $h
		);

	}

	/**
	 * Les lignes que propose le SIREN tapé dans « Corriger le justificatif » : une par tiers, qui porte de quoi
	 * remplir le champ Tiers. Un numéro que l'enregistrement refuse, ou celui de la structure, le dit sans
	 * rien proposer.
	 */
	public function getSirenResults(\structure\Structure $eStructure, \Collection $cThirdParty, bool $isSirenKeyWrong, bool $isSirenStructure): array {

		if($isSirenKeyWrong or $isSirenStructure) {

			$text = $isSirenKeyWrong ? s("Ce SIREN est incorrect.") : s("Ce SIREN est celui de votre structure.");

			return [
				[
					'type' => 'disabled',
					'itemHtml' => '<div>'.$text.'</div>'
				]
			];

		}

		return $cThirdParty->makeArray(fn(\thirdParty\ThirdParty $eThirdParty) => [
			'value' => $eThirdParty['id'],
			'itemText' => $eThirdParty->getSiren(),
			'itemHtml' => '<div>'.encode($eThirdParty['name']).'<br/><small class="color-muted">'.\main\DesignUi::getSiren($eThirdParty->getSiren()).'</small></div>',
			'thirdParty' => \thirdParty\ThirdPartyUi::getAutocomplete($eStructure, $eThirdParty)
		]);

	}

	protected function getCompleteReading(Proof $eProof, array $properties): string {

		$values = [];

		// Ce que la nature n'a pas reste en base sans s'afficher, et le sens que la nature fixe ne se dit pas
		if(
			in_array('direction', $properties, TRUE) === FALSE and
			$eProof->hasNatureProperty('direction') and
			Proof::getNatureDirection($eProof['nature']) === NULL
		) {
			$values[s("Sens")] = self::p('direction')->values[$eProof['direction']];
		}

		if(in_array('thirdParty', $properties, TRUE) === FALSE and $eProof->hasNatureProperty('thirdParty') and $eProof->getThirdPartyName() !== NULL) {
			$values[s("Tiers")] = encode($eProof->getThirdPartyName());
		}

		if(in_array('date', $properties, TRUE) === FALSE) {
			$values[s("Date")] = \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE);
		}

		if(in_array('amount', $properties, TRUE) === FALSE) {
			$values[$eProof->hasNatureProperty('vatByRate') ? s("Montant TTC") : s("Montant")] = \util\TextUi::money($eProof['amount'], $eProof->getCurrency());
		}

		if(in_array('amountDueForPayment', $properties, TRUE) === FALSE and Proof::hasPaidAmountNature($eProof['nature']) and $eProof['amountDueForPayment'] !== NULL) {
			$values[self::getPaidAmountLabel($eProof)] = \util\TextUi::money($eProof['amountDueForPayment'], $eProof->getCurrency());
		}

		if(in_array('vatByRate', $properties, TRUE) === FALSE and $eProof->hasNatureProperty('vatByRate')) {
			if($eProof->isAutoLiquidated()) {
				$values[s("TVA")] = s("Autoliquidée");
			} else {
				$values[s("dont TVA")] = $this->getVat($eProof, '');
			}
		}

		if(in_array('number', $properties, TRUE) === FALSE) {
			$values[s("Référence")] = encode($eProof['number']);
		}

		$h = '<div class="mb-2">';
			$h .= '<dl class="util-presentation util-presentation-1">';
				foreach($values as $label => $value) {
					$h .= '<dt>'.$label.'</dt>';
					$h .= '<dd>'.$value.'</dd>';
				}
			$h .= '</dl>';
		$h .= '</div>';
		$h .= '<h3>'.s("À compléter").'</h3>';

		return $h;

	}

	protected function getDistinct(Proof $eProof, bool $acceptStorage): string {

		$h = '';

		if($eProof['duplicateOf']->notEmpty()) {

			$eProofOther = $eProof['duplicateOf'];

			$values = [
				'link' => '<a href="'.self::url($eProofOther).'">'.encode(self::getName($eProofOther)).'</a>',
				'date' => \util\DateUi::numeric($eProofOther['createdAt'], \util\DateUi::DATE),
			];

			$text = $eProofOther['attached'] ?
				s("<b>Doublon probable</b> de {link}, déposé le {date} et rapproché.", $values) :
				s("<b>Doublon probable</b> de {link}, déposé le {date} et encore à rapprocher.", $values);

			$h .= $this->getDistinctBlock($eProof, $acceptStorage, $text, Distinct::PROOF);

		}

		if($eProof['invoicing']->notEmpty()) {

			$eInvoicing = $eProof['invoicing'];

			$text = s("<b>Déjà reçue en facture électronique</b> le {date}, {link}.", [
				'date' => \util\DateUi::numeric($eInvoicing['createdAt'], \util\DateUi::DATE),
				'link' => '<a href="'.\invoicing\InvoicingUi::url($eInvoicing).'">'.s("{number} de {seller}", ['number' => encode($eInvoicing['number']), 'seller' => encode($eInvoicing['seller']['name'])]).'</a>',
			]);

			$h .= $this->getDistinctBlock($eProof, $acceptStorage, $text, Distinct::INVOICING);

		}

		return $h;

	}

	/**
	 * La vente que la lecture a reconnue (`ProofLib::fillSales()`), à créer dans l'import de ventes depuis les fichiers
	 * du justificatif, sans les redéposer. Une lecture qui s'est trompée de sens se corrige par « Corriger », et
	 * l'alerte s'en va avec le sens (décidé le 2026-12-04).
	 */
	protected function getSaleBlock(Proof $eProof): string {

		if($eProof['saleCreate'] === FALSE) {
			return '';
		}

		$text = match($eProof['nature']) {
			Proof::INVOICE => s("<b>Cette facture est une vente</b> de votre structure."),
			Proof::RECEIPT => s("<b>Ce ticket est une vente</b> de votre structure."),
			Proof::OTHER => s("<b>Ce document est une vente</b> de votre structure."),
		};

		$h = '<div id="proof-sale" class="util-block-todo mb-1">';
			$h .= '<p>'.$text.'</p>';
			$h .= '<div class="flex-buttons">';
				$h .= '<a data-ajax="'.\external\DocumentUi::route('/external/document:doCreateFromProof').'" post-proof="'.$eProof['id'].'" class="btn" data-waiter="'.s("Création de la vente...").'">'.\Asset::icon('basket').' '.s("Créer la vente").'</a>';
				if($eProof->assertComplete() or $eProof->assertModify()) {
					$h .= '<a href="'.self::urlComplete($eProof, 'proof').'" class="btn btn-outline-primary">'.s("Ce n'est pas une vente").'</a>';
				}
			$h .= '</div>';
			if($eProof['saleTos']) {
				$h .= new \user\TosUi()->getFeature(\user\Tos::SALES_IMPORT);
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'alerte d'un doublon probable ou d'une facture électronique déjà reçue : ce qu'elle constate, l'entrée vers les
	 * deux documents côte à côte (`getComparePanel()`), et la décision.
	 */
	protected function getDistinctBlock(Proof $eProof, bool $acceptStorage, string $text, string $source): string {

		$h = '<div class="util-block-warning mb-1">';
			$h .= '<p>'.$text.'</p>';
			$h .= '<p class="mb-1"><a href="'.self::urlCompare($eProof, $source).'">'.\Asset::icon('eye').' '.s("Comparer les deux documents").'</a></p>';
			$h .= $this->getDistinctButtons($eProof, $acceptStorage, $source, 'btn-sm');
		$h .= '</div>';

		return $h;

	}

	/**
	 * La corbeille et « Garder les deux », chacun sous sa garde, dans l'alerte de la fiche, et sous eux ce qui refuse la
	 * corbeille. La comparaison les sépare : la corbeille sous chaque document, « Garder les deux » dans son pied
	 * (`getComparePanel()`).
	 */
	protected function getDistinctButtons(Proof $eProof, bool $acceptStorage, string $source, string $size): string {

		$class = 'btn '.($size === '' ? '' : $size.' ').'btn-outline-primary';

		$buttons = $eProof->assertDelete() ? $this->getDelete($eProof, $acceptStorage, 'proof', $class) : '';
		$buttons .= $this->getDistinctKeep($eProof, $source, $class);

		$h = ($buttons === '') ? '' : '<div class="flex-buttons">'.$buttons.'</div>';
		$h .= $this->getDeleteRefusalAnnotation($eProof);

		return $h;

	}

	/**
	 * Sous un document de la comparaison, la corbeille de ce justificatif, ou ce qui la refuse : chacun des deux se
	 * supprime depuis là (le 2026-12-13).
	 */
	protected function getCompareDelete(Proof $eProof, Proof $eProofCompared, bool $acceptStorage): string {

		if($eProof->assertDelete()) {
			// La comparaison ne se relit plus une fois le doublon défait : la réponse mène à la fiche du justificatif comparé
			$gesture = $this->getDeleteGesture($eProof, $acceptStorage, 'compare');
			$h = '<div class="flex-buttons"><a '.attrs($gesture['attributes'] + ['post-compare' => $eProofCompared['id'], 'class' => 'btn btn-outline-primary']).'>'.$gesture['label'].'</a></div>';
		} else {
			$refusal = $this->getDeleteRefusalText($eProof);
			$h = ($refusal === NULL) ? '' : '<p class="util-annotation mb-0">'.$refusal.'</p>';
		}

		// Le bas d'écart sépare le geste du titre de l'autre document quand les deux colonnes s'empilent
		return ($h === '') ? '' : '<div class="mt-1 mb-2">'.$h.'</div>';

	}

	protected function getDistinctKeep(Proof $eProof, string $source, string $class): string {

		if($eProof->assertDistinct() === FALSE) {
			return '';
		}

		return '<a data-ajax="'.\structure\StructureUi::urlConnected('/proof/proof:doDistinct').'" post-id="'.$eProof['id'].'" post-source="'.$source.'" class="'.$class.'">'.s("Garder les deux").'</a>';

	}

	protected function getDeleteRefusalAnnotation(Proof $eProof): string {

		$refusal = $this->getDeleteRefusalText($eProof);

		return ($refusal === NULL) ? '' : '<p class="util-annotation mt-1 mb-0">'.$refusal.'</p>';

	}

	/**
	 * Ce qui refuse la corbeille (`Proof::getDeleteRefusal()`), en une phrase. Les écritures qui portent la pièce sont
	 * dans la section des rapprochements de la fiche (`ProofLib::fillOperationsDocumented()`).
	 */
	protected function getDeleteRefusalText(Proof $eProof): ?string {

		$refusal = $eProof->getDeleteRefusal();

		if($refusal === NULL or ($refusal === 'attached' and $eProof->canWrite() === FALSE)) {
			return NULL;
		}

		return match($refusal) {
			'documented' => s("<link>Les écritures de la pièce {document}</link> reposent sur ce justificatif, il ne peut pas être supprimé.", ['document' => encode($eProof->getDocument()), 'link' => '<a href="'.self::url($eProof).'#proof-read-links">']),
			'attached' => s("Rapproché, <link>annulez le rapprochement</link> avant de le supprimer.", ['link' => '<a href="'.$this->getDetachUrl($eProof).'">']),
			'declared' => s("Déclaré dans la demande de remboursement de la {declaration}, il ne peut pas être supprimé.", ['declaration' => new \vat\RefundUi()->getDeclarationName($eProof['cDeclarationProof']->first()['declaration'])]),
		};

	}

	/**
	 * Le rapprochement à annuler pour libérer un justificatif : le panneau d'annulation quand il n'en a qu'un, d'une
	 * opération bancaire, d'une ligne de caisse ou d'écritures, qui se détache ; la section des rapprochements sinon,
	 * où chacun garde sa roue. Une immobilisation n'a pas de panneau d'annulation (`getDetachPage()`).
	 */
	protected function getDetachUrl(Proof $eProof): string {

		$cLink = new \Collection();

		foreach(['cProofCashflow', 'cProofCash', 'cProofOperation'] as $property) {
			foreach($eProof[$property] as $eLink) {
				$cLink[] = $eLink;
			}
		}

		if($eProof['cProofAsset']->empty() and $cLink->count() === 1) {

			$eLink = $cLink->first();

			if(($eLink instanceof Cashflow and $eLink->isDeleteLocked()) === FALSE and $eLink->assertDelete()) {
				return \structure\StructureUi::urlConnected('/proof/proof:'.self::getDetachPage($eLink)).'&id='.$eLink['id'];
			}

		}

		return '#proof-read-links';

	}

	/** La TVA déduite sans facture, avec l'écriture qui la porte à modifier (Q2). */
	public function getDeductibleVatWarning(string $text, \journal\Operation $eOperation): string {

		return $this->getOperationVatBlock('util-warning', $text, $eOperation);

	}

	protected function getWithoutProofVatBlock(Proof $eProof): string {

		$eOperation = $eProof['eOperationCharge'];

		if($eOperation->empty()) {
			return '';
		}

		$text = s("L'écriture de cette opération a été passée sans TVA déduite. Le justificatif porte {vat} de TVA.", ['vat' => \util\TextUi::money($eProof['vat'], $eProof->getCurrency())]);

		return $this->getOperationVatBlock('util-block-warning mb-1', $text, $eOperation);

	}

	/** Une TVA à corriger sur une écriture, avec son lien de modification tant qu'elle se modifie. */
	protected function getOperationVatBlock(string $blockClass, string $text, \journal\Operation $eOperation): string {

		$button = NULL;

		if($eOperation->notEmpty()) {

			if($eOperation->assertUpdateFromRead()) {
				$button = '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:update').'&id='.$eOperation['id'].'" class="btn btn-sm btn-outline-primary">'.s("Modifier l'écriture").'</a>';
			} else if($eOperation->canWrite()) {
				$text .= ' '.s("Elle ne peut plus être modifiée.");
			}

		}

		$h = '<div class="'.$blockClass.'">';
			$h .= '<p>'.$text.'</p>';
			if($button !== NULL) {
				$h .= '<div class="flex-buttons">'.$button.'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Chaque valeur se change sur place, le montant avec sa TVA (`getAmountQuick()`). `$acceptRead` dit que
	 * l'offre d'aujourd'hui donne la lecture : l'entrée vers Pilotage n'a alors plus lieu d'être.
	 */
	protected function getPresentation(Proof $eProof, bool $acceptRead): string {

		$empty = '<span class="util-empty">'.s("Non renseigné").'</span>';

		// Une valeur que la lecture n'a pas écrite faute de pouvoir la confirmer (`ReaderLib::secure()`) : seul le nom
		// lu est gardé à part, il n'y a rien d'autre à montrer qu'un doute.
		// Une date écrite peut porter le sien : la pièce l'imprime avec deux années (`ReaderLib::secure()`)
		$doubtful = '<span class="util-empty">?</span>';
		$missing = fn(int $doubt): string => $eProof->isDoubted($doubt) ? $doubtful : $empty;

		// Le nom d'un tiers qui se change encore ouvre sa modification (`$quick`) : il ne peut pas aussi mener à sa fiche
		if($eProof['thirdParty']->notEmpty() and $eProof->assertCorrectProperty('thirdParty') === FALSE) {
			$thirdParty = self::getThirdPartyLabel($eProof, withLink: TRUE);
		} else if($eProof->getThirdPartyName() !== NULL) {
			$thirdParty = encode($eProof->getThirdPartyName());
		} else if($eProof->isDoubted(Proof::THIRD_PARTY)) {
			$thirdParty = self::getThirdPartyDoubtful($eProof);
		} else {
			$thirdParty = $empty;
		}
		if($eProof['date'] === NULL) {
			$date = $missing(Proof::DATE);
		} else {
			$date = \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE).($eProof->isDoubted(Proof::DATE) ? ' '.$doubtful : '');
		}
		$amount = ($eProof['amount'] === NULL) ? $missing(Proof::AMOUNT) : '<span class="util-record-lead">'.\util\TextUi::money($eProof['amount'], $eProof->getCurrency()).'</span>'.($eProof->hasNatureProperty('vatByRate') ? ' <span class="util-annotation">'.s("TTC").'</span>' : '');
		$siren = $eProof->getSiren();
		if($siren !== NULL) {
			$sirenValue = \main\DesignUi::getSiren($siren);
		} else if($eProof->isSirenDoubted()) {
			$sirenValue = $doubtful;
		} else {
			$sirenValue = $empty;
		}
		if($eProof['folder'] !== NULL) {
			$folder = self::getFolderName($eProof['folder']);
		} else if($eProof['customFolder']->notEmpty()) {
			$folder = self::getFolderName('customFolder', $eProof['customFolder']);
		} else {
			$folder = '<span class="util-empty">'.s("Non rangé").'</span>';
		}

		$eProof->setQuickAttribute('structure', \structure\Structure::getConnected()['id']);

		$quick = fn(string $property, string $value): string => ($eProof->assertCorrectProperty($property) === FALSE) ? $value : $eProof->quick($property, $value, validate: []);

		// Le nom que la structure a donné (R-40), que la tête de page ne porte plus
		$h = ($eProof['name'] !== NULL) ? \main\DesignUi::getRecordItem(s("Nom"), '<span class="proof-name">'.encode($eProof['name']).'</span>') : '';
		$h .= \main\DesignUi::getRecordItem(s("Fichier"), $this->getReadFile($eProof));

		// Un justificatif lu n'a pas de statut à montrer : ses valeurs le disent
		if($eProof->isReading()) {
			$h .= \main\DesignUi::getRecordItem(s("Statut"), \Asset::icon('hourglass-split', ['class' => 'color-accounting util-animate-turn']).' '.s("Lecture en cours"));
		} else if($eProof->isUnreadable()) {
			$h .= \main\DesignUi::getRecordItem(s("Statut"), \Asset::icon('x-lg', ['class' => 'color-danger']).' '.s("N'a pas pu être lu"));
		} else if($eProof->isReadLocked()) {
			$stamp = ($acceptRead === FALSE) ? implode('', \structure\StructureUi::getObserverEntries('getFeatureStampEntries', \structure\Structure::FEATURE_PROOF_READ, FALSE, ReadOfferUi::url())) : '';
			$h .= \main\DesignUi::getRecordItem(s("Statut"), \Asset::icon('dash-circle', ['class' => 'color-muted']).' '.s("Non lu").$stamp);
		}

		// Pendant la lecture, une valeur absente est une valeur que la lecture n'a pas encore rendue
		$shown = fn(mixed $value): bool => ($value !== NULL or $eProof->isReading() === FALSE);

		// Un mouvement d'espèces n'a ni tiers, ni TVA, ni mode de règlement, un avis de versement ni TVA ni mode
		// de règlement (`Proof::getPropertiesOutsideNature()`)
		$hasThirdParty = $eProof->hasNatureProperty('thirdParty');

		if($eProof->hasNatureProperty('amount') and $shown($eProof['amount'])) {
			$vat = $eProof->hasNatureProperty('vatByRate') ? $this->getVatLines($eProof, $missing(Proof::VAT)) : '';
			$h .= \main\DesignUi::getRecordItem(s("Montant"), '<div class="proof-read-stack">'.$this->getAmountQuick($eProof, $amount, $vat).'</div>');
		}
		// Le reste à régler d'une pièce qui déduit un acompte ne se saisit pas : la lecture le pose ou en doute.
		// Celui d'un relevé de versements est le versé, le brut moins ce que la plateforme retient, celui d'un
		// bulletin de paie le net payé au salarié
		if($eProof->isPayoutStatement()) {
			if($eProof['amountDueForPayment'] !== NULL) {
				$h .= \main\DesignUi::getRecordItem(s("Versé"), \util\TextUi::money($eProof['amountDueForPayment'], $eProof->getCurrency()));
				$h .= \main\DesignUi::getRecordItem(s("Frais et retenues"), \util\TextUi::money($eProof->getPayoutRetained(), $eProof->getCurrency()));
			}
		} else if($eProof->isPayslip()) {
			if($eProof['amountDueForPayment'] !== NULL) {
				$h .= \main\DesignUi::getRecordItem(s("Net payé"), \util\TextUi::money($eProof['amountDueForPayment'], $eProof->getCurrency()));
			}
		} else if($eProof->hasNatureProperty('amountDueForPayment') and ($eProof['amountDueForPayment'] !== NULL or $eProof->isDoubted(Proof::AMOUNT_DUE))) {
			$h .= \main\DesignUi::getRecordItem(s("Reste à régler"), ($eProof['amountDueForPayment'] === NULL) ? $doubtful : \util\TextUi::money($eProof['amountDueForPayment'], $eProof->getCurrency()));
		}
		if($eProof['installmentsWithSettled'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Échéances"), $this->getInstallments($eProof, $eProof['installmentsWithSettled'], $eProof['installmentsSettled']));
		} else if(Proof::hasInstallmentsNature($eProof['nature']) and $eProof->isDoubted(Proof::INSTALLMENTS)) {
			$h .= \main\DesignUi::getRecordItem(s("Échéances"), $doubtful);
		}
		if($shown($eProof['date'])) {
			$h .= \main\DesignUi::getRecordItem(s("Date"), $quick('date', $date));
		}
		if($hasThirdParty and $shown($eProof->getThirdPartyName())) {
			$h .= \main\DesignUi::getRecordItem(s("Tiers"), $quick('thirdParty', $thirdParty), $this->getThirdPartyAction($eProof));
		}
		if($eProof['number'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Référence"), $quick('number', encode($eProof['number'])));
		}
		if($eProof->hasNatureProperty('paymentMethod') and $shown($eProof['paymentMethod'])) {
			$h .= \main\DesignUi::getRecordItem(s("Règlement"), $quick('paymentMethod', ($eProof['paymentMethod'] === NULL) ? $empty : self::p('paymentMethod')->values[$eProof['paymentMethod']]));
		}
		// Le SIRET contient le SIREN : l'établissement se lit sous l'entreprise, comme sur la fiche d'un tiers
		if($eProof->hasNatureProperty('siren') and $shown($siren)) {
			$siret = ($eProof['siret'] === NULL) ? '' : '<div class="util-annotation">'.s("SIRET").' '.encode($eProof['siret']).'</div>';
			$h .= \main\DesignUi::getRecordItem(s("SIREN"), '<div class="proof-read-stack">'.$quick('siren', $sirenValue).$siret.'</div>');
		}
		if($eProof['eSaleDocument']->notEmpty()) {
			$eDocument = $eProof['eSaleDocument'];
			$h .= \main\DesignUi::getRecordItem(s("Vente"), '<a href="'.\external\DocumentUi::url($eDocument).'">'.\Asset::icon('basket').' '.\external\DocumentUi::getName($eDocument).'</a> '.new \external\DocumentUi()->getState($eDocument));
		}
		// L'emprunt du dossier Emprunts suit le dossier dans sa valeur : une phrase, qui revient à la ligne dans la fiche
		$h .= \main\DesignUi::getRecordItem(s("Dossier"), $eProof->quick('folder', $folder, validate: ['assertFolder']).$this->getLoanPresentation($eProof), class: $eProof['loanLink'] ? 'util-record-item-wide' : '');

		// La réponse que l'associé a donnée au dépôt, quand le dépôt la demandait encore (jusqu'au 2026-12-12) :
		// un justificatif sans réponse ou déposé par un autre n'a pas la ligne
		if($eProof['eThirdPartyAssociate']->notEmpty() and $eProof['payer'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Payé par"), $eProof->quick('payer', (self::p('payer')->values)($eProof)[$eProof['payer']], validate: ['assertPayer']));
		}

		if($eProof['email']->notEmpty()) {
			$h .= new EmailUi()->getPresentation($eProof['email']);
		}

		if($eProof['cDeclarationProof']->notEmpty()) {

			$declarations = [];

			foreach($eProof['cDeclarationProof'] as $eDeclarationProof) {
				$eDeclaration = $eDeclarationProof['declaration'];
				$declaration = s("Demande de remboursement de la {declaration}", ['declaration' => new \vat\RefundUi()->getDeclarationName($eDeclaration)]);
				$declarations[] = $eProof['isDeclarationOpen'] ? '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva').'&from='.$eDeclaration['from'].'&tab=cerfa">'.$declaration.'</a>' : $declaration;
			}

			$h .= \main\DesignUi::getRecordItem(p("Déclaration", "Déclarations", count($declarations)), implode('<br />', $declarations));

		}

		return $h;

	}

	/**
	 * Le fichier de la fiche : son poids et son nom, qu'il s'ouvre par « Voir le justificatif », ou la date de son
	 * effacement. Une page ajoutée ou retirée dans la fenêtre le redessine (`doCreateFile`, `doDeleteFile`).
	 */
	public function getReadFile(Proof $eProof): string {

		if($eProof->isErased()) {
			$h = '<span class="util-empty">'.s("Fichier effacé le {date}", ['date' => \util\DateUi::numeric($eProof['erasedAt'], \util\DateUi::DATE)]).'</span>';
		} else {

			$weight = self::getWeight($eProof['size']);

			if($eProof['files'] > 1) {
				$weight = self::getPages($eProof['files']).' · '.$weight;
			}

			$h = '<div class="util-annotation util-text-ellipsis">'.$weight.' · '.encode($eProof['fileName']).'</div>';

		}

		return '<div id="proof-read-file">'.$h.'</div>';

	}

	/**
	 * L'historique du justificatif, de la plus récente à la plus ancienne (`HistoryLib::getByProof()`), au balisage de
	 * celui d'une facture (`selling\HistoryUi::getRows()`). L'auteur ne paraît que pour qui gère la comptabilité, la
	 * page ne le lisant pas autrement.
	 */
	public function getReadHistory(Proof $eProof): string {

		$h = '<div id="proof-read-history" class="util-block bg-secondary-tint" style="order: var(--util-layout-aside-rank-history)">';
			$h .= '<h3>'.s("Historique").'</h3>';
			$stepItems = '';

			foreach($eProof['history'] as $row) {

				$tint = match($row['type']) {
					'create', 'email', 'invoicing' => 'var(--secondary-on-white, var(--secondary))',
					'attach', 'write' => 'var(--accounting)',
					'detach', 'trash', 'erase' => 'var(--muted)',
					'sale' => 'var(--commercialisation)',
					default => NULL,
				};

				$more = \util\DateUi::numeric($row['date'], \util\DateUi::DATE_HOUR_MINUTE);

				if($row['user']->notEmpty()) {
					$more = s("{date} · par {user}", ['date' => $more, 'user' => $row['user']->getName()]);
				}

				$stepContent = '<div>'.$this->getHistoryLabel($row).'</div>';
				$stepContent .= '<div class="util-annotation">'.$more.'</div>';
				$stepItems .= \main\DesignUi::getProcedureStep($stepContent, tint: $tint);

			}

			$h .= \main\DesignUi::getProcedure($stepItems, 'dots', class: 'mb-0');
		$h .= '</div>';

		return $h;

	}

	protected function getHistoryLabel(array $row): string {

		$data = $row['data'];
		$count = $row['count'];

		// La date de l'élément rapproché, gardée par la trace : un élément supprimé depuis se dit encore
		$date = fn(?array $ref): ?string => ($ref === NULL or isset($ref['date']) === FALSE) ? NULL : \util\DateUi::numeric($ref['date'], \util\DateUi::DATE);

		return match($row['type']) {
			'create' => ($row['channel'] === \securing\Log::API) ? s("Déposé par une application") : s("Déposé"),
			'email' => s("Reçu par e-mail"),
			'read' => s("Lecture et extraction du document"),
			'unreadable' => s("Lecture et extraction du document impossibles"),
			'invoicing' => s("Même facture reçue en facture électronique"),
			'sale' => s("Vente créée"),
			'attach' => match($data['target']) {
				'cashflow' => ($count > 1) ?
					p("Rapproché de {value} opération bancaire", "Rapproché de {value} opérations bancaires", $count) :
					(($date($data['cashflow']) === NULL) ? s("Rapproché d'une opération bancaire") : s("Rapproché de l'opération bancaire du {date}", ['date' => $date($data['cashflow'])])),
				'cash' => ($count > 1) ?
					p("Rapproché de {value} ligne du cahier de caisse", "Rapproché de {value} lignes du cahier de caisse", $count) :
					(($date($data['cash']) === NULL) ? s("Rapproché d'une ligne du cahier de caisse") : s("Rapproché de la ligne du cahier de caisse du {date}", ['date' => $date($data['cash'])])),
				'operationGroup' => ($count > 1) ?
					p("Rapproché de {value} groupe d'écritures", "Rapproché de {value} groupes d'écritures", $count) :
					(($date($data['operationGroup']) === NULL) ? s("Rapproché d'écritures comptables") : s("Rapproché des écritures du {date}", ['date' => $date($data['operationGroup'])])),
				'asset' => p("Rapproché de {value} immobilisation", "Rapproché de {value} immobilisations", $count),
			},
			'detach' => match($data['target']) {
				'cashflow' => s("Rapprochement d'une opération bancaire annulé"),
				'cash' => s("Rapprochement d'une ligne du cahier de caisse annulé"),
				'operationGroup' => s("Rapprochement d'écritures comptables annulé"),
				'asset' => s("Rapprochement d'une immobilisation annulé"),
			},
			'write' => $this->getHistoryWrite($data['nOperation'], $data['operationGroup']['hash'], $row['eFinancialYear']),
			'trash' => s("Mis à la corbeille"),
			'untrash' => s("Restauré"),
			'erase' => s("Fichier effacé à la fin de sa conservation"),
			'distinctDuplicate' => s("Gardé à côté du justificatif déjà déposé"),
			'distinctOriginal' => s("Gardé à côté de son doublon probable"),
			'distinctInvoicing' => s("Gardé à côté de la facture électronique"),
		};

	}

	/**
	 * Les écritures créées depuis le justificatif ou depuis ce qu'il rapproche, vers leur groupe du livre journal tant
	 * que l'exercice existe.
	 */
	protected function getHistoryWrite(int $nOperation, string $hash, \financialYear\FinancialYear $eFinancialYear): string {

		$text = p("{value} écriture comptable créée", "{value} écritures comptables créées", $nOperation);

		if($eFinancialYear->empty()) {
			return $text;
		}

		return '<a href="'.self::urlOperationGroup($eFinancialYear, $hash).'">'.$text.'</a>';

	}

	/**
	 * Une ligne par échéance, cochée quand une opération rattachée la règle.
	 */
	protected function getInstallments(Proof $eProof, array $installments, int $settled): string {

		$h = '<div class="proof-read-stack">';
			$h .= '<div class="proof-installments">';
				foreach($installments as $installment) {
					$h .= '<div>'.\util\DateUi::numeric($installment['date'], \util\DateUi::DATE).'</div>';
					$h .= '<div class="text-end">'.\util\TextUi::money($installment['amount'], $eProof->getCurrency()).'</div>';
					$h .= '<div>'.($installment['settled'] ? \Asset::icon('check-lg', ['class' => 'color-success']) : '').'</div>';
				}
			$h .= '</div>';
			$h .= '<div class="util-annotation">'.p("{value} réglée sur {total}", "{value} réglées sur {total}", $settled, ['total' => count($installments)]).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le montant se change avec sa TVA, que `vatOverAmount` vérifie contre lui. Rattaché, un justificatif
	 * qui a son montant ne laisse plus changer que la TVA qui manque.
	 */
	protected function getAmountQuick(Proof $eProof, string $amount, string $vat): string {

		if($eProof->assertCorrectProperty('amount')) {
			return $eProof->quick('amount', $amount.'<div class="util-annotation">'.$vat.'</div>', validate: []);
		}

		if($eProof->assertCorrectProperty('vatByRate')) {
			return $amount.'<div class="util-annotation">'.$eProof->quick('vatByRate', $vat, validate: []).'</div>';
		}

		return $amount.'<div class="util-annotation">'.$vat.'</div>';

	}

	protected function getThirdPartyAction(Proof $eProof): string {

		if($eProof->assertCorrectProperty('thirdParty') === FALSE) {
			return '';
		}

		$eThirdPartyRetained = $eProof['eThirdPartyRetained'];

		if($eThirdPartyRetained->notEmpty()) {

			$body = [
				'structure' => \structure\Structure::getConnected()['id'],
				'id' => $eProof['id'],
				'property' => 'thirdParty',
				'thirdParty' => $eThirdPartyRetained['id'],
				'retained' => 1,
			];

			return '<a data-ajax="'.\util\FormUi::getQuickUrl($eProof).'" '.attrAjaxBody($body).' class="btn btn-sm btn-outline-primary">'.\Asset::icon('check-lg').' '.s("Retenir {value}", encode($eThirdPartyRetained['name'])).'</a>';

		}

		// Choisir parmi les tiers d'abord, la création ne venant qu'en dernière ligne de la liste
		// (`ThirdPartyUi::getAutocompleteCreate()`) : la proposer d'emblée créait des doublons (décidé le 2026-12-12)
		if($eProof->acceptCreateThirdParty()) {
			return $eProof->quick('thirdParty', '<span class="btn btn-sm btn-outline-primary">'.\Asset::icon('search').' '.s("Choisir le tiers").'</span>', validate: []);
		}

		return '';

	}

	/**
	 * Une structure qui n'est pas redevable ne déclare pas la TVA dans Ouvretaferme, mais doit celle d'une
	 * pièce autoliquidée sans la déduire (CGI, art. 283, 2 et 293 E, I) : la fiche le lui dit.
	 */
	protected function getAutoLiquidationInfo(Proof $eProof): string {

		if($eProof->isAutoLiquidated() === FALSE or $eProof['isVatRequired']) {
			return '';
		}

		$h = '<div class="util-block-info mt-1">';
			$h .= '<h4>'.s("Vous devez la TVA de cette facture").'</h4>';
			$h .= '<p>'.s("Le fournisseur ne vous facture pas la TVA, vous la devez à sa place. Déclarez-la et payez-la sur une déclaration de TVA (formulaire 3310-CA3). Pour un service, c'est celle du mois de la prestation, ou du mois de l'acompte s'il a été versé avant. Pour un bien, c'est celle du mois qui suit la livraison, ou du mois de la facture si elle a été émise avant le 15 de ce mois. Elle ne se déduit pas. Cette déclaration demande un numéro de TVA intracommunautaire, que vous obtenez auprès de votre service des impôts des entreprises.").'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le tiers d'un justificatif dans une liste : le tiers, ou le nom lu, ou le constat qu'aucun n'a été
	 * trouvé. Ce constat n'a sa place que dans une colonne du tiers, celle des rapprochements : sous le nom
	 * d'une ligne, où le tiers ne s'écrit qu'à part du nom (`hasThirdPartyApart()`), un vide ne dit pas
	 * qu'il manque. `$withLink` mène à la fiche du tiers posé, sauf sur une ligne déjà entièrement
	 * cliquable, où un lien ferait un second geste.
	 */
	public static function getThirdPartyLabel(Proof $eProof, bool $withLink = FALSE): string {

		// Un mouvement d'espèces ou un relevé bancaire n'a pas de tiers à trouver : la colonne dit la nature
		if($eProof->isCashMovement() or $eProof->isBankStatement()) {
			return self::getNature($eProof);
		}

		if($withLink and $eProof['thirdParty']->notEmpty()) {
			return '<a href="'.\thirdParty\ThirdPartyUi::viewUrl(\structure\Structure::getConnected(), $eProof['thirdParty']).'">'.encode($eProof['thirdParty']['name']).'</a>';
		}

		if($eProof->getThirdPartyName() !== NULL) {
			return encode($eProof->getThirdPartyName());
		}

		if($eProof->isDoubted(Proof::THIRD_PARTY)) {
			return self::getThirdPartyDoubtful($eProof);
		}

		return '<span class="util-empty">'.s("Tiers non trouvé").'</span>';

	}

	/**
	 * Le nom lu que rien n'a confirmé (`ReaderLib::secure()`) ne nomme personne : il se montre à l'écart
	 * d'un tiers, pour que l'utilisateur choisisse le tiers lui-même.
	 */
	protected static function getThirdPartyDoubtful(Proof $eProof): string {

		return '<span class="util-empty">'.s("{value} (lecture incertaine)", '<i>'.encode($eProof['thirdPartyNameDoubtful']).'</i>').'</span>';

	}

	/**
	 * Le tiers auquel est attribuée une opération bancaire rattachée à coup quasi sûr, quand ce n'est pas
	 * celui de la pièce (`WritingLib::getThirdPartiesByCashflow()`). Un constat, sans geste : un tiers
	 * posé sur un justificatif rattaché ne se corrige plus (`Proof::acceptCorrectProperty()`), et un tiers
	 * que le rattachement n'a pas retenu l'a été pour un doute, qu'un bouton effacerait.
	 */
	protected function getThirdPartyCashflow(Proof $eProof): string {

		$cThirdParty = $eProof['cThirdPartyCashflow'];

		if($cThirdParty->empty()) {
			return '';
		}

		$names = $cThirdParty->makeArray(fn(\thirdParty\ThirdParty $eThirdParty) => '<b>'.encode($eThirdParty['name']).'</b>');

		if(count($names) > 1) {
			$nameLast = array_pop($names);
			$text = s("L'opération bancaire rattachée est attribuée à plusieurs tiers, {value}.", implode(', ', $names).' '.s("et").' '.$nameLast);
		} else if($eProof['thirdParty']->notEmpty()) {
			$text = s("L'opération bancaire rattachée est attribuée à un autre tiers, {value}.", $names[0]);
		} else {
			$text = s("L'opération bancaire rattachée est attribuée au tiers {value}.", $names[0]);
		}

		return '<p class="color-muted mt-1">'.$text.'</p>';

	}

	/**
	 * Sous le montant, une ligne grise par taux, comme le total d'une vente. Une pièce autoliquidée ne
	 * facture aucune TVA : la ligne le dit, avec la TVA due au taux normal pour une structure qui la
	 * déclare (`WritingLib::getAutoLiquidationDue()`).
	 */
	protected function getVatLines(Proof $eProof, string $empty): string {

		if($eProof->isAutoLiquidated()) {

			if($eProof['isVatRequired'] and $eProof['autoLiquidationDue'] !== NULL) {
				return s("TVA autoliquidée, {amount} à {rate} %", ['amount' => \util\TextUi::money($eProof['autoLiquidationDue']['amount'], $eProof->getCurrency()), 'rate' => \util\TextUi::number($eProof['autoLiquidationDue']['rate'], NULL)]);
			}

			return s("TVA autoliquidée");

		}

		if($eProof['vatByRate'] === NULL) {
			return s("dont TVA {value}", $empty);
		}

		$lines = [];

		foreach($eProof['vatByRate'] as $rate) {
			$lines[] = s("dont TVA {rate} % {amount}", ['rate' => \util\TextUi::number((float)$rate['rate'], NULL), 'amount' => \util\TextUi::money($rate['amount'], $eProof->getCurrency())]);
		}

		return implode('<br/>', $lines);

	}

	protected function getVat(Proof $eProof, string $empty): string {

		if($eProof['vatByRate'] === NULL) {
			return $empty;
		}

		if(count($eProof['vatByRate']) === 1) {
			return \util\TextUi::money($eProof['vatByRate'][0]['amount'], $eProof->getCurrency());
		}

		$lines = [];

		foreach($eProof['vatByRate'] as $rate) {
			$lines[] = s("{amount} à {rate} %", ['amount' => \util\TextUi::money($rate['amount'], $eProof->getCurrency()), 'rate' => \util\TextUi::number($rate['rate'])]);
		}

		return implode('<br/>', $lines);

	}

	/**
	 * Le contenu et sa colonne de côté. Le panneau de rattachement d'une ligne n'a d'aperçu qu'une fois une ligne
	 * regardée (PA-3) : `$optional` retire la colonne tant qu'elle est vide.
	 */
	protected function getLayout(string $content, string $side, bool $optional = FALSE): string {

		return \main\DesignUi::getLayoutAside($content, $side, NULL, $optional, sideAttributes: ['data-proof-side' => '']);

	}

	/**
	 * Le pied du panneau de rattachement d'une ligne : ce qui est coché, compté par `ProofAttach` à chaque
	 * case, et le bouton, hors du formulaire qu'il soumet. `$checked` est ce qui est coché à l'ouverture,
	 * les justificatifs rattachés qui peuvent se détacher et la proposition cochée d'office, d'où
	 * « Enregistrer » quand la ligne en porte un, puisque le bouton peut aussi détacher (décision du
	 * 2026-10-05). `$listed` dit si une table porte déjà une case qui se coche ou se décoche : sans elle,
	 * le bouton n'a rien à envoyer et ne paraît qu'avec la première ligne qu'une recherche ou un dépôt
	 * pose (PA-5).
	 *
	 * `$commission` : ce que le seul justificatif coché à l'ouverture ferait du règlement de la vente ou de
	 * la facture (`getCommissionAttach()`), que `ProofAttach.summarize()` dit ensuite d'après la case cochée.
	 */
	protected function getAttachFooter(\util\FormUi $form, string $id, string $submit, int $checked, bool $listed, ?string $commission = NULL): string {

		$one = s("1 justificatif sélectionné.");
		$many = s("{count} justificatifs sélectionnés.", ['count' => '{count}']);

		$summary = match($checked) {
			0 => '',
			1 => $one.($commission === NULL ? '' : ' '.$commission),
			default => str_replace('{count}', $checked, $many)
		};

		$h = '<p class="mb-1 proof-attach-summary'.($summary === '' ? ' hide' : '').'" data-form="'.$id.'" data-one="'.encode($one).'" data-many="'.encode($many).'">'.$summary.'</p>';
		$h .= '<div class="flex-buttons proof-attach-submit'.($listed ? '' : ' hide').'" data-form="'.$id.'">';
			$h .= $form->submit($submit, ['form' => $id, 'data-waiter' => s("Rapprochement en cours...")]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les cibles que la structure peut atteindre (`targets`), une par onglet, qui se changent sans requête.
	 */
	protected function getTargets(Proof $eProof, \Collection $cCashflow, \Collection $cCash, \Collection $cOperation): string {

		$targets = [];

		// Sous 576 px, le nom court : les trois onglets tiennent sur la ligne d'un téléphone sans défiler. Deux nœuds,
		// car le nom court n'est pas un morceau du nom entier, et le CSS ne tire pas l'un de l'autre
		$name = fn(string $long, string $short) => '<span class="hide-xs-down">'.$long.'</span><span class="hide-sm-up">'.$short.'</span>';

		$selected = $eProof['attachState']['proofTab'];

		foreach($eProof['targets'] as $target) {
			$targets[$target] = match($target) {
				'cashflow' => [$name(s("Opérations bancaires"), s("Banque")), $this->getCashflowRows($eProof, $cCashflow)],
				'cash' => [$name(s("Opérations de caisse"), s("Caisse")), $this->getCashRows($eProof, $cCash, FALSE)],
				'operation' => [$name(s("Écritures comptables"), s("Écritures")), $this->getOperationRows($eProof, $cOperation, FALSE)],
			};
		}

		$h = '<div class="tabs tabs-h tabs-h-fold">';

			if(count($targets) > 1) {
				$h .= '<div class="tabs-item tabs-sub mb-1">';
					foreach($targets as $target => [$name]) {
						$h .= \main\DesignUi::getTabItem($target, $name, $target === $selected);
					}
				$h .= '</div>';
			}

			foreach($targets as $target => [, $rows]) {

				$h .= '<div class="tab-panel'.($target === $selected ? ' selected' : '').'" data-tab="'.$target.'">';
					$h .= $this->getSearch(s("Libellé, montant, date..."), \structure\StructureUi::urlConnected('/proof/proof:candidates').'&id='.$eProof['id'].'&target='.$target, $eProof['attachState']['proofSearch'][$target] ?? '');
					$h .= ($target === 'cashflow') ? $this->getCashflowTable($eProof, $rows, FALSE) : $this->getTable($target, s("Libellé"), $rows, rated: $eProof['ratable']);
					$h .= $this->getExpand($target, FALSE, $eProof['candidatesHidden'][$target], FALSE);
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La recherche d'une table de candidats. Sans nom, le champ ne part pas avec le formulaire qui
	 * l'entoure, et `ProofAttach` empêche Entrée de le soumettre. `$value` est la recherche qu'on y avait laissée,
	 * que `ProofAttach.restore()` rejoue.
	 */
	public function getSearch(string $placeholder, string $url, string $value = ''): string {

		$form = new \util\FormUi();

		return $form->inputGroup(
			$form->addon(\Asset::icon('search')).
			'<input type="search" class="form-control" placeholder="'.$placeholder.'" value="'.encode($value).'" data-url="'.$url.'" oninput="ProofAttach.search(this)" onkeydown="ProofAttach.keep(event, this)"/>',
			['class' => 'mb-1']
		);

	}

	/**
	 * Les justificatifs du panneau d'une ligne se cochent (`proof`). Les opérations de la fiche se
	 * rattachent par le bouton de leur dernière colonne, et portent leur indice et ses critères comme
	 * les propositions, sur la même grille (`getSuggestionTable()`). Au téléphone, l'indice se lit seul.
	 */
	/**
	 * `$rated` dit si les lignes portent un indice : sans lui, la table n'a ni la colonne Confiance ni
	 * celles des critères. Une recherche ne remplace que le corps, dont les lignes suivent la même
	 * propriété du justificatif (`getCandidateRow()`).
	 */
	protected function getTable(string $target, string $label, string $rows, bool $head = TRUE, bool $rated = TRUE): string {

		$checkable = ($target === 'proof');
		$confidence = ($checkable === FALSE and $rated);
		// Les lignes de la fiche passent en cartes au téléphone (`getCandidateRow()`) ; le panneau d'une ligne garde sa
		// table, où la case choisit les justificatifs à rattacher
		$class = $checkable ? 'tr-even' : 'tr-hover util-table-stack util-list-cards util-list-cards-check';

		$h = '<table class="proof-candidates '.$class.'" data-target="'.$target.'">';

			$h .= '<colgroup>';
				if($checkable) {
					$h .= '<col class="proof-candidates-control"/>';
				}
				$h .= '<col class="proof-candidates-date hide-sm-down"/>';
				$h .= '<col/>';
				$h .= '<col class="proof-candidates-amount"/>';
				if($confidence) {
					$h .= $this->getConfidenceColumns();
				}
				$h .= '<col class="'.($checkable ? 'proof-candidates-look' : 'proof-candidates-action').'"/>';
			$h .= '</colgroup>';

			if($head) {

				$h .= '<thead>';
					$h .= '<tr>';
						if($checkable) {
							$h .= '<th></th>';
						}
						$h .= '<th class="hide-sm-down">'.s("Date").'</th>';
						$h .= '<th>'.$label.'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						if($confidence) {
							$h .= $this->getConfidenceHeaders();
						}
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

			}

			$h .= '<tbody>'.$rows.'</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Une recherche cherche parmi tous les candidats de la fiche, qui n'ont donc de bouton qu'hors
	 * recherche. Les justificatifs du panneau d'une ligne n'ont de liste qu'avec une recherche, et leur
	 * bouton ne paraît qu'avec elle (PA-2).
	 */
	public function getExpand(string $target, bool $expanded, bool $hidden, bool $searching): string {

		$listed = match($target) {
			'cashflow', 'cash', 'operation' => ($searching === FALSE),
			'proof' => $searching,
		};

		$h = '<div data-expanded="'.($expanded ? 1 : 0).'">';

			if(
				$listed and
				($expanded or $hidden)
			) {

				$label = $expanded ?
					match($target) {
						'cashflow' => s("Masquer les opérations déjà traitées"),
						'cash' => s("Masquer les lignes de caisse déjà traitées"),
						'operation' => s("Masquer les écritures déjà traitées"),
						'proof' => s("Masquer les justificatifs déjà rapprochés"),
					} :
					match($target) {
						'cashflow' => s("Afficher aussi les opérations déjà traitées"),
						'cash' => s("Afficher aussi les lignes de caisse déjà traitées"),
						'operation' => s("Afficher aussi les écritures déjà traitées"),
						'proof' => s("Afficher aussi les justificatifs déjà rapprochés"),
					};

				$h .= '<p class="mt-1"><a class="btn btn-sm btn-outline-primary" onclick="ProofAttach.expand(this)">'.$label.'</a></p>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getCandidateRows(Proof $eProof, string $target, \Collection $cElement, bool $searching): string {

		return match($target) {
			'cashflow' => $this->getCashflowRows($eProof, $cElement),
			'cash' => $this->getCashRows($eProof, $cElement, $searching),
			'operation' => $this->getOperationRows($eProof, $cElement, $searching),
		};

	}

	/** La pastille de l'indice et ses quatre critères, dans la liste comme dans les propositions. */
	protected function getConfidenceColumns(): string {
		return '<col class="proof-candidates-confidence"/>'.str_repeat('<col class="proof-candidates-reason hide-sm-down"/>', count(self::SUGGESTION_REASONS));
	}

	// Sous 576 px, « Confiance » ne tient pas dans sa colonne : la pastille se lit seule
	protected function getConfidenceHeaders(): string {

		$h = '<th class="text-center"><span class="hide-xs-down">'.s("Confiance").'</span></th>';

		foreach(self::SUGGESTION_REASONS as $reason) {
			$h .= '<th class="td-min-content hide-sm-down">'.self::getReasonHead($reason).'</th>';
		}

		return $h;

	}

	public static function getReasonHead(int $reason): string {

		return match($reason) {
			\preaccounting\Suggestion::DATE => \Asset::icon('calendar-range'),
			\preaccounting\Suggestion::THIRD_PARTY => \Asset::icon('person'),
			\preaccounting\Suggestion::REFERENCE => '#',
			\preaccounting\Suggestion::AMOUNT => \Asset::icon('currency-euro'),
			\preaccounting\Suggestion::PAYMENT_METHOD => \Asset::icon('wallet2'),
		};

	}

	/** Le picto d'une cible, qui mène à elle quand elle a une page, et son libellé, avec sa date au téléphone. */
	protected function getBadgeLabel(string $badge, string $label, string $date): string {

		\Asset::css('preaccounting', 'reconciliate.css');

		$h = '<div class="reconciliate-badge-container">';
			$h .= $badge.' <div>'.$label.'<div class="util-annotation hide-md-up">'.$date.'</div></div>';
		$h .= '</div>';

		return $h;

	}

	protected function getCashflowBadge(\bank\Cashflow $eCashflow): string {
		return '<a href="'.\bank\CashflowUi::url($eCashflow).'" class="reconciliate-badge badge badge-accounting">'.\Asset::icon('bank').'</a>';
	}

	protected function getCashBadge(\cash\Cash $eCash, ?string $url = NULL): string {
		return '<a href="'.($url ?? \cash\CashUi::getUrl($eCash)).'" class="reconciliate-badge badge" style="'.\util\ColorUi::getBadgeStyle($eCash['register']['color']).'">'.\Asset::icon('cash-coin').'</a>';
	}

	protected function getOperationBadge(): string {
		return '<div class="reconciliate-badge badge badge-accounting">'.\Asset::icon('journal-bookmark').'</div>';
	}

	/**
	 * Les propositions de la fiche se lisent comme au rapprochement bancaire (`ReconciliateUi::list()`), le
	 * justificatif au-dessus de l'opération, sans cases à cocher : une fiche n'a pas d'action groupée. Sans case, le titre de
	 * groupe par indice du rapprochement ne porterait rien que la colonne Confiance ne dise déjà. Ni le moyen
	 * de paiement ni la référence n'ont de colonne : un justificatif ne compare pas le premier, et la seconde
	 * ne compte que par son critère, que les icônes de droite montrent avec les autres pour expliquer
	 * l'indice. La table prend la grille de la liste à la main qui la suit (`getTable()`), et s'y replie
	 * de même au téléphone.
	 */
	protected function getSuggestionTable(Proof $eProof): string {

		$ui = new \preaccounting\ReconciliateUi();

		// Une proposition se fait aussi sur un justificatif dont la lecture n'a rendu ni date ni montant
		$proofDate = ($eProof['date'] === NULL) ? self::getMissing($eProof) : \util\DateUi::numeric($eProof['date']);

		$h = '<table class="reconciliate-table proof-proposed-grid">';

			$h .= '<colgroup>';
				$h .= '<col class="proof-candidates-date hide-sm-down"/>';
				$h .= '<col/>';
				$h .= '<col class="proof-candidates-amount"/>';
				$h .= $this->getConfidenceColumns();
				$h .= '<col class="proof-candidates-action"/>';
			$h .= '</colgroup>';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="hide-sm-down">'.s("Date").'</th>';
					$h .= '<th>'.s("Rapprochement").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= $this->getConfidenceHeaders();
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($eProof['cSuggestion'] as $eSuggestion) {

				[$date, $badge, $label, $amount] = match($eSuggestion['source']) {
					Suggestion::CASHFLOW => [
						$eSuggestion['cashflow']['date'],
						$this->getCashflowBadge($eSuggestion['cashflow']),
						encode($eSuggestion['cashflow']->getMemo()),
						$eSuggestion['cashflow']['amount'],
					],
					Suggestion::CASH => [
						$eSuggestion['cash']['date'],
						$this->getCashBadge($eSuggestion['cash']),
						self::getCashLabel($eSuggestion['cash']),
						$eSuggestion['cash']->getSignedAmountIncludingVat(),
					],
					Suggestion::OPERATION => [
						$eSuggestion['eOperation']['date'],
						$this->getOperationBadge(),
						encode($eSuggestion['eOperation']['description']),
						$eSuggestion['eOperation']['signedAmount'],
					],
				};

				// Une opération qui règle une échéance se montre en face d'elle, le total restant sur la fiche
				[$documentDate, $documentAmount] = ($eSuggestion['installment'] === NULL) ?
					[$proofDate, ($eProof['amount'] === NULL) ? self::getMissing($eProof) : \util\TextUi::money($eProof['amount'])] :
					[\util\DateUi::numeric($eSuggestion['installment']['date']), \util\TextUi::money($eSuggestion['installment']['amount'])];

				$h .= '<tbody>';

					$h .= '<tr class="tr-bold">';
						$h .= '<td class="hide-sm-down">'.$documentDate.'</td>';
						$h .= '<td>'.$this->getBadgeLabel('<div class="reconciliate-badge badge badge-accounting">'.\Asset::icon('paperclip').'</div>', encode(self::getName($eProof)), $documentDate).'</td>';
						$h .= '<td class="text-end">';
							$h .= $documentAmount;
							// Un paiement se rapproche du reste à régler d'une pièce qui déduit un acompte (`Proof::hasAmountDue()`),
							// qu'un groupe d'écritures, au TTC, ne compare pas
							if($eSuggestion['source'] !== Suggestion::OPERATION and $eProof->hasAmountDue()) {
								$amountDue = ['amount' => \util\TextUi::money($eProof['amountDueForPayment'])];
								if($eProof->isPayoutStatement()) {
									$amountDueLabel = s("Versé {amount}", $amountDue);
								} else if($eProof->isPayslip()) {
									$amountDueLabel = s("Net payé {amount}", $amountDue);
								} else {
									$amountDueLabel = s("Reste à régler {amount}", $amountDue);
								}
								$h .= '<div class="util-annotation">'.$amountDueLabel.'</div>';
							}
						$h .= '</td>';
						$h .= '<td></td>';
						$h .= str_repeat('<td class="hide-sm-down"></td>', count(self::SUGGESTION_REASONS));
						$h .= '<td></td>';
					$h .= '</tr>';

					$h .= '<tr>';
						$h .= '<td class="hide-sm-down">';
							$h .= \util\DateUi::numeric($date);
							// La date d'achat écrite dans le libellé est celle que l'indice a comparée (SuggestionLib::getPurchaseDate()) ;
							// égale à celle de l'opération, elle ne ferait que la répéter
							if($eSuggestion['datePurchase'] !== NULL and $eSuggestion['datePurchase'] !== $date) {
								$h .= '<div class="util-annotation">'.s("Achat le {date}", ['date' => \util\DateUi::numeric($eSuggestion['datePurchase'])]).'</div>';
							}
						$h .= '</td>';
						$h .= '<td>'.$this->getBadgeLabel($badge, $label, \util\DateUi::numeric($date)).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($amount).'</td>';
						$h .= '<td class="text-center td-vertical-align-top" rowspan="2">'.$ui->confidence($eSuggestion['confidence']).'</td>';
						$h .= $this->getSuggestionCells($eSuggestion, hide: 'hide-sm-down');
						$h .= '<td rowspan="2"></td>';
					$h .= '</tr>';

					$h .= '<tr>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td colspan="2">'.$this->getSuggestionActions($eSuggestion, 'read').'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les critères d'une proposition, une cellule chacun : sur la fiche, sur la page des rapprochements, et
	 * sur une ligne de la liste à la main, où une ligne que rien ne note les laisse vides. Une proposition
	 * les étend sur la ligne de l'opération et celle des gestes (`$rowspan`). `$hide` est la classe qui les retire
	 * au téléphone, où l'indice se lit seul : `hide-sm-down` dans une table, `util-table-stack-table-only` dans une liste
	 * qui passe en cartes.
	 */
	public function getSuggestionCells(Suggestion $eSuggestion, int $rowspan = 2, string $hide = ''): string {

		$class = 'td-min-content'.($rowspan > 1 ? ' td-vertical-align-top' : '').($hide === '' ? '' : ' '.$hide);
		$span = ($rowspan > 1) ? ' rowspan="'.$rowspan.'"' : '';
		$reasons = \preaccounting\SuggestionUi::p('reason')->values;

		$h = '';

		foreach(self::SUGGESTION_REASONS as $reason) {

			if($eSuggestion->empty()) {
				$h .= '<td class="'.$class.'"'.$span.'></td>';
			} else {
				// Le nom du critère, que la carte d'une proposition imprime devant sa coche au téléphone (util-table-stack)
				$h .= '<td class="'.$class.'"'.$span.' data-label="'.$reasons[$reason].'">'.$this->getSuggestionReason($eSuggestion, $reason).'</td>';
			}

		}

		return $h;

	}

	public function getSuggestionReason(Suggestion $eSuggestion, int $reason): string {

		// Une date à un jour près compte double (SuggestionLib::computeConfidence()), sa coche aussi
		if($reason === \preaccounting\Suggestion::DATE and $eSuggestion['dateClose']) {
			return '<span class="color-success">'.\Asset::icon('check-all').'</span>';
		}

		// Un justificatif ne compte le montant qu'au centime, il n'a jamais d'écart à signaler
		return new \preaccounting\ReconciliateUi()->reason($eSuggestion['reason'], FALSE, $reason);

	}

	/**
	 * Les gestes d'une proposition, que `getSuggestionActions()` pose en boutons sur la fiche et
	 * `\preaccounting\ReconciliateUi::getRow()` sur la page des rapprochements, où « Corriger » s'y
	 * ajoute : il ouvre « Corriger le justificatif », qui se referme sur la page. Un justificatif proposé est
	 * pris à l'onglet à traiter, qui écarte les rattachés (`ProofLib::getTodoSql()`), et la correction vaut alors la modification (`Proof::acceptEdit()`).
	 * Chaque geste porte sa clé (`accept`, `reject`, `correct`), qui permet à un appelant d'en ranger un à part.
	 */
	public function getSuggestionGestures(Suggestion $eSuggestion, string $origin): array {

		$post = [
			'post-id' => $eSuggestion['proof']['id'],
			'post-suggestion' => $eSuggestion['id'],
			'post-origin' => $origin,
		];

		$gestures = [
			'accept' => ['label' => s("Rapprocher"), 'icon' => 'hand-thumbs-up', 'disabled' => FALSE, 'attributes' => ['data-ajax' => \structure\StructureUi::urlConnected('/proof/proof:doAccept')] + $post + ['data-waiter' => s("Rapprochement en cours...")]],
			'reject' => ['label' => s("Ignorer"), 'icon' => 'hand-thumbs-down', 'disabled' => FALSE, 'attributes' => ['data-ajax' => \structure\StructureUi::urlConnected('/proof/proof:doReject')] + $post + ['data-confirm' => self::getRejectConfirm(), 'data-waiter' => s("Enregistrement en cours...")]],
		];

		if($origin === 'reconciliate' and $eSuggestion['proof']->assertCorrect()) {
			$gestures['correct'] = ['label' => s("Corriger"), 'icon' => 'pencil', 'disabled' => FALSE, 'attributes' => ['href' => self::urlComplete($eSuggestion['proof'], 'reconciliate')]];
		}

		return $gestures;

	}

	public function getSuggestionActions(Suggestion $eSuggestion, string $origin): string {

		$h = '<div class="flex-buttons">';

			foreach($this->getSuggestionGestures($eSuggestion, $origin) as $gesture) {
				$h .= '<a '.attrs($gesture['attributes'] + ['class' => 'btn btn-outline-primary btn-sm']).'>'.\Asset::icon($gesture['icon']).' '.$gesture['label'].'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ignorer une proposition ne se défait pas, comme « Ignorer » au rapprochement bancaire : la confirmation le dit
	 * avec le verbe du bouton qu'elle suit.
	 */
	protected static function getRejectConfirm(): string {
		return s("Confirmez-vous ignorer cette proposition ? Elle ne vous sera plus jamais faite.");
	}

	protected function getReject(Suggestion $eSuggestion, string $origin): string {
		return '<div class="mt-1"><a data-ajax="'.\structure\StructureUi::urlConnected('/proof/proof:doReject').'" post-id="'.$eSuggestion['proof']['id'].'" post-suggestion="'.$eSuggestion['id'].'" post-origin="'.$origin.'" class="btn btn-outline-primary btn-xs" data-confirm="'.self::getRejectConfirm().'">'.\Asset::icon('hand-thumbs-down').' '.s("Ignorer").'</a></div>';

	}

	protected function getCashflowRows(Proof $eProof, \Collection $cCashflow): string {

		$cashflowUi = new \bank\CashflowUi();
		$eStructure = \structure\Structure::getConnected();

		$h = '';

		foreach($cCashflow as $eCashflow) {
			// La pastille de l'indice se lit au téléphone avec les repères de l'opération, sa colonne restant au bureau
			$mark = ($eProof['ratable'] and $eCashflow['eSuggestion']->notEmpty()) ? '<span class="util-table-stack-card-only">'.$this->getCandidateConfidence($eCashflow['eSuggestion']['confidence']).'</span>' : '';

			$h .= $cashflowUi->getChoiceRow(
				$eStructure,
				$eCashflow,
				$this->getCashflowNote($eCashflow),
				$this->getCashflowConfidence($eProof, $eCashflow['eSuggestion']),
				$this->getAttachButton($eProof, 'cashflow', $eCashflow['id']),
				$mark,
				$this->getAttachCheckbox($eProof, 'cashflow', $eCashflow['id'], $eCashflow['amount']),
				\bank\CashflowUi::url($eCashflow).'?'.self::getOriginQuery($eProof),
				$this->getAttachSwipe($eProof, 'cashflow', $eCashflow['id'])
			);
		}

		return $h;

	}

	/**
	 * L'indice d'une opération et ses critères, qui disent d'où il vient, comme sur les propositions
	 * (`getSuggestionTable()`). Les critères tiennent dans une cellule, sous-grille de ses cinq colonnes :
	 * ces colonnes n'appartiennent qu'à la fiche, la grille de la liste des opérations n'a pas à les
	 * porter. Au téléphone, la carte ne les porte pas : l'indice y suit les repères (`getCashflowRows()`).
	 */
	protected function getCashflowConfidence(Proof $eProof, Suggestion $eSuggestion): string {

		$h = '';

		if($eProof['ratable']) {

			$h .= '<div class="proof-cashflow-confidence text-center util-table-stack-table-only">'.($eSuggestion->empty() ? '' : new \preaccounting\ReconciliateUi()->confidence($eSuggestion['confidence'])).'</div>';

			$h .= '<div class="proof-cashflow-reasons util-table-stack-table-only">';
				foreach(self::SUGGESTION_REASONS as $reason) {
					$h .= '<div>'.($eSuggestion->empty() ? '' : $this->getSuggestionReason($eSuggestion, $reason)).'</div>';
				}
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les opérations bancaires du rapprochement manuel se lisent comme dans la liste des opérations
	 * (`CashflowUi::getChoice()`), avec leurs repères. L'indice et ses critères prennent la place de la
	 * saisie comptable, le bouton « Rapprocher » celle de la roue (le 2026-11-14).
	 */
	public function getCashflowTable(Proof $eProof, string $rows, bool $searching): string {

		$cashflowUi = new \bank\CashflowUi();

		if($rows === '' and $searching) {
			return $cashflowUi->getChoiceEmpty('proof-candidates-cashflow', s("Aucune opération bancaire à rapprocher."));
		}

		$side = '';

		if($eProof['ratable']) {

			$side .= '<div class="proof-cashflow-confidence text-center hide-sm-down">'.s("Confiance").'</div>';
			$side .= '<div class="proof-cashflow-reasons hide-sm-down">';
				foreach(self::SUGGESTION_REASONS as $reason) {
					$side .= '<div>'.self::getReasonHead($reason).'</div>';
				}
			$side .= '</div>';

		}

		return $cashflowUi->getChoice(\structure\Structure::getConnected(), 'proof-candidates-cashflow', $rows, $side, cards: TRUE);

	}

	/**
	 * La note sous une opération de la liste : un paiement déjà en partie couvert se propose pour son reste
	 * (G4-7), et ce reste se lit avant de le rapprocher. Les justificatifs déjà rattachés se lisent au
	 * trombone de la colonne d'état, et le sens de l'opération à sa colonne Débit ou Crédit.
	 */
	protected function getCashflowNote(\bank\Cashflow $eCashflow): string {

		$notes = [];

		if($eCashflow['proofStatus'] !== NULL) {
			$notes[] = $this->getStatusName($eCashflow);
		}

		if($eCashflow['uncovered'] !== NULL) {
			$notes[] = s("{amount} non couverts", ['amount' => \util\TextUi::money($eCashflow['uncovered'])]);
		}

		return implode(' · ', $notes);

	}

	protected function getCashRows(Proof $eProof, \Collection $cCash, bool $searching): string {

		$h = '';

		foreach($cCash as $eCash) {
			$url = \cash\CashUi::getUrl($eCash, '&'.self::getOriginQuery($eProof));
			$h .= $this->getCandidateRow($eProof, $eCash['date'], $this->getCashBadge($eCash, $url), self::getCashLabel($eCash), $eCash->getSignedAmountIncludingVat(), $this->getCashNote($eCash), $eCash['eSuggestion'], 'cash', $eCash['id'], $url);
		}

		if($h === '' and $searching) {
			return $this->getCandidateEmpty(s("Aucune ligne de caisse à rapprocher."), $eProof['ratable']);
		}

		return $h;

	}

	protected function getCashNote(\cash\Cash $eCash): string {

		$notes = [self::getCashName($eCash)];

		if($eCash['proofStatus'] !== NULL) {
			$notes[] = $this->getStatusName($eCash);
		}

		if($eCash['cProofCash']->notEmpty()) {
			$notes[] = $this->getLinkedName($eCash['cProofCash']);
		}

		if($eCash['uncovered'] !== NULL) {
			$notes[] = s("{amount} non couverts", ['amount' => \util\TextUi::money($eCash['uncovered'])]);
		}

		if($eCash['opposite']) {
			$notes[] = \cash\CashUi::p('type')->values[$eCash['type']];
		}

		return implode(' · ', $notes);

	}

	protected function getOperationRows(Proof $eProof, \Collection $cOperation, bool $searching): string {

		$h = '';

		foreach($cOperation as $eOperation) {

			$note = $eOperation['cProofOperation']->notEmpty() ? $this->getLinkedName($eOperation['cProofOperation']) : '';

			$url = self::urlOperationGroup(new \financialYear\FinancialYear(['id' => $eOperation['financialYearId']]), $eOperation['hash']).'&'.self::getOriginQuery($eProof);

			$h .= $this->getCandidateRow($eProof, $eOperation['date'], $this->getOperationBadge(), encode($eOperation['description']), $eOperation['amount'], $note, $eOperation['eSuggestion'], 'hash', $eOperation['hash'], $url);

		}

		if($h === '' and $searching) {
			return $this->getCandidateEmpty(s("Aucune écriture à rapprocher.").' '.s("Une écriture issue d'une opération bancaire ou d'une ligne de caisse se justifie par cette opération."), $eProof['ratable']);
		}

		return $h;

	}

	/**
	 * Le montant s'affiche avec son signe, comme sur l'opération. `$badge` mène à la ligne elle-même
	 * quand elle a une page, comme sur les propositions. `$eSuggestion` porte l'indice de la ligne
	 * (`CandidateLib::fillConfidence()`), vide quand le justificatif ne se note pas. `$name` et `$value`
	 * désignent la cible pour `doAttach` (`getAttachButton()`), et `$url` sa page, que la carte ouvre.
	 *
	 * Au téléphone, le rang est une carte de la page des rapprochements (`\preaccounting\ReconciliateUi::getRow()`) :
	 * la case, le libellé et le montant, puis l'indice, la date et la note sur la seconde rangée. Le chevron couvre la
	 * carte et ouvre la cible, le glissé découvre « Rapprocher », qui remplace le bouton du bureau.
	 */
	protected function getCandidateRow(Proof $eProof, string $date, string $badge, string $label, float $amount, string $note, Suggestion $eSuggestion, string $name, int|string $value, string $url): string {

		$rated = $eProof['ratable'];
		$day = \util\DateUi::numeric($date, \util\DateUi::DATE);

		$h = '<tr class="util-table-stack-lead">';
			$h .= '<td class="td-checkbox util-table-stack-lead-cell util-table-stack-card-only"><label>'.$this->getAttachCheckbox($eProof, $name, $value, $amount).'</label></td>';
			$h .= '<td class="proof-candidates-date util-table-stack-table-only">'.$day.'</td>';
			$h .= '<td class="proof-candidates-label">';
				$h .= '<span class="util-list-subject util-table-stack-card-only">'.$label.'</span>';
				$h .= '<div class="util-table-stack-table-only">';
					$h .= $this->getBadgeLabel($badge, $label, $day);
					if($note !== '') {
						$h .= '<div class="util-annotation">'.$note.'</div>';
					}
				$h .= '</div>';
			$h .= '</td>';
			// La carte lit le montant en gras, comme celle de la page des rapprochements ; la table garde sa graisse
			$h .= '<td class="text-end util-table-stack-action">';
				$h .= '<b class="util-table-stack-card-only">'.\util\TextUi::money($amount).'</b>';
				$h .= '<span class="util-table-stack-table-only">'.\util\TextUi::money($amount).'</span>';
			$h .= '</td>';
			$h .= '<td class="util-table-stack-block util-table-stack-card-only util-annotation util-text-ellipsis">';
				$h .= implode(' · ', array_filter([($rated and $eSuggestion->notEmpty()) ? $this->getCandidateConfidence($eSuggestion['confidence']).' '.$day : $day, $note]));
			$h .= '</td>';
			if($rated) {
				$h .= '<td class="proof-candidates-confidence text-center util-table-stack-table-only">'.($eSuggestion->empty() ? '' : new \preaccounting\ReconciliateUi()->confidence($eSuggestion['confidence'])).'</td>';
				$h .= $this->getSuggestionCells($eSuggestion, 1, 'util-table-stack-table-only');
			}
			$h .= \main\DesignUi::getListSwipe($this->getAttachSwipe($eProof, $name, $value));
			$h .= '<td class="text-end util-table-stack-action util-table-stack-card-only"><a href="'.$url.'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a></td>';
			$h .= '<td class="text-end util-table-stack-table-only">'.$this->getAttachButton($eProof, $name, $value).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/** La pastille de l'indice d'une carte, celle du titre de groupe de la page des rapprochements, dans le corps du texte. */
	protected function getCandidateConfidence(int $confidence): string {
		return '<span class="color-'.\preaccounting\ReconciliateUi::confidenceClass($confidence).'">'.\Asset::icon($confidence.'-circle-fill').'</span>';
	}

	/**
	 * La case d'une ligne, en carte seulement : elle remplit la barre de `getAttachBatch()`, qui la poste sous `$name`,
	 * le champ de `doAttach` qui porte la cible. La barre additionne ce que la sélection couvre dans le sens du
	 * justificatif : `$amount` est le montant signé d'une opération bancaire ou de caisse, un débit négatif, qui compte
	 * en positif pour un achat et en négatif pour une vente. Le montant d'un groupe d'écritures, la somme de ses débits
	 * (`OperationLib::getGroupAmountSql()`), n'a pas de sens et compte tel quel.
	 */
	protected function getAttachCheckbox(Proof $eProof, string $name, int|string $value, float $amount): string {

		$covered = match($name) {
			'hash' => $amount,
			'cashflow', 'cash' => match($eProof['direction']) {
				Proof::IN => -$amount,
				Proof::OUT => $amount,
			},
		};

		return new \util\FormUi()->inputCheckbox('batch[]', $value, [
			'data-batch-name' => $name.'[]',
			'data-batch-amount' => $covered,
			'data-batch' => 'attach',
			'oninput' => 'ProofAttach.changeSelection()',
		]);
	}

	/** Le plateau du glissé d'une carte : « Rapprocher », le geste de la page des rapprochements, qui rattache la ligne. */
	protected function getAttachSwipe(Proof $eProof, string $name, int|string $value): string {
		return \main\DesignUi::getListSwipeAction('hand-thumbs-up', s("Rapprocher"), 'success', attrs($this->getAttachAttributes($eProof, $name, $value) + ['data-waiter' => s("Rapprochement en cours...")]));
	}

	/** Ce que poste le rattachement d'une ligne, du bouton du bureau comme du glissé du téléphone. */
	protected function getAttachAttributes(Proof $eProof, string $name, int|string $value): array {

		return [
			'data-ajax' => \structure\StructureUi::urlConnected('/proof/proof:doAttach'),
			'post-id' => $eProof['id'],
			'post-'.$name.'[]' => $value,
		];

	}

	/**
	 * `$name` est le champ de `doAttach` qui porte la cible : `cashflow`, `cash` ou `hash`, celui-ci
	 * désignant un groupe d'écritures.
	 * Le bouton est plein : il rattache sans confirmation, et doit se lire comme l'action qu'il fait
	 * (le 2026-11-15).
	 */
	protected function getAttachButton(Proof $eProof, string $name, int|string $value): string {

		$h = '<a '.attrs($this->getAttachAttributes($eProof, $name, $value) + ['class' => 'btn btn-primary btn-sm']).'>';
			$h .= \Asset::icon('paperclip');
			$h .= '<span class="hide-sm-down"> '.s("Rapprocher").'</span>';
		$h .= '</a>';

		return $h;

	}

	protected function getLinkedName(\Collection $cLink): string {

		if($cLink->count() === 1) {
			return s("Rapprochée de {value}", encode(self::getName($cLink->first()['proof'])));
		}

		return s("Rapprochée de {value} justificatifs", $cLink->count());

	}

	// La date, le libellé, le montant et le bouton, puis l'indice et ses quatre critères quand la table les porte
	protected function getCandidateEmpty(string $text, bool $rated): string {
		return '<tr class="proof-candidates-empty"><td colspan="'.($rated ? 5 + count(self::SUGGESTION_REASONS) : 4).'" class="color-muted">'.$text.'</td></tr>';
	}

	/**
	 * Ce qui est rattaché se lit sur les écritures, même rattaché par son opération bancaire ou sa ligne
	 * de caisse : une ligne par groupe d'écritures (`ProofLib::fillOperationGroups()`), qui dit d'où il
	 * vient. Un rattachement qui ne mène encore à aucune écriture se lit dans la même table, avec son
	 * origine (R-V2b-4, le 2026-10-23, et le 2026-10-31). L'écart de montant ne se dit que pour un
	 * justificatif rattaché à une seule opération ou ligne de caisse : réparti sur plusieurs, chacune en
	 * diffère. Il ne se dit pas non plus à côté de la couverture, qui énonce le même écart quand le
	 * justificatif est le plus petit (R-52), ni pour une pièce à échéances, dont chaque opération règle une
	 * échéance que la fiche coche.
	 *
	 * Les écritures qui portent sa pièce sans qu'un rattachement y mène suivent, avec leur pièce pour
	 * origine (`ProofLib::fillOperationsDocumented()`), et sans roue : rien ne s'y détache. Chaque groupe
	 * d'écritures dit combien il en compte dans la colonne Comptabilité, comme la liste des opérations
	 * bancaires (décidé le 2026-11-30).
	 */
	protected function getLinks(Proof $eProof): string {

		$h = '';
		$rows = '';

		foreach($eProof['cOperationGroup'] as $eOperationGroup) {
			$rows .= $this->getOperationGroupRow($eOperationGroup);
		}

		foreach($eProof['cOperationDocumented'] as $eOperationGroup) {
			$rows .= $this->getOperationGroupRow($eOperationGroup, s("Pièce {value}", encode($eProof->getDocument())));
		}

		$hasGap = (
			$eProof['cProofCashflow']->count() + $eProof['cProofCash']->count() + $eProof['cProofOperation']->count() === 1 and
			$eProof['coverage'] === NULL and
			$eProof->getInstallments() === NULL
		);

		foreach($eProof['cProofCashflowPending'] as $eProofCashflow) {
			$eCashflow = $eProofCashflow['cashflow'];
			$rows .= $this->getLinkRow($eProofCashflow, $eCashflow['date'], encode($eCashflow->getMemo()), $eCashflow['amount'], s("Opération bancaire"), $hasGap ? $this->getAmountGap($eProof, $eCashflow['amount']) : '');
		}

		foreach($eProof['cProofCashPending'] as $eProofCash) {
			$eCash = $eProofCash['cash'];
			$rows .= $this->getLinkRow($eProofCash, $eCash['date'], self::getCashLabel($eCash), $eCash->getSignedAmountIncludingVat(), s("Cahier de caisse"), $hasGap ? $this->getAmountGap($eProof, $eCash->getSignedAmountIncludingVat()) : '');
		}

		// Ni date ni montant : le justificatif documente le bien, il ne règle rien.
		foreach($eProof['cProofAsset'] as $eProofAsset) {
			$rows .= '<tr>';
				$rows .= '<td class="hide-sm-down"></td>';
				$rows .= '<td>'.self::getAssetLabel($eProofAsset).'</td>';
				$rows .= '<td></td>';
				$rows .= '<td class="hide-sm-down"></td>';
				$rows .= '<td class="td-min-content text-end">'.new AssetUi()->getGear($eProofAsset).'</td>';
			$rows .= '</tr>';
		}

		// Le titre de la section dit déjà ce que la table montre (`getReadLinks()`), elle vient sans le sien
		if($rows !== '') {
			$h .= $this->getLinksTable($rows, $eProof['isCashReceipts']);
		}

		if($eProof['coverage'] !== NULL) {
			$h .= \main\DesignUi::getCallout('info', s("Ce justificatif couvre {amount} sur {total}.", ['amount' => \util\TextUi::money($eProof['coverage']['amount']), 'total' => \util\TextUi::money($eProof['coverage']['total'])]));
		}

		return $h;

	}

	protected function getLinksTable(string $rows, bool $isCashReceipts): string {

		$h = '<table class="tr-even">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="hide-sm-down">'.s("Date").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					// Comme la liste des opérations bancaires (`\bank\CashflowUi::list()`), au livre des recettes ou en comptabilité
					$h .= '<th class="td-min-content hide-sm-down">'.($isCashReceipts ? s("Livre des recettes") : s("Comptabilité")).'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>'.$rows.'</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Un groupe d'écritures, avec ses comptes dans l'ordre de ses lignes et `$origin` pour un groupe qu'aucun
	 * rattachement n'atteint. Rattaché directement, le groupe garde le libellé de la ligne qui porte la pièce du
	 * justificatif (`ProofLib::fillLinks()`). Le libellé mène à l'opération bancaire ou à la ligne de caisse
	 * rapprochée, et la pastille aux écritures (le 2026-12-01) ; un groupe qu'en atteignent plusieurs les nomme
	 * chacune en lien dans sa ligne grise, le libellé n'ayant qu'une cible. Sinon, la ligne grise s'ouvre sur la
	 * nature du rang. Au téléphone, la colonne Comptabilité
	 * cède la place à la pastille devant le libellé, comme la date passe dans la ligne grise.
	 */
	protected function getOperationGroupRow(\journal\Operation $eOperationGroup, ?string $origin = NULL): string {

		$cLink = new \Collection()
			->mergeCollection($eOperationGroup['cProofCashflow'])
			->mergeCollection($eOperationGroup['cProofCash']);

		// Plusieurs rattachements mènent au groupe : leurs liens ouvrent la ligne grise, avant les comptes, pour que
		// l'ellipse du téléphone ne les coupe pas (le 2026-12-01). Un lien ne redit pas la date de la ligne, que porte
		// la colonne Date
		$links = [];

		if($cLink->count() > 1) {

			foreach($eOperationGroup['cProofCashflow'] as $eProofCashflow) {
				$cashflowDate = $eProofCashflow['cashflow']['date'];
				$links[] = '<a href="'.self::urlLink($eProofCashflow).'">'.(($cashflowDate === $eOperationGroup['date']) ? s("Opération bancaire") : s("Opération bancaire du {value}", \util\DateUi::numeric($cashflowDate, \util\DateUi::DATE))).'</a>';
			}

			foreach($eOperationGroup['cProofCash'] as $eProofCash) {
				$cashDate = $eProofCash['cash']['date'];
				$links[] = '<a href="'.self::urlLink($eProofCash).'">'.(($cashDate === $eOperationGroup['date']) ? s("Ligne du cahier de caisse") : s("Ligne du cahier de caisse du {value}", \util\DateUi::numeric($cashDate, \util\DateUi::DATE))).'</a>';
			}

		}

		// Chaque rang dit sa nature en tête de sa ligne grise, le libellé étant celui de la banque, de la caisse ou de
		// l'écriture (le 2026-12-01). Les liens de plusieurs rattachements la disent déjà
		if($cLink->count() > 1) {
			$nature = NULL;
		} else if($eOperationGroup['cProofCashflow']->notEmpty()) {
			$nature = s("Opération bancaire");
		} else if($eOperationGroup['cProofCash']->notEmpty()) {
			$nature = s("Cahier de caisse");
		} else {
			$nature = $eOperationGroup['eFinancialYear']->isCashReceipts() ? s("Écritures") : s("Écritures comptables");
		}

		$eProofOperation = $eOperationGroup['cProofOperation']->first();
		$label = encode(($eProofOperation === NULL) ? $eOperationGroup['description'] : $eProofOperation['description']);

		if($cLink->count() === 1) {
			$label = '<a href="'.self::urlLink($cLink->first()).'">'.$label.'</a>';
		}

		$date = \util\DateUi::numeric($eOperationGroup['date'], \util\DateUi::DATE);
		$url = self::urlOperationGroup($eOperationGroup['eFinancialYear'], $eOperationGroup['hash']);

		$h = '<tr>';
			$h .= '<td class="td-min-content hide-sm-down">'.$date.'</td>';
			$h .= '<td class="td-fill">';
				$h .= '<div class="util-text-ellipsis">';
					$h .= '<span class="hide-md-up"><a href="'.$url.'" class="btn btn-badge btn-sm badge" style="--badge-tint: var(--accounting)">'.\Asset::icon('journal-bookmark').' '.$eOperationGroup['number'].'</a> </span><b>'.$label.'</b>'; // second rendu de la pastille de la colonne Comptabilité, que le téléphone masque : elle passe d'une cellule d'un tableau à une autre, ce que le CSS ne sait pas faire
				$h .= '</div>';
				// Au téléphone, la date ouvre la ligne grise, que l'ellipse coupe à la fin
				$h .= '<div class="util-annotation util-text-ellipsis">';
					$h .= '<span class="hide-md-up">'.$date.' · </span>';
					$h .= implode(' · ', array_filter([...$links, $nature, encode(implode(' · ', $eOperationGroup['accounts'])), $origin]));
				$h .= '</div>';
			$h .= '</td>';
			$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($eOperationGroup['amount']).'</td>';
			// La pastille de la colonne des écritures de la liste des opérations bancaires (`\bank\CashflowUi`), à l'identique
			$h .= '<td class="td-min-content hide-sm-down"><a href="'.$url.'" class="btn btn-badge btn-sm badge" style="--badge-tint: var(--accounting)">'.\Asset::icon('journal-bookmark').' '.p("{value} écriture", "{value} écritures", $eOperationGroup['number']).'</a></td>';
			$h .= '<td class="td-min-content text-end">'.$this->getOperationGroupGear($eOperationGroup).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * La roue d'une écriture détache chacun des rattachements qui l'atteignent, nommé d'après ce qu'il détache :
	 * détacher une opération bancaire qui porte deux groupes retire les deux lignes. Les écritures et ce d'où elles
	 * viennent s'ouvrent par la pastille du rang, et par son libellé quand un seul rattachement l'atteint, par la
	 * ligne grise sinon (le 2026-12-01). Sans le droit d'écrire ou hors offre, aucune roue, comme `getLinkGear()`.
	 */
	protected function getOperationGroupGear(\journal\Operation $eOperationGroup): string {

		$cLink = new \Collection()
			->mergeCollection($eOperationGroup['cProofCashflow'])
			->mergeCollection($eOperationGroup['cProofCash'])
			->mergeCollection($eOperationGroup['cProofOperation'])
			->find(fn(Cashflow|Cash|Operation $eLink) => ($eLink->canDelete() and $eLink->acceptCreate()));

		if($cLink->empty()) {
			return '';
		}

		$items = '';

		foreach($cLink as $eLink) {
			$items .= $this->getDetachItem($eLink, match($eLink::class) {
				Cashflow::class => s("Annuler le rapprochement avec l'opération bancaire"),
				Cash::class => s("Annuler le rapprochement avec la ligne de caisse"),
				Operation::class => s("Annuler le rapprochement avec l'écriture"),
			});
		}

		if($items === '') {
			return '';
		}

		return \main\DesignUi::getGear($items, s("Rapprochement"));

	}

	/**
	 * `$eLink` porte un rattachement des trois natures : aucun module ne les nomme ensemble, d'où un nom
	 * métier, comme `$eElement` pour une vente ou une facture dans selling.
	 */
	protected function getLinkRow(Cashflow|Cash|Operation $eLink, string $date, string $label, float $amount, string $origin, string $gap = ''): string {

		$h = '<tr>';
			$h .= '<td class="td-min-content hide-sm-down">'.\util\DateUi::numeric($date, \util\DateUi::DATE).'</td>';
			// Le libellé et sa ligne grise tiennent chacun sur une ligne, coupés au besoin : un libellé bancaire peut être un seul
			// mot de trente caractères, qui pousserait la roue hors d'un téléphone
			$h .= '<td class="td-fill">';
				// Un rattachement se lit par son libellé, qui mène à lui, sans picto (le 2026-11-30, la ligne de caisse le 2026-12-01)
				$h .= '<div class="util-text-ellipsis"><b><a href="'.self::urlLink($eLink).'">'.$label.'</a></b></div>';
				$h .= '<div class="util-annotation util-text-ellipsis"><span class="hide-md-up">'.\util\DateUi::numeric($date, \util\DateUi::DATE).' · </span>'.$origin.'</div>';
				// L'écart se lit sous la ligne grise, où il revient à la ligne : sous le montant, dans une colonne qui n'y
				// revient pas, il élargissait la colonne jusqu'à pousser la roue hors d'un téléphone
				$h .= $gap;
			$h .= '</td>';
			$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($amount).'</td>';
			$h .= '<td class="hide-sm-down"></td>';
			$h .= '<td class="td-min-content text-end">'.$this->getLinkGear($eLink).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Sans le droit d'écrire ou hors offre, aucune roue. Sinon, l'entrée Détacher est là, éteinte avec sa
	 * raison quand un geste peut la libérer ou sur un exercice clos, absente sinon (`getDetachItem()`), et la
	 * roue avec elle : le rattachement s'ouvre par le libellé du rang (le 2026-12-01).
	 */
	public function getLinkGear(Cashflow|Cash|Operation $eLink): string {

		if($eLink->canDelete() === FALSE or $eLink->acceptCreate() === FALSE) {
			return '';
		}

		$items = $this->getDetachItem($eLink, s("Annuler le rapprochement"));

		if($items === '') {
			return '';
		}

		return \main\DesignUi::getGear($items, s("Rapprochement"));

	}

	/**
	 * Pourquoi un rattachement ne se détache pas. L'exercice clos l'emporte : ses écritures ne se
	 * suppriment pas non plus, la phrase qui les nomme mènerait nulle part.
	 */
	private function getDetachRefusal(Cashflow|Cash|Operation|Asset $eLink, \financialYear\FinancialYear $eFinancialYear): string {

		// À l'engagement, seules les écritures de l'opération retiennent le rapprochement (Cashflow::isWritten()).
		// Retenu par des écritures validées, il n'a pas d'entrée (Cashflow::isDeleteLocked()), donc pas de raison.
		if($eLink instanceof Cashflow and $eLink->acceptDeleteOpen() and $eLink->acceptDeleteWritten() === FALSE) {

			return $eLink->isWrittenAccrual()
				? s("Supprimez d'abord les écritures comptables de l'opération bancaire")
				: s("Supprimez d'abord les écritures comptables de ce justificatif ou de l'opération bancaire");
		}

		return s("L'exercice {value} est clos", \financialYear\FinancialYearUi::getYear($eFinancialYear));

	}

	/**
	 * Un rattachement d'un exercice clos ne se détache plus (R-23) : l'entrée reste, éteinte, avec
	 * l'exercice que le Lib a posé sur le rattachement (`eFinancialYear`). Un rapprochement qu'aucun geste
	 * ne libère n'a pas d'entrée (`Cashflow::isDeleteLocked()`).
	 */
	protected function getDetachItem(Cashflow|Cash|Operation $eLink, string $label, ?string $more = NULL): string {

		$gesture = $this->getDetachGesture($eLink);

		if($gesture === NULL) {
			return '';
		}

		if($gesture['url'] !== NULL) {

			$h = '<a href="'.$gesture['url'].'" class="dropdown-item">';

				if($more === NULL) {
					$h .= $label;
				} else {
					$h .= '<div class="util-item-label">'.$label.'</div>';
					$h .= '<div class="util-item-more">'.$more.'</div>';
				}

			$h .= '</a>';

			return $h;

		}

		$h = '<a class="dropdown-item disabled">';
			$h .= '<div class="util-item-label">'.$label.'</div>';
			$h .= '<div class="util-item-more">'.$gesture['refusal'].'</div>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le détachement d'un rapprochement, que `getDetachItem()` rend en entrée de menu et la page d'une opération
	 * bancaire en bouton (`getCashflowSections()`) : son adresse, ou la raison qui le refuse. Un rapprochement
	 * verrouillé n'en a aucun.
	 *
	 * @return array{url: ?string, refusal: ?string}|null
	 */
	protected function getDetachGesture(Cashflow|Cash|Operation $eLink): ?array {

		if($eLink instanceof Cashflow and $eLink->isDeleteLocked()) {
			return NULL;
		}

		if($eLink->assertDelete()) {
			return ['url' => \structure\StructureUi::urlConnected('/proof/proof:'.self::getDetachPage($eLink)).'&id='.$eLink['id'], 'refusal' => NULL];
		}

		return ['url' => NULL, 'refusal' => $this->getDetachRefusal($eLink, $eLink['eFinancialYear'])];

	}

	protected static function getDetachPage(Cashflow|Cash|Operation $eLink): string {

		return match($eLink::class) {
			Cashflow::class => 'detachCashflow',
			Cash::class => 'detachCash',
			Operation::class => 'detachOperation',
		};

	}

	/**
	 * Les étiquettes d'une opération bancaire ou d'une ligne de caisse (E3, scènes e1, e3 et cl10b de
	 * la planche 3) : une par justificatif jusqu'à trois, une seule au-delà, et sans justificatif la
	 * marque posée par la structure. Une ligne de caisse reflet montre celles de son opération
	 * bancaire, sans geste propre (R-18). Les rattachements ont été posés par lot,
	 * `CashflowLib::fillCashflows()` et `CashLib::fillCashes()`.
	 */
	public function getTags(\bank\Cashflow|\cash\Cash $eElement): string {

		if($eElement instanceof \bank\Cashflow) {

			[$cLink, $gestures] = $this->getCashflowLinks($eElement);

			// Les justificatifs sont des repères de la colonne d'état (getCashflowStates())
			if($cLink->notEmpty()) {
				return '';
			}

			return $this->getTargetTags($eElement, $cLink, $gestures);

		}

		if($eElement->acceptProof()) {
			return $this->getTargetTags($eElement, $eElement['cProofCash'], TRUE);
		}

		if($eElement->isCashflowMirror()) {
			return $this->getTargetTags($eElement['cashflow'], $eElement['cashflow']['cProofCashflow'], FALSE);
		}

		return '';

	}

	/**
	 * Les justificatifs d'une opération bancaire, et s'ils se détachent d'ici : sans justificatif propre,
	 * ceux des écritures lettrées avec elle, qui se détachent de leur écriture.
	 *
	 * @return array{0: \Collection, 1: bool}
	 */
	protected function getCashflowLinks(\bank\Cashflow $eCashflow): array {

		if($eCashflow['cProofCashflow']->empty() and $eCashflow['cProofOperationLettered']->notEmpty()) {
			return [$eCashflow['cProofOperationLettered'], FALSE];
		}

		return [$eCashflow['cProofCashflow'], TRUE];

	}

	/**
	 * Les justificatifs d'une opération bancaire dans la liste des opérations : une icône nue dans la colonne
	 * d'état, qui ouvre le justificatif, ou la page de l'opération quand il y en a plusieurs. Leurs gestes sont
	 * sur cette page (`getCashflowDiscs()`, `getCashflowSections()`).
	 *
	 * @return list<string>
	 */
	public function getCashflowStates(\bank\Cashflow $eCashflow): array {

		[$cLink] = $this->getCashflowLinks($eCashflow);

		if($cLink->count() === 1) {
			return [\bank\CashflowUi::getLinkIcon(self::url($cLink->first()['proof']), 'paperclip', encode(self::getName($cLink->first()['proof'])))];
		}

		if($cLink->count() > 1) {
			return [\bank\CashflowUi::getLinkIcon(\bank\CashflowUi::url($eCashflow), 'paperclip', p("{value} justificatif", "{value} justificatifs", $cLink->count()), $cLink->count())];
		}

		return [];

	}

	/** Les gestes « Justificatif » d'une opération bancaire (`getElementGestures()`), en disques de sa page. */
	public function getCashflowDiscs(\bank\Cashflow $eCashflow): string {

		$h = '';

		foreach($this->getElementGestures($eCashflow) as $gesture) {

			if($gesture['deposit']) {
				$h .= '<label class="util-disc-link" data-url="'.$gesture['attributes']['data-url'].'">'.\main\DesignUi::getDiscLabel($gesture['label'], $gesture['icon']).$this->getDepositInput().'</label>';
			} else {
				$h .= \main\DesignUi::getDiscLink($gesture['label'], $gesture['icon'], $gesture['attributes']);
			}

		}

		return $h;

	}

	/**
	 * La section des justificatifs sur la page d'une opération bancaire : un rang par justificatif, qui l'ouvre, et
	 * son détachement au bout. Sans justificatif propre, ceux des écritures lettrées avec l'opération, qui se
	 * détachent de leur écriture et non d'ici.
	 */
	public function getCashflowSections(\bank\Cashflow $eCashflow): string {

		[$cLink, $gestures] = $this->getCashflowLinks($eCashflow);

		if($cLink->empty()) {
			return '';
		}

		$h = '<div style="order: var(--util-layout-aside-rank-content)">';

			$h .= '<h3>'.p("Justificatif", "Justificatifs", $cLink->count()).($cLink->count() > 1 ? ' '.\main\DesignUi::getCounter($cLink->count()) : '').'</h3>';

			$h .= '<table class="tr-bordered util-table-stack util-list-cards util-list-cards-rows util-list-cards-end-top util-list-cards-plain">';
				$h .= '<thead><tr>';
					$h .= '<th>'.s("Document").'</th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '<th></th>';
				$h .= '</tr></thead>';
				$h .= '<tbody>';

					foreach($cLink as $eLink) {

						$eProof = $eLink['proof'];
						$detach = '';

						// Un justificatif rapproché de l'opération montre ce qu'elle paie, comme le panneau de
						// rattachement ; celui d'une écriture lettrée se compare à l'écriture, saisie au TTC
						$amount = $eProof->getAmountAttach($gestures ? $eCashflow['amount'] : NULL);

						if($gestures and $eLink->canDelete() and $eLink->acceptCreate()) {

							$gesture = $this->getDetachGesture($eLink);

							if($gesture === NULL) {
								$detach = '';
							} else if($gesture['url'] !== NULL) {
								$detach = '<a href="'.$gesture['url'].'" class="btn btn-sm btn-outline-secondary">'.s("Annuler le rattachement").'</a>';
							} else {
								$detach = '<span class="util-annotation">'.$gesture['refusal'].'</span>';
							}

						}

						$h .= '<tr class="util-list-row">';
							$h .= '<td class="util-list-subject"><a href="'.self::url($eProof).'">'.encode(self::getName($eProof)).'</a></td>';
							$h .= '<td data-label="'.s("Date").'">'.\util\DateUi::numeric($eProof->getDate(), \util\DateUi::DATE).'</td>';
							$h .= '<td class="text-end" data-label="'.s("Montant").'">'.(($amount === NULL) ? self::getMissing($eProof) : \util\TextUi::money($amount, $eProof->getCurrency())).'</td>';
							$h .= '<td class="td-min-content text-end">'.$detach.'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	protected function getTargetTags(\bank\Cashflow|\cash\Cash $eElement, \Collection $cLink, bool $gestures): string {

		$count = $cLink->count();

		if($count > 3) {
			return $this->getTagMany($cLink, $count);
		}

		if($count > 0) {

			$tags = [];

			foreach($cLink as $eLink) {
				$tags[] = $this->getTagProof($eLink, $gestures);
			}

			return implode(' ', $tags);

		}

		if($eElement['proofStatus'] !== NULL) {
			return $this->getTagStatus($eElement, $gestures);
		}

		return '';

	}

	public function getProposedTitle(int $count): string {

		return p("Justificatif proposé ...", "Justificatifs proposés ...", $count);

	}

	public function getHandTitle(bool $proposed): string {

		return $proposed ? s("... ou choisir un autre justificatif") : s("Choisir un justificatif");

	}

	/**
	 * L'étiquette d'une écriture du livre journal (R-18, scène r18a de la planche 3) : les
	 * justificatifs de son groupe, que `OperationLib::fillOperations()` a posés sur la seule ligne
	 * qui la porte, dans l'ordre de la liste de la banque. Détacher dit d'où part le justificatif quand
	 * l'écriture le tient d'une opération bancaire ou d'une ligne de caisse. La marque « justificatif
	 * manquant » suit les justificatifs, celle du groupe ou celle de l'opération dont il est issu (L6f).
	 */
	public function getOperationTags(\journal\Operation $eOperation, bool $gestures): string {

		$tags = [
			$this->getOperationLinkTags($eOperation, $gestures),
			$this->getTagCoverage($eOperation['coverage']),
		];

		$tags[] = $this->getOperationMissingTag($eOperation, $gestures);

		return implode(' ', array_filter($tags, fn(string $tag) => $tag !== ''));

	}

	/**
	 * Ce que les justificatifs couvrent d'un groupe qu'ils ne couvrent qu'en partie (G4-1), en orange
	 * comme la marque « Justificatif manquant » : le reste demande encore sa pièce.
	 */
	protected function getTagCoverage(?array $coverage): string {

		if($coverage === NULL) {
			return '';
		}

		return $this->getTagCoverageBadge(\util\TextUi::money($coverage['covered']), \util\TextUi::money($coverage['total']));

	}

	protected function getTagCoverageBadge(string $covered, string $total): string {

		return '<span class="btn btn-badge btn-xs badge badge-warning btn-readonly">'.s("Couvre {covered} sur {total}", [
			'covered' => $covered,
			'total' => $total,
		]).'</span>';

	}

	protected function getOperationLinkTags(\journal\Operation $eOperation, bool $gestures): string {

		$cLink = new \Collection()
			->mergeCollection($eOperation['cProofCashflow'])
			->mergeCollection($eOperation['cProofCash'])
			->mergeCollection($eOperation['cProofOperation']);

		$count = $cLink->count();

		if($count > 3) {
			return $this->getTagMany($cLink, $count);
		}

		$tags = [];

		foreach($cLink as $eLink) {

			$more = match($eLink::class) {
				Cashflow::class => s("De l'opération bancaire et de cette écriture"),
				Cash::class => s("De la ligne de caisse et de cette écriture"),
				Operation::class => NULL,
			};

			$tags[] = $this->getTagProof($eLink, $gestures, $more);

		}

		return implode(' ', $tags);

	}

	protected function getOperationMissingTag(\journal\Operation $eOperation, bool $gestures): string {

		if($eOperation['eOperationMissing']->notEmpty()) {
			return new OperationMissingUi()->getTag($eOperation['eOperationMissing'], $gestures);
		} else if($eOperation['eCashflowMissing']->notEmpty()) {
			return new OperationMissingUi()->getSourceTag($eOperation['eCashflowMissing'], $gestures);
		} else if($eOperation['eCashMissing']->notEmpty()) {
			return new OperationMissingUi()->getSourceTag($eOperation['eCashMissing'], $gestures);
		}

		return '';

	}

	/**
	 * Un groupe issu d'une opération bancaire ou d'une ligne de caisse se justifie sur elle (G4-9) : une
	 * entrée par source, un groupe réglé par deux virements en ayant deux, que seule leur date distingue.
	 */
	protected function getOperationSourceItems(\journal\Operation $eOperation): string {

		$dated = ($eOperation['cCashflowSource']->count() + $eOperation['cCashSource']->count() > 1);

		$h = '';

		foreach($eOperation['cCashflowSource'] as $eCashflow) {
			$h .= $this->getAttachItem($eCashflow, $dated ? s("Sur l'opération bancaire du {value}", \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE)) : NULL);
		}

		foreach($eOperation['cCashSource'] as $eCash) {
			$h .= $this->getAttachItem($eCash, $dated ? s("Sur la ligne de caisse du {value}", \util\DateUi::numeric($eCash['date'], \util\DateUi::DATE)) : NULL);
		}

		return $h;

	}

	/**
	 * Les gestes de justificatif de la roue d'une écriture : rattacher un justificatif au groupe saisi
	 * à la main ou repris d'un FEC, ou le marquer manquant.
	 */
	public function getOperationActions(\journal\Operation $eOperation): string {

		$h = $this->getOperationAttachItems($eOperation);
		$h .= new OperationMissingUi()->getActions($eOperation);

		return $h;

	}

	/**
	 * Les entrées qui rattachent un justificatif à un groupe : sur le groupe lui-même, puis sur chaque opération
	 * bancaire et chaque ligne de caisse dont il est issu.
	 */
	public function getOperationAttachItems(\journal\Operation $eOperation): string {

		return $this->getOperationAttachItem($eOperation).$this->getOperationSourceItems($eOperation);

	}

	protected function getOperationAttachItem(\journal\Operation $eOperation): string {

		$url = $this->getOperationAttachUrl($eOperation);

		if($url === '') {
			return '';
		}

		return '<a href="'.$url.'" class="dropdown-item">'.$this->getAttachLabel($eOperation['cProofOperation']).'</a>';

	}

	/**
	 * L'adresse du panneau de rattachement d'un groupe saisi à la main ou repris d'un FEC, vide quand le geste
	 * n'est pas ouvert.
	 */
	public function getOperationAttachUrl(\journal\Operation $eOperation): string {

		$eProofOperation = new Operation();

		if(
			$eOperation['isAttachable'] === FALSE or
			$eProofOperation->canCreate() === FALSE or
			$eProofOperation->acceptCreate() === FALSE
		) {
			return '';
		}

		return \structure\StructureUi::urlConnected('/proof/proof:attachOperation').'&hash='.$eOperation['hash'];

	}

	protected function getTagProof(Cashflow|Cash|Operation $eLink, bool $gestures, ?string $detachMore = NULL): string {

		$eProof = $eLink['proof'];

		$label = \Asset::icon('paperclip').' <span class="proof-tag-name">'.encode(self::getName($eProof)).'</span>';

		if(($gestures and $eLink->canDelete() and $eLink->acceptCreate()) === FALSE) {
			return '<a href="'.self::url($eProof).'" class="btn btn-badge btn-xs badge badge-proof proof-tag">'.$label.'</a>';
		}

		$h = '<a class="btn btn-badge btn-xs badge badge-proof dropdown-toggle proof-tag" data-dropdown="bottom-start">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title proof-name">';
				$h .= encode(self::getName($eProof));
				if($eLink instanceof Operation) {
					$h .= '<br /><span class="font-xs color-muted">'.self::getJoinedDate($eLink).'</span>';
				}
			$h .= '</div>';
			$h .= '<a href="'.self::url($eProof).'" class="dropdown-item">'.s("Voir le justificatif").'</a>';

			$detach = $this->getDetachItem($eLink, s("Annuler le rapprochement"), $detachMore);

			if($detach !== '') {
				$h .= '<div class="dropdown-divider"></div>'.$detach;
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le jour où le justificatif a été joint à l'écriture, que la pièce de l'écriture ne date pas : sur une
	 * écriture close ou reprise d'un FEC, le fichier arrive après l'enregistrement, qui ne bouge pas.
	 */
	protected static function getJoinedDate(Operation $eProofOperation): string {

		return s("Joint le {value}", \util\DateUi::numeric($eProofOperation['createdAt'], \util\DateUi::DATE));

	}

	/**
	 * L'étiquette du seul justificatif d'une écriture qu'on modifie. Remplacer et retirer ne valent qu'à
	 * l'enregistrement de l'écriture, où le justificatif part à la corbeille : « Remplacer » ouvre le choix
	 * du fichier de `$inputId`, « Retirer » est marqué pour `JournalOperationProof`.
	 */
	public function getTagRemovable(Operation $eProofOperation, string $inputId): string {

		$eProof = $eProofOperation['proof'];

		$h = '<a class="btn btn-badge btn-xs badge badge-proof dropdown-toggle proof-tag" data-dropdown="top-start">'.\Asset::icon('paperclip').' <span class="proof-tag-name">'.encode(self::getName($eProof)).'</span></a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title proof-name">'.encode(self::getName($eProof)).'</div>';
			$h .= '<a href="'.self::url($eProof).'" class="dropdown-item">'.s("Voir le justificatif").'</a>';
			$h .= '<label for="'.$inputId.'" class="dropdown-item">'.s("Remplacer").'</label>';
			$h .= '<div class="dropdown-divider"></div>';
			$h .= '<a class="dropdown-item" data-proof-unlink="'.$eProof['id'].'">'.s("Retirer").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Au-delà de trois, une seule étiquette (CL-10) : son menu nomme chaque justificatif, qui s'ouvre
	 * sur sa fiche, où il se détache.
	 */
	protected function getTagMany(\Collection $cLink, int $count): string {

		$label = p("{value} justificatif", "{value} justificatifs", $count);

		$h = '<a class="btn btn-badge btn-xs badge badge-proof dropdown-toggle" data-dropdown="bottom-start">';
			$h .= \Asset::icon('paperclip').' '.$label;
		$h .= '</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.$label.'</div>';

			foreach($cLink as $eLink) {
				$h .= '<a href="'.self::url($eLink['proof']).'" class="dropdown-item">';
					$h .= '<div class="util-item-label proof-name">'.encode(self::getName($eLink['proof'])).'</div>';
					$h .= '<div class="util-item-more">'.s("Déposé le {value}", \util\DateUi::numeric($eLink['proof']['createdAt'], \util\DateUi::DATE)).'</div>';
				$h .= '</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La marque de la structure (R-25), « Justificatif manquant » en orange pour qu'elle se repère dans
	 * la liste. Elle se retire tant que l'exercice est ouvert (CL-55).
	 */
	protected function getTagStatus(\bank\Cashflow|\cash\Cash $eElement, bool $gestures): string {

		$label = $this->getStatusName($eElement);

		$tint = match($eElement['proofStatus']) {
			$eElement::NOT_REQUIRED => 'badge-neutral',
			$eElement::MISSING => 'badge-warning',
		};

		if(
			$gestures === FALSE or
			$eElement->assertProofStatus() === FALSE
		) {
			return '<span class="btn btn-badge btn-xs badge '.$tint.' btn-readonly">'.$label.'</span>';
		}

		$h = '<a class="btn btn-badge btn-xs badge '.$tint.' dropdown-toggle" data-dropdown="bottom-start">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">';
				$h .= $label;
				if($eElement['proofReason'] === $eElement::OTHER) {
					$h .= '<br /><span class="font-xs color-muted">'.encode($eElement['proofReasonText']).'</span>';
				}
			$h .= '</div>';
			if($eElement['proofStatus'] === $eElement::MISSING) {
				$h .= '<a href="'.$this->getReasonUrl($eElement).'" class="dropdown-item">'.s("Changer le motif").'</a>';
			}
			$h .= $this->getStatusItem($eElement, NULL);
			$h .= $this->getAttachItem($eElement);
		$h .= '</div>';

		return $h;

	}

	/** Les gestes « Justificatif » d'une opération bancaire ou d'une ligne de caisse (`getElementGestures()`), en entrées de menu. */
	public function getActions(\bank\Cashflow|\cash\Cash $eElement): string {

		$h = '';

		foreach($this->getElementGestures($eElement) as $gesture) {

			if($gesture['deposit']) {
				$h .= '<label class="dropdown-item" data-url="'.$gesture['attributes']['data-url'].'">'.$gesture['label'].$this->getDepositInput().'</label>';
			} else {
				$h .= '<a '.attrs($gesture['attributes'] + ['class' => 'dropdown-item']).'>'.$gesture['label'].'</a>';
			}

		}

		return $h;

	}

	/**
	 * Le choix du fichier de « Déposer un justificatif » : le panneau de rattachement de la ligne s'ouvre, reçoit le
	 * fichier dans sa zone de dépôt et le rattache aussitôt (`ProofAttach.open()`).
	 */
	protected function getDepositInput(): string {

		return new \util\FormUi()->file('content', [
			'accept' => self::ACCEPT,
			'onchange' => 'ProofAttach.open(this)',
			'class' => 'hide',
		]);

	}

	/**
	 * Les gestes « Justificatif » d'une opération bancaire ou d'une ligne de caisse (E3, scène e2) :
	 * rattacher, déposer un fichier pour la ligne (demandé le 2026-12-12), puis déclarer qu'il n'en faut pas
	 * ou qu'il manque. Une opération justifiée ne se marque pas (R-25), et une marque posée se retire ou se
	 * change. Aucun sans geste possible, ni sur une ligne de caisse reflet, qui n'a pas de geste propre (R-18).
	 * Le dépôt (`deposit`) passe par le panneau de rattachement, qui porte la zone de dépôt de la ligne : il
	 * se propose quand le rattachement se propose.
	 *
	 * @return list<array{label: string, icon: string, attributes: array<string, string>, deposit: bool}>
	 */
	protected function getElementGestures(\bank\Cashflow|\cash\Cash $eElement): array {

		if($eElement instanceof \bank\Cashflow) {
			$cLink = $eElement['cProofCashflow'];
		} else if($eElement->acceptProof()) {
			$cLink = $eElement['cProofCash'];
		} else {
			return [];
		}

		$gestures = [];

		$url = $this->getAttachUrl($eElement);

		if($url !== '') {
			$gestures[] = ['label' => $this->getAttachLabel($cLink), 'icon' => 'file-earmark-arrow-up', 'attributes' => ['href' => $url], 'deposit' => FALSE];
			$gestures[] = ['label' => s("Déposer un justificatif"), 'icon' => 'cloud-upload', 'attributes' => ['data-url' => $url], 'deposit' => TRUE];
		}

		if(
			$cLink->empty() and
			$eElement->assertProofStatus()
		) {

			foreach([$eElement::NOT_REQUIRED, $eElement::MISSING] as $proofStatus) {

				if($eElement['proofStatus'] !== $proofStatus) {
					$gestures[] = $this->getStatusGesture($eElement, $proofStatus) + ['deposit' => FALSE];
				}

			}

			if($eElement['proofStatus'] !== NULL) {
				$gestures[] = $this->getStatusGesture($eElement, NULL) + ['deposit' => FALSE];
			}

		}

		return $gestures;

	}

	/**
	 * L'adresse du panneau de rattachement d'une opération bancaire ou d'une ligne de caisse, vide
	 * quand le geste n'est pas ouvert.
	 */
	public function getAttachUrl(\bank\Cashflow|\cash\Cash $eElement): string {

		if($eElement instanceof \bank\Cashflow) {
			$eLink = new Cashflow();
			$url = \structure\StructureUi::urlConnected('/proof/proof:attachCashflow').'&cashflow='.$eElement['id'];
		} else {
			$eLink = new Cash();
			$url = \structure\StructureUi::urlConnected('/proof/proof:attachCash').'&cash='.$eElement['id'];
		}

		if(
			$eLink->canCreate() === FALSE or
			$eLink->acceptCreate() === FALSE or
			$eElement->acceptProof() === FALSE
		) {
			return '';
		}

		return $url;

	}

	/**
	 * `$cLink` porte les justificatifs déjà rattachés, quand l'appelant les connaît : le geste en ajoute
	 * alors un de plus (décidé le 2026-10-15).
	 */
	protected function getAttachItem(\bank\Cashflow|\cash\Cash $eElement, ?string $more = NULL): string {

		$url = $this->getAttachUrl($eElement);

		if($url === '') {
			return '';
		}

		$label = $this->getAttachLabel(new \Collection());

		if($more === NULL) {
			return '<a href="'.$url.'" class="dropdown-item">'.$label.'</a>';
		}

		$h = '<a href="'.$url.'" class="dropdown-item">';
			$h .= '<div class="util-item-label">'.$label.'</div>';
			$h .= '<div class="util-item-more">'.$more.'</div>';
		$h .= '</a>';

		return $h;

	}

	protected function getAttachLabel(\Collection $cLink): string {

		return $cLink->empty() ? s("Rapprocher un justificatif") : s("Rattacher un justificatif");

	}

	protected function getStatusItem(\bank\Cashflow|\cash\Cash $eElement, ?string $proofStatus): string {

		$gesture = $this->getStatusGesture($eElement, $proofStatus);

		return '<a '.attrs($gesture['attributes'] + ['class' => 'dropdown-item']).'>'.$gesture['label'].'</a>';

	}

	/**
	 * La valeur s'écrit en clair dans `post-proof-status`, vide pour retirer la marque : `build()` la
	 * lit alors comme nulle.
	 *
	 * @return array{label: string, icon: string, attributes: array<string, string>}
	 */
	protected function getStatusGesture(\bank\Cashflow|\cash\Cash $eElement, ?string $proofStatus): array {

		if($proofStatus === $eElement::MISSING) {
			return ['label' => s("Marquer le justificatif manquant"), 'icon' => 'question-circle', 'attributes' => ['href' => $this->getReasonUrl($eElement)]];
		}

		$url = ($eElement instanceof \bank\Cashflow) ?
			\structure\StructureUi::urlConnected('/bank/cashflow:doUpdateProofStatus') :
			\structure\StructureUi::urlConnected('/cash/cash:doUpdateProofStatus');

		return [
			'label' => match($proofStatus) {
				$eElement::NOT_REQUIRED => s("Marquer sans justificatif requis"),
				NULL => s("Retirer la marque"),
			},
			'icon' => match($proofStatus) {
				$eElement::NOT_REQUIRED => 'slash-circle',
				NULL => 'x-circle',
			},
			'attributes' => ['data-ajax' => $url, 'post-id' => $eElement['id'], 'post-proof-status' => $proofStatus ?? ''],
		];

	}

	protected function getReasonUrl(\bank\Cashflow|\cash\Cash $eElement): string {

		return ($eElement instanceof \bank\Cashflow) ?
			\structure\StructureUi::urlConnected('/bank/cashflow:updateProofStatus').'&id='.$eElement['id'] :
			\structure\StructureUi::urlConnected('/cash/cash:updateProofStatus').'&id='.$eElement['id'];

	}

	protected function getStatusName(\bank\Cashflow|\cash\Cash $eElement): string {

		if($eElement['proofStatus'] === $eElement::MISSING) {
			return self::getMissingName($eElement['proofReason']);
		}

		return ($eElement instanceof \bank\Cashflow) ?
			\bank\CashflowUi::p('proofStatus')->values[$eElement['proofStatus']] :
			\cash\CashUi::p('proofStatus')->values[$eElement['proofStatus']];

	}

	/**
	 * Le badge d'une marque « justificatif manquant », d'après son motif. Les motifs d'une opération
	 * bancaire, d'une ligne de caisse et d'un groupe d'écritures ont les mêmes valeurs en base, un motif
	 * passant de l'une à l'autre (R-18, R-102).
	 */
	public static function getMissingName(string $reason): string {

		return match($reason) {
			OperationMissing::LOST => s("Justificatif perdu"),
			OperationMissing::NOT_RECEIVED => s("Justificatif pas reçu"),
			OperationMissing::OTHER => s("Justificatif manquant"),
		};

	}

	public function updateProofStatus(\bank\Cashflow|\cash\Cash $eElement): \Panel {

		$form = new \util\FormUi();

		if($eElement instanceof \bank\Cashflow) {
			$header = \bank\CashflowUi::getCashflowHeader($eElement);
			$url = \structure\StructureUi::urlConnected('/bank/cashflow:doUpdateProofStatus');
		} else {
			$header = $this->getCashHeader($eElement);
			$url = \structure\StructureUi::urlConnected('/cash/cash:doUpdateProofStatus');
		}

		$isChange = ($eElement['proofStatus'] === $eElement::MISSING);

		$h = $header;

		if($eElement['vatDeductible'] > 0.0) {
			$h .= $this->getDeductibleVatWarning(s("L'écriture de cette opération déduit {value} de TVA sans facture.", \util\TextUi::money($eElement['vatDeductible'])), $eElement['eOperationVat']);
		} else {
			$h .= \main\DesignUi::getCallout('info', s("Sans justificatif, la TVA de cette dépense ne se déduit pas. Passée en charge, elle reste comptée comme non justifiée."));
		}

		$h .= $form->openAjax($url);

			$h .= $form->hidden('id', $eElement);
			$h .= $form->hidden('proofStatus', $eElement::MISSING);

			$h .= $form->dynamicGroup($eElement, 'proofReason*');
			$h .= $form->dynamicGroup($eElement, 'proofReasonText*');

			$h .= $form->group(content: $form->submit($isChange ? s("Enregistrer") : s("Marquer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-proof-missing',
			title: s("Justificatif manquant"),
			body: $h
		);

	}

	/**
	 * Le panneau retourné (CL-16) : depuis une opération bancaire, une ligne de caisse ou un groupe
	 * d'écritures saisi à la main (R-120), les justificatifs à cocher. Un clic sur une ligne montre son
	 * aperçu à côté. Seules les suggestions de la lecture se proposent d'office, le reste se cherche
	 * (PA-1) : sans ligne à regarder, il n'y a pas d'aperçu et le contenu prend toute la largeur.
	 *
	 * `$cLinkDetachable` : les rattachements qui peuvent se détacher. Un rattachement retenu reste en tête,
	 * coché et éteint, mais sa case ne poste rien : il n'est pas une sélection, et le pied ne le compte
	 * pas, sans quoi il offrirait un envoi que la page refuse (`Proof::attach.empty`).
	 */
	public function attach(Cashflow|Cash|Operation|Asset $eLink, \Collection $cLink, \Collection $cLinkDetachable, \Collection $cSuggestion, \Collection $cSuggestionChecked, ?float $operationAmount = NULL, \Collection $cProof = new \Collection()): \Panel {

		$form = new \util\FormUi();

		if($eLink instanceof Cashflow) {
			$page = 'Cashflow';
			$target = 'cashflow';
			$value = $eLink['cashflow']['id'];
			$title = s("Rapprocher des justificatifs d'une opération bancaire");
			$header = \bank\CashflowUi::getCashflowHeader($eLink['cashflow']);
			$eFinancialYear = $eLink['eFinancialYear'];
		} else if($eLink instanceof Cash) {
			$page = 'Cash';
			$target = 'cash';
			$value = $eLink['cash']['id'];
			$title = s("Rapprocher des justificatifs d'une ligne de caisse");
			$header = $this->getCashHeader($eLink['cash']);
			$eFinancialYear = $eLink['eFinancialYear'];
		} else if($eLink instanceof Operation) {
			$page = 'Operation';
			$target = 'hash';
			$value = $eLink['hash'];
			$title = s("Rapprocher des justificatifs de ces écritures");
			$header = $this->getOperationHeader($eLink['eOperation']);
			$eFinancialYear = $eLink['eFinancialYear'];
		} else {
			$page = 'Asset';
			$target = 'asset';
			$value = $eLink['asset']['id'];
			$title = s("Rapprocher des justificatifs d'une immobilisation");
			$header = $this->getAssetHeader($eLink['asset']);
			$eFinancialYear = new \financialYear\FinancialYear();
		}

		$url = \structure\StructureUi::urlConnected('/proof/proof:search'.$page).'&'.$target.'='.$value;

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/proof:doAttach'.$page), ['id' => 'proof-attach-to', 'data-attach' => 'proof']);

			$h .= $form->hidden($target, $value);

			$proposed = $cSuggestion->notEmpty();

			// Le refus d'un envoi sans ligne cochée (`Proof::attach.empty`) se lit sous la table de l'encadré
			// visible, celle des propositions quand il y en a, et `ProofAttach.summarize()` le retire au
			// premier cochage.
			$attachRefusal = '<div data-wrapper="attach"></div>';

			if($proposed) {

				$h .= '<div class="util-block-optional proof-attach-proposed">';
					$h .= '<h3>'.$this->getProposedTitle($cSuggestion->count()).'</h3>';
					$h .= $this->getTable('proof', s("Justificatif"), $this->getProposedProofRows($cSuggestion, $cSuggestionChecked, $form, $target, $cLink->empty(), $operationAmount), head: FALSE);
					$h .= $attachRefusal;
				$h .= '</div>';

			}

			// Un justificatif proposé laisse la recherche repliée derrière son bouton. La table reste vide
			// tant que rien n'est rattaché, cherché ni déposé, et la feuille la masque alors (PA-2).
			$h .= '<div class="util-block-optional proof-attach-hand">';
				$h .= '<h3>'.$this->getHandTitle($proposed).'</h3>';
				if($proposed) {
					$h .= '<p class="proof-attach-choose"><a class="btn btn-sm btn-outline-primary" onclick="ProofAttach.choose(this)">'.s("Voir les autres justificatifs").'</a></p>';
				}
				$h .= '<div class="proof-attach-list'.($proposed ? ' hide' : '').'">';
					$h .= $this->getSearch(s("Tiers, montant, nom de fichier..."), $url);
					$h .= $this->getTable('proof', s("Justificatif"), $this->getLinkedProofRows($cLink, $eFinancialYear, $form, $operationAmount).$this->getProofRows($cProof, $operationAmount));
					$h .= $this->getProofNone(FALSE);
					if($proposed === FALSE) {
						$h .= $attachRefusal;
					}
					$h .= $this->getExpand('proof', FALSE, FALSE, FALSE);
				$h .= '</div>';
			$h .= '</div>';

			$h .= $this->getAttachDeposit($target, $value, ($eLink instanceof Asset) ? $eLink['asset'] : new \asset\Asset());

		$h .= $form->close();

		if($cLink->notEmpty()) {
			$side = $this->getPreview($cLink->first()['proof'], 'attach');
		} else if($proposed) {
			$side = $this->getPreview($cSuggestion->first()['proof'], 'attach');
		} else {
			$side = '';
		}

		return new \Panel(
			id: 'panel-proof-attach',
			title: $title,
			body: $header.'<div class="mt-1">'.$this->getLayout($h, $side, optional: TRUE).'</div>',
			footer: $this->getAttachFooter($form, 'proof-attach-to', $cLinkDetachable->notEmpty() ? s("Enregistrer") : s("Rapprocher"), $cLinkDetachable->count() + $cSuggestionChecked->count(), ($cLinkDetachable->notEmpty() or $proposed), ($cLinkDetachable->empty() and $cSuggestionChecked->count() === 1) ? $this->getCommissionAttach($cSuggestionChecked->first()['proof']) : NULL)
		);

	}

	/**
	 * Le dépôt depuis le panneau de rattachement (G4-8), un fichier, pour cette ligne, dans le dernier
	 * bloc du panneau : au bureau la zone où glisser, au téléphone les deux boutons du dépôt. La zone n'a
	 * pas de pied, le geste qui termine étant « Rattacher » (R-43) : elle liste le fichier qui part, et
	 * le justificatif déposé la quitte pour entrer coché en tête de la liste (`ProofAttach.deposit()`).
	 */
	public function getAttachDeposit(string $target, int|string $value, \asset\Asset $eAsset = new \asset\Asset()): string {

		$form = new \util\FormUi();

		$fileAttributes = fn(array $attributes) => $attributes + [
			'accept' => self::ACCEPT,
			'onchange' => 'ProofAttach.pick(this)',
		];
		$input = fn(array $attributes) => $form->file('content', $fileAttributes($attributes + ['class' => 'hide']));

		$text = match($target) {
			'cashflow' => s("Glisser la facture ou le ticket de cette opération ici"),
			'cash' => s("Glisser la facture ou le ticket de cette ligne de caisse ici"),
			'hash' => s("Glisser la facture ou le ticket de ces écritures ici"),
			'asset' => self::getAssetDrop($eAsset),
		};

		$h = '<div class="util-block-optional proof-attach-deposit" data-url="'.\structure\StructureUi::urlConnected('/proof/proof:doCreate').'" data-target="'.$target.'" data-value="'.encode($value).'" '.$this->getSendAttributes().'>';

			$h .= '<h3>'.s("... ou déposer un justificatif").'</h3>';

			$camera = \Asset::icon('camera');
			$camera .= '<div>'.s("Prendre une photo").'</div>';
			$camera .= '<span>'.($eAsset->empty() ? s("Un ticket, une facture papier") : self::getAssetPaper($eAsset)).'</span>';
			$camera .= $input(['accept' => 'image/*', 'capture' => 'environment']);

			$files = \Asset::icon('folder2-open');
			$files .= '<div>'.s("Choisir un fichier").'</div>';
			$files .= '<span>'.s("PDF, photos du téléphone").'</span>';
			$files .= $input([]);

			$tiles = \main\DesignUi::getTileLink('label', $camera).\main\DesignUi::getTileLink('label', $files);

			$h .= \main\DesignUi::getTiles($tiles, ['touch'], 'hide-md-up');

			$h .= \main\DropUi::open('ProofAttach.drop(event, this)');
				$h .= \main\DropUi::getHead($text, '', s("Choisir un fichier"), $form, 'content', $fileAttributes([]), FALSE);
				$h .= \main\DropUi::getList();
			$h .= '</div>';

			$h .= $this->getDepositRowTemplate();

		$h .= '</div>';

		return $h;

	}

	/** La ligne du justificatif qu'on vient de déposer dans le panneau de rattachement, cochée (G4-8). */
	public function getDepositedProofRow(Proof $eProof, ?float $operationAmount): string {

		$control = new \util\FormUi()->inputCheckbox('proof[]', $eProof['id'], ['checked' => TRUE, 'onclick' => 'ProofAttach.summarize(this)']);

		return $this->getProofRow($eProof, $control, FALSE, FALSE, excerpt: $eProof['excerpt'], notes: $this->getProofNotes($eProof), operationAmount: $operationAmount);

	}

	protected function getAssetHeader(\asset\Asset $eAsset): string {

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Libellé").'</dt>';
				$h .= '<dd>'.encode($eAsset['description']).'</dd>';
				$h .= '<dt>'.s("Compte").'</dt>';
				$h .= '<dd>'.encode($eAsset['accountLabel']).'</dd>';
				$h .= '<dt>'.s("Valeur").'</dt>';
				$h .= '<dd>'.\util\TextUi::money($eAsset['value']).'</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qu'un dépôt sur une immobilisation appelle (IM-9) : la carte grise d'un véhicule. La facture et
	 * l'acte justifient l'écriture d'acquisition, et s'y rattachent.
	 */
	public static function getAssetDrop(\asset\Asset $eAsset): string {

		return $eAsset->isVehicle() ?
			s("Glissez ici la carte grise du véhicule") :
			s("Glissez ici la garantie ou la notice de ce bien");

	}

	protected static function getAssetPaper(\asset\Asset $eAsset): string {
		return $eAsset->isVehicle() ? s("Une carte grise") : s("Une garantie, une notice papier");
	}

	protected function getOperationHeader(\journal\Operation $eOperation): string {

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Date").'</dt>';
				$h .= '<dd>'.\util\DateUi::numeric($eOperation['date']).'</dd>';
				$h .= '<dt>'.s("Libellé").'</dt>';
				$h .= '<dd>'.encode($eOperation['description']).'</dd>';
				$h .= '<dt>'.s("Montant").'</dt>';
				$h .= '<dd>'.\util\TextUi::money($eOperation['amount']).'</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	public static function getCashLabel(\cash\Cash $eCash): string {

		if($eCash['description'] !== NULL and $eCash['description'] !== '') {
			return encode($eCash['description']);
		}

		return \cash\CashUi::getText($eCash['source'], $eCash['type'], date: $eCash['date']);

	}

	/**
	 * Une ligne du brouillard n'a pas encore de numéro d'opération : il ne lui est donné qu'à la clôture.
	 */
	protected static function getCashName(\cash\Cash $eCash): string {

		if($eCash['position'] === NULL) {
			return s("Cahier n°{value}, opération à valider", $eCash['register']['id']);
		}

		return \cash\CashUi::getName($eCash);

	}

	protected function getCashHeader(\cash\Cash $eCash): string {

		$label = self::getCashLabel($eCash);

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Cahier").'</dt>';
				$h .= '<dd>'.\cash\RegisterUi::getName($eCash['register']).'</dd>';
				if($eCash['position'] !== NULL) {
					$h .= '<dt>'.s("Opération").'</dt>';
					$h .= '<dd>'.s("n°{value}", $eCash['position']).'</dd>';
				}
				$h .= '<dt>'.s("Date").'</dt>';
				$h .= '<dd>'.\util\DateUi::numeric($eCash['date']).'</dd>';
				$h .= '<dt>'.s("Libellé").'</dt>';
				$h .= '<dd>'.$label.'</dd>';
				$h .= '<dt>'.s("Montant").'</dt>';
				$h .= '<dd>'.\util\TextUi::money($eCash->getSignedAmountIncludingVat()).'</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les justificatifs déjà rattachés à la ligne, cochés en tête du panneau ouvert depuis elle : les
	 * décocher les détache (décidé le 2026-10-05). `linked[]` dit au serveur ce que l'écran a montré,
	 * et seul un rattachement qui peut se détacher le porte. Sinon la case est éteinte et dit pourquoi,
	 * avec la phrase du Détacher éteint, ou montre le cadenas seul quand aucun geste ne la libère.
	 * `data-linked` garde la ligne en place quand une recherche remplace les autres. Tous les
	 * rattachements visent la même ligne, donc le même exercice.
	 */
	public function getLinkedProofRows(\Collection $cLink, \financialYear\FinancialYear $eFinancialYear, \util\FormUi $form, ?float $operationAmount): string {

		$h = '';
		$first = TRUE;

		foreach($cLink as $eLink) {

			$eProof = $eLink['proof'];

			// La case cochée ne suffit pas à dire que le justificatif est déjà là : une proposition cochée d'office lui
			// ressemble.
			$more = '<div class="util-annotation color-success">'.\Asset::icon('check-lg').' '.s("Déjà rattaché").'</div>';

			if($eLink->assertDelete()) {
				$control = $form->inputCheckbox('proof[]', $eProof['id'], ['checked' => TRUE, 'onclick' => 'ProofAttach.summarize(this)']);
				$control .= $form->hidden('linked[]', $eProof);
			} else {
				$control = $form->inputCheckbox('proof[]', $eProof['id'], ['checked' => TRUE, 'disabled' => TRUE]);

				// Sans geste qui le libère, le cadenas seul : la raison n'aurait rien à proposer
				$more .= ($eLink instanceof Cashflow and $eLink->isDeleteLocked())
					? '<div class="util-annotation">'.\Asset::icon('lock-fill').'</div>'
					: '<div class="util-annotation">'.\Asset::icon('lock-fill').' '.$this->getDetachRefusal($eLink, $eFinancialYear).'</div>';
			}

			$h .= $this->getProofRow($eProof, $control, $first, TRUE, $more, operationAmount: $operationAmount);

			$first = FALSE;

		}

		return $h;

	}

	protected function getProposedProofRows(\Collection $cSuggestion, \Collection $cSuggestionChecked, \util\FormUi $form, string $target, bool $looked, ?float $operationAmount): string {

		$h = '';

		foreach($cSuggestion as $eSuggestion) {

			$control = $form->inputCheckbox('proof[]', $eSuggestion['proof']['id'], ['checked' => $cSuggestionChecked->offsetExists($eSuggestion['id']), 'data-commission' => $this->getCommissionAttach($eSuggestion['proof']), 'onclick' => 'ProofAttach.summarize(this)']);

			$h .= $this->getProofRow($eSuggestion['proof'], $control, $looked, FALSE, eSuggestion: $eSuggestion, origin: $target, operationAmount: $operationAmount);

			$looked = FALSE;

		}

		return $h;

	}

	/**
	 * Les justificatifs à cocher du panneau retourné. Chaque ligne garde son aperçu dans un modèle, que
	 * `ProofAttach` recopie dans la colonne de côté quand on la regarde, sans rien charger avant.
	 * `$looked` allume l'œil de la première, dont l'aperçu est montré à l'ouverture.
	 */
	/**
	 * Les résultats d'une recherche dans le panneau d'une ligne. La première ligne devient la ligne
	 * regardée côté navigateur (`ProofAttach.find()`).
	 */
	public function getProofRows(\Collection $cProof, ?float $operationAmount = NULL): string {

		$form = new \util\FormUi();

		$h = '';

		foreach($cProof as $eProof) {

			$control = $form->inputCheckbox('proof[]', $eProof['id'], ['data-commission' => $this->getCommissionAttach($eProof), 'onclick' => 'ProofAttach.summarize(this)']);

			$h .= $this->getProofRow($eProof, $control, FALSE, FALSE, excerpt: $eProof['excerpt'], notes: $this->getProofNotes($eProof), operationAmount: $operationAmount);

		}

		return $h;

	}

	/**
	 * Ce que le rattachement du justificatif ferait du règlement de la vente ou de la facture, quand il y
	 * retiendrait une commission (`commissionChange`, posé sur les justificatifs d'une opération bancaire
	 * seulement), ou pourquoi elle ne le solderait pas. Le pied du panneau le dit quand ce justificatif est
	 * le seul coché (`ProofAttach.summarize()`).
	 */
	protected function getCommissionAttach(Proof $eProof): ?string {

		$commissionChange = $eProof['commissionChange'] ?? [];

		if($commissionChange === []) {
			return NULL;
		}

		if($commissionChange['isFitting'] === FALSE) {
			return self::getCommissionGap($commissionChange['document'], $commissionChange['due'], $commissionChange['transfer'], $commissionChange['commission'], $commissionChange['total']);
		}

		$arguments = ['before' => \util\TextUi::money($commissionChange['before']), 'after' => \util\TextUi::money($commissionChange['after'])];

		return match($commissionChange['document']::class) {
			\selling\Sale::class => s("Le règlement de la vente passe de {before} à {after}, et la vente est payée entièrement.", $arguments),
			\selling\Invoice::class => s("Le règlement de la facture passe de {before} à {after}, et la facture est payée entièrement.", $arguments),
		};

	}

	/**
	 * La commission d'un justificatif qui ne solde pas la vente ou la facture rapprochée de l'opération,
	 * dite au rattachement et dans son refus (`CashflowLib::getCommissionGap()`).
	 */
	public static function getCommissionGap(\selling\Sale|\selling\Invoice $document, float $due, float $transfer, float $commission, float $total): string {

		$arguments = [
			'transfer' => \util\TextUi::money($transfer),
			'commission' => \util\TextUi::money($commission),
			'total' => \util\TextUi::money($total),
			'due' => \util\TextUi::money($due),
		];

		return match($document::class) {
			\selling\Sale::class => s("Le virement de {transfer} et la commission de {commission} font {total}, alors qu'il reste {due} à payer sur la vente.", $arguments),
			\selling\Invoice::class => s("Le virement de {transfer} et la commission de {commission} font {total}, alors qu'il reste {due} à payer sur la facture.", $arguments),
		};

	}

	/** Une recherche sans résultat le dit sous le champ, le dépôt restant dessous (PA-4). */
	public function getProofNone(bool $none): string {

		$h = '<div class="proof-attach-none">';
			if($none) {
				$h .= '<div class="util-empty">'.s("Aucun justificatif à rapprocher ne correspond à votre recherche.").'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function getProofNotes(Proof $eProof): string {

		$notes = [];

		if($eProof['linked'] > 1) {
			$notes[] = s("Rapproché de {value} éléments", $eProof['linked']);
		} else if($eProof['cProofCashflow']->notEmpty()) {
			$notes[] = s("Rapproché de {value}", encode($eProof['cProofCashflow']->first()['cashflow']->getMemo()));
		} else if($eProof['cProofCash']->notEmpty()) {
			$notes[] = s("Rapproché de {value}", self::getCashLabel($eProof['cProofCash']->first()['cash']));
		} else if($eProof['cProofOperation']->notEmpty()) {
			$notes[] = s("Rapproché de {value}", encode($eProof['cProofOperation']->first()['description']));
		} else if($eProof['cProofAsset']->notEmpty()) {
			$notes[] = s("Rapproché de l'immobilisation {value}", encode($eProof['cProofAsset']->first()['asset']['description']));
		}

		if($eProof['opposite']) {
			$notes[] = self::p('direction')->values[$eProof['direction']];
		}

		return implode(' · ', $notes);

	}

	protected function getExcerpt(?array $excerpt): string {

		if($excerpt === NULL) {
			return '';
		}

		$h = '<div class="util-annotation">';
			$h .= $excerpt['before'] ? '… ' : '';
			foreach($excerpt['segments'] as $segment) {
				$h .= $segment['mark'] ? '<span class="util-mark">'.encode($segment['text']).'</span>' : encode($segment['text']);
			}
			$h .= $excerpt['after'] ? ' …' : '';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écart entre le montant du justificatif et celui de l'opération qu'il justifie, sans jugement : un
	 * justificatif peut couvrir plusieurs opérations, ou une opération plusieurs justificatifs (R-52). Le
	 * montant opposé est celui de `Proof::getAmountGap()`.
	 */
	protected function getAmountGap(Proof $eProof, ?float $operationAmount): string {

		$amount = $eProof->getAmountGap($operationAmount);

		if($amount === NULL) {
			return '';
		}

		return '<div class="proof-amount-gap util-annotation">'.s("{proof} pour une opération de {operation}", ['proof' => \util\TextUi::money($amount), 'operation' => \util\TextUi::money(abs($operationAmount))]).'</div>';

	}

	/**
	 * Une ligne de justificatif, et son œil, allumé sur la ligne dont l'aperçu est montré à côté : la
	 * case dit ce qui est retenu, l'œil ce qui est regardé (décision du 2026-10-05). `$more` se lit sous le
	 * nom, avant la date de dépôt, montrée seulement là où sa colonne est masquée. `$operationAmount` est le
	 * montant de l'opération bancaire ou de la ligne de caisse du panneau, dont la ligne cochée dit son
	 * écart sous le nom, la colonne du montant étant trop étroite à côté de l'aperçu pour le tenir (R-52).
	 * La colonne montre le montant que la note d'écart oppose à ce paiement (`Proof::getAmountAttach()`).
	 */
	protected function getProofRow(Proof $eProof, string $control, bool $looked, bool $linked, string $more = '', Suggestion $eSuggestion = new Suggestion(), ?string $origin = NULL, ?array $excerpt = NULL, string $notes = '', ?float $operationAmount = NULL): string {

		$proposed = $eSuggestion->notEmpty();

		$more .= '<div class="util-annotation hide-md-up">'.$this->getListDate($eProof).'</div>';

		$h = '<tr'.($proposed ? ' id="proof-suggestion-'.$eSuggestion['id'].'"' : '').' class="proof-candidates-proof'.($looked ? ' proof-candidates-looked' : '').'"'.($linked ? ' data-linked="1"' : '').' onclick="ProofAttach.look(event, this)">';
			$h .= '<td>';
				$h .= \main\DesignUi::getCheckbox('label', $control);
			$h .= '</td>';
			$h .= '<td class="hide-sm-down">'.$this->getListDate($eProof).'</td>';
			$h .= '<td>';
				$body = '<span class="proof-name">'.encode(self::getName($eProof)).'</span>';
				if(self::hasThirdPartyApart($eProof)) {
					$body .= '<div>'.self::getThirdPartyLabel($eProof).'</div>';
				}
				$body .= $this->getNameNotes($eProof, self::getName($eProof)).$more;
				$body .= $this->getExcerpt($excerpt);
				if($notes !== '') {
					$body .= '<div class="util-annotation">'.$notes.'</div>';
				}
				$body .= $this->getAmountGap($eProof, $operationAmount);
				if($proposed) {
					$body .= $this->getReject($eSuggestion, $origin);
				}
				$h .= \main\DesignUi::getVignette('div', self::getIcon($eProof['type'], $eProof['files']), '<div>'.$body.'</div>');
				$h .= '<template class="proof-candidates-preview">'.$this->getPreview($eProof, 'attach').'</template>';
			$h .= '</td>';
			$h .= '<td class="text-end">';
				$amount = $eProof->getAmountAttach($operationAmount);
				if($amount !== NULL) {
					$h .= \util\TextUi::money($amount, $eProof->getCurrency());
				}
			$h .= '</td>';
			$h .= '<td class="text-end">';
				$h .= '<a class="proof-candidates-preview-link">'.s("Aperçu").'</a>';
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Détacher (r18b) : un seul rattachement, retiré. La cible n'est annoncée de nouveau à justifier
	 * que si rien d'autre ne la couvre, ni un autre justificatif, ni la facture électronique reçue qu'elle règle, ni le
	 * lettrage avec un achat justifié, ni un numéro de pièce resté (`remainsJustified`, posé par la page), et le justificatif ne
	 * revient dans ceux à rattacher que s'il n'avait pas d'autre rattachement. `$cOperation` porte
	 * les groupes d'écritures que le détachement prive de leur étiquette : celui du rattachement à une
	 * écriture, ou ceux issus de l'opération bancaire ou de la ligne de caisse (R-18).
	 */
	public function detach(Cashflow|Cash|Operation $eLink, \Collection $cOperation): \Panel {

		$eProof = $eLink['proof'];

		if($eLink instanceof Cashflow) {

			$eCashflow = $eLink['cashflow'];

			$targetName = s("Opération bancaire");
			$targetSubject = s("L'opération");
			$targetValue = \util\DateUi::numeric($eCashflow['date']).' · '.encode($eCashflow->getMemo()).' · '.\util\TextUi::money($eCashflow['amount']);
			$page = 'doDetachCashflow';
			$consequence = match($cOperation->count()) {
				0 => s("<b>Le justificatif</b> ne sera plus rapproché de l'opération bancaire du {date}.", ['date' => \util\DateUi::numeric($eCashflow['date'])]),
				1 => s("<b>Le justificatif</b> ne sera plus rapproché de l'opération bancaire du {date} ni de son écriture.", ['date' => \util\DateUi::numeric($eCashflow['date'])]),
				default => s("<b>Le justificatif</b> ne sera plus rapproché de l'opération bancaire du {date} ni de ses écritures.", ['date' => \util\DateUi::numeric($eCashflow['date'])]),
			};

		} else if($eLink instanceof Cash) {

			$eCash = $eLink['cash'];

			$targetName = s("Ligne de caisse");
			$targetSubject = s("La ligne de caisse");
			$targetValue = \util\DateUi::numeric($eCash['date']).' · '.self::getCashLabel($eCash).' · '.\util\TextUi::money($eCash->getSignedAmountIncludingVat());
			$page = 'doDetachCash';
			$consequence = match($cOperation->count()) {
				0 => s("<b>Le justificatif</b> ne sera plus rapproché de la ligne de caisse du {date}.", ['date' => \util\DateUi::numeric($eCash['date'])]),
				default => s("<b>Le justificatif</b> ne sera plus rapproché de la ligne de caisse du {date} ni de son écriture.", ['date' => \util\DateUi::numeric($eCash['date'])]),
			};

		} else {

			$eOperation = $cOperation->first();

			$targetName = s("Écriture");
			$targetSubject = s("L'écriture");
			$targetValue = \util\DateUi::numeric($eOperation['date']).' · '.encode($eOperation['description']);
			$page = 'doDetachOperation';
			$consequence = s("<b>Le justificatif</b> ne sera plus rapproché de l'écriture du {date}.", ['date' => \util\DateUi::numeric($eOperation['date'])]);

		}

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Justificatif").'</dt>';
				$h .= '<dd><a href="'.self::url($eProof).'">'.\Asset::icon(self::getIconName($eProof['type'], $eProof['files'])).' '.encode(self::getName($eProof)).'</a></dd>';
				$h .= '<dt>'.$targetName.'</dt>';
				$h .= '<dd>'.$targetValue.'</dd>';

				if($eLink instanceof Operation === FALSE and $cOperation->notEmpty()) {

					$h .= '<dt>'.p("Écriture comptable", "Écritures comptables", $cOperation->count()).'</dt>';
					$h .= '<dd>';

						$values = [];

						foreach($cOperation as $eOperation) {
							$values[] = \util\DateUi::numeric($eOperation['date']).' · '.encode($eOperation['description']);
						}

						$h .= implode('<br />', $values);

					$h .= '</dd>';

				}

			$h .= '</dl>';
		$h .= '</div>';

		$consequences = [
			['icon' => 'x-lg', 'text' => $consequence],
		];

		// Deux conséquences indépendantes : la cible reste justifiée tant qu'un autre justificatif, une facture
		// électronique reçue, un lettrage avec un achat justifié ou un numéro de pièce la justifie, le justificatif reste
		// rattaché tant qu'il porte une autre cible.
		if($eLink['remainsJustified'] === FALSE) {
			$consequences[] = ['icon' => 'arrow-return-left', 'text' => s("<b>{target}</b> sera de nouveau à justifier.", ['target' => $targetSubject])];
		}

		if($eProof['linked'] === 1) {
			$consequences[] = ['icon' => 'arrow-return-left', 'text' => s("<b>Le justificatif</b> reviendra dans ceux à rapprocher.")];
		}

		// Seule la page du détachement d'une opération bancaire prépare `cOperationDocumentKept`, comme `commissionChange`
		$cOperationDocumentKept = $eLink['cOperationDocumentKept'] ?? new \Collection();

		if($cOperationDocumentKept->notEmpty()) {

			$hashesKept = $cOperationDocumentKept->getColumn('hash');
			$groups = [];

			foreach($cOperation->find(fn(\journal\Operation $eOperation) => in_array($eOperation['hash'], $hashesKept, TRUE)) as $eOperation) {
				$groups[] = s("« {description} » du {date}", ['description' => encode($eOperation['description']), 'date' => \util\DateUi::numeric($eOperation['date'])]);
			}

			$consequences[] = ['icon' => 'lock', 'text' => s("<b>Les écritures {value}</b> garderont le numéro de pièce {document}, parce qu'elles ne sont plus modifiables.", ['value' => implode(', ', $groups), 'document' => encode($cOperationDocumentKept->first()['document'])])];

		}

		// Seule la page du détachement d'une opération bancaire prépare `commissionChange` ; les détachements
		// d'une écriture ou d'une caisse passent par la même méthode sans lui
		if(($eLink['commissionChange'] ?? []) !== []) {

			$commissionChange = $eLink['commissionChange'];

			$consequences[] = ['icon' => 'arrow-down', 'text' => match($commissionChange['document']::class) {
				\selling\Sale::class => s("<b>Le règlement de la vente</b> redescendra à {after}, et la vente sera de nouveau payée partiellement.", ['after' => \util\TextUi::money($commissionChange['after'])]),
				\selling\Invoice::class => s("<b>Le règlement de la facture</b> redescendra à {after}, et la facture sera de nouveau payée partiellement.", ['after' => \util\TextUi::money($commissionChange['after'])]),
			}];

		}

		$h .= '<div class="mt-2">';
			$h .= \main\DesignUi::getWeigh('info', 'paperclip', s("Annuler le rapprochement du justificatif"), NULL, $consequences, [s("<b>Le fichier</b> ne sera pas supprimé.")], TRUE);
		$h .= '</div>';

		if($eLink instanceof Operation and $eLink['isErasableWithoutOperation']) {
			$h .= '<div class="util-block-warning mt-1">'.s("Si vous annulez ce rapprochement, ce justificatif ne sera plus conservé, car sa durée de conservation, fixée par l'offre au moment de son dépôt, est passée. Son fichier sera effacé.").'</div>';
		}

		$h .= '<div class="mt-1">';
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/proof/proof:'.$page).'" post-id="'.$eLink['id'].'" class="btn btn-primary" data-waiter="'.s("Annulation en cours...").'">'.s("Annuler le rapprochement").'</a>';
		$h .= '</div>';

		return new \Panel(
			id: 'panel-proof-detach',
			title: s("Annuler le rapprochement d'un justificatif"),
			body: $h
		);

	}

	public function getWithoutProofTreatmentField(\util\FormUi $form, \bank\Cashflow|\cash\Cash $eElement, array $withoutProof, ?string $treatment = NULL, string $name = 'missingTreatment', array $attributes = []): string {

		$period = $withoutProof['isCivil'] ? s("cette année") : s("sur l'exercice");

		$cumulClass = match($withoutProof['level']) {
			'normal' => '',
			'warning' => 'color-warning-on-light',
			'danger' => 'color-danger-on-light',
		};

		$notChargeReason = match($withoutProof['kind']) {
			\proof\WithoutProofLib::COMPANY => s("Au compte courant d'un associé, ni charge ni TVA déduite"),
			\proof\WithoutProofLib::INDIVIDUAL => s("Au compte de l'exploitant, ni charge ni TVA déduite"),
			\proof\WithoutProofLib::UNKNOWN => s("Au compte de l'exploitant ou d'un associé, ni charge ni TVA déduite"),
		};

		$values = [
			[
				'value' => \proof\WithoutProofLib::NOT_CHARGE,
				'label' => \util\FormUi::radioOption(s("Pas une charge de la structure"), $notChargeReason),
			],
			[
				'value' => \proof\WithoutProofLib::CHARGE,
				'label' => \util\FormUi::radioOption(s("Une charge sans TVA déduite"), s("{value} {period} avec celle-ci", ['value' => \util\TextUi::money($withoutProof['cumul']), 'period' => $period]), $cumulClass),
			],
		];

		return $form->group(
			s("Sans justificatif").\util\FormUi::asterisk().\util\FormUi::info($this->getTagStatus($eElement, FALSE)),
			$form->radios($name, $values, $treatment, attributes: ['required' => TRUE] + $attributes),
			['data-wrapper' => $name]
		);

	}

	public function getWithoutProofAccountField(\util\FormUi $form, array $withoutProof, bool $visible, string $name = 'missingAccount', ?string $selected = NULL, ?string $associate = NULL): string {

		if($withoutProof['kind'] === \proof\WithoutProofLib::INDIVIDUAL) {
			return $form->hidden($name, $withoutProof['cAccount']->first()['class']);
		}

		$cAccount = $withoutProof['cAccount'];
		$cAssociate = $cAccount->find(fn($eAccount) => $eAccount['class'] !== (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS);

		$label = match($withoutProof['kind']) {
			\proof\WithoutProofLib::COMPANY => s("Compte associé"),
			\proof\WithoutProofLib::UNKNOWN => s("Compte"),
		};
		$attributes = ['data-wrapper' => $name, 'id' => 'proof-without-account'];

		if($visible === FALSE) {
			$attributes['class'] = 'hide';
		}

		if($associate === NULL and $cAssociate->empty() and $withoutProof['kind'] === \proof\WithoutProofLib::COMPANY) {

			return $form->group($label, \account\AccountUi::getAssociateMissing(s("Enregistrez au moins un compte associé pour passer une dépense sans justificatif à son compte courant.")), $attributes);

		}

		$values = $cAccount->makeArray(fn($eAccount) => [
			'value' => $eAccount['class'],
			'label' => ($eAccount['class'] === (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS)
				? \util\FormUi::radioOption(s("Compte de l'exploitant"), s("108, en entreprise individuelle"))
				: encode($eAccount['name']),
		]);

		$label .= \util\FormUi::asterisk();

		if($associate === NULL) {

			$label .= \util\FormUi::info(s("Vous pouvez ajouter les associés manquants depuis le <link>paramétrage des numéros de compte</link>.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/account/').'">']));

			return $form->group(
				$label,
				$form->radios($name, $values, $selected ?? (($cAccount->count() === 1) ? $cAccount->first()['class'] : NULL), attributes: ['required' => TRUE]),
				$attributes
			);

		}

		$values[] = [
			'value' => \proof\WritingLib::ASSOCIATE,
			'label' => $cAssociate->empty() ? s("Un associé") : s("Un autre associé"),
		];

		$selected ??= ($cAccount->count() === 1) ? $cAccount->first()['class'] : NULL;

		$h = $form->group(
			$label,
			$form->radios($name, $values, $selected, attributes: ['required' => TRUE]),
			$attributes
		);
		$h .= $this->getAssociateField($form, $associate, ($visible and $selected === \proof\WritingLib::ASSOCIATE));

		return $h;

	}

	public function getWritingField(\util\FormUi $form, array $proofWriting, string $url, string $for): string {

		$eProof = $proofWriting['eProof'];

		if($proofWriting['fill'] === \proof\WritingLib::INVOICE_FIRST) {
			$action = NULL;
			$info = '';
		} else if($proofWriting['used']) {
			$action = ($for === 'journal') ? NULL : '<a href="'.$url.'&proof=none">'.s("Ne pas utiliser").'</a>';
			$taken = $this->getWritingTaken($proofWriting, $for);
			$info = ($taken === NULL) ? '' : \util\FormUi::info($taken);
		} else {
			$action = '<a href="'.$url.'">'.s("Remplir depuis le justificatif").'</a>';
			$info = '';
		}

		$details = ($action === NULL) ? '' : ' · '.$action;

		if($proofWriting['used'] and in_array($proofWriting['fill'], [\proof\WritingLib::FULL, \proof\WritingLib::INVOICE_FIRST], TRUE) === FALSE) {
			$details .= '<div class="util-annotation">'.$this->getWritingRead($eProof).'</div>';
		}

		$eProofLast = $proofWriting['cProof']->last();

		$vignettes = '';

		foreach($proofWriting['cProof'] as $eProofWriting) {
			$vignettes .= $this->getVignette($eProofWriting, $this->getWritingConverted($eProofWriting).($eProofWriting->is($eProofLast) ? $details : ''));
		}

		return $form->group(p("Justificatif", "Justificatifs", $proofWriting['cProof']->count()).$info, $vignettes, ['data-wrapper' => 'proof']);

	}

	/**
	 * Le montant d'origine d'un justificatif en devise et le cours qui l'a converti, tel que la BCE le
	 * publie : unités de la devise pour un euro.
	 */
	private function getWritingConverted(Proof $eProof): string {

		$eExchangeRate = $eProof['eExchangeRate'];

		if($eExchangeRate->empty()) {
			return '';
		}

		return '<div class="util-annotation">'.s("{amount}, soit {converted} au cours de la BCE du {date} ({euro} = {rate})", [
			'amount' => \util\TextUi::money(abs($eProof['amountCurrency']), $eExchangeRate['currency']),
			'converted' => \util\TextUi::money(abs($eProof['amount'])),
			'date' => \util\DateUi::numeric($eExchangeRate['date'], \util\DateUi::DATE),
			'euro' => \util\TextUi::money(1, precision: 0),
			'rate' => \util\TextUi::money($eExchangeRate['rate'], $eExchangeRate['currency'], $eExchangeRate->getDecimals(), $eExchangeRate->getDecimals()),
		]).'</div>';

	}

	public function getProofsField(\util\FormUi $form, \Collection $cProof): string {

		$h = '';

		foreach($cProof as $eProof) {
			$h .= $this->getVignette($eProof, $this->getReadingState($eProof));
		}

		return $form->group(s("Justificatif"), $h, ['data-wrapper' => 'proof']);

	}

	private function getVignette(Proof $eProof, string $details): string {

		$link = '<a href="'.self::url($eProof).'">'.encode(self::getName($eProof)).'</a>';

		return \main\DesignUi::getVignette('div', self::getIcon($eProof['type'], $eProof['files']), '<div>'.$link.$details.'</div>');

	}

	public function getWritingWarning(array $proofWriting): string {

		if($proofWriting['fill'] === \proof\WritingLib::INVOICE_FIRST) {
			return $this->getWritingInvoiceFirst($proofWriting);
		}

		if($proofWriting['used'] === FALSE or $proofWriting['fill'] === \proof\WritingLib::FULL) {
			return '';
		}

		$eProof = $proofWriting['eProof'];

		$text = match($proofWriting['fill']) {
			\proof\WritingLib::AMOUNT_MISMATCH => ($proofWriting['rates'] > 1)
				? s("Ni les montants ni les taux ne sont repris, le TTC du justificatif ne vaut pas celui de l'opération.")
				: s("Les montants ne sont pas repris, le TTC du justificatif ne vaut pas celui de l'opération."),
			\proof\WritingLib::VAT_MISMATCH => $proofWriting['vatOverAmount']
				? s("Les montants ne sont pas repris, la TVA du justificatif ({vat}) égale ou dépasse son TTC ({amount}).", [
					'vat' => \util\TextUi::money($proofWriting['readVat'], $eProof->getCurrency()),
					'amount' => \util\TextUi::money(abs($eProof['amount']), $eProof->getCurrency()),
				])
				: s("Les montants ne sont pas repris, le HT et la TVA du justificatif ({base} et {vat}) ne font pas {amount}.", [
					'base' => \util\TextUi::money($proofWriting['readBase'], $eProof->getCurrency()),
					'vat' => \util\TextUi::money($proofWriting['readVat'], $eProof->getCurrency()),
					'amount' => \util\TextUi::money(abs($eProof['amount']), $eProof->getCurrency()),
				]),
			\proof\WritingLib::WRITTEN => s("Ni les montants ni le compte ne sont repris, une écriture a déjà été enregistrée avec ce justificatif."),
		};

		// Une lecture qui ne tombe pas juste est un écart à regarder, une pièce déjà saisie un simple constat.
		$tone = match($proofWriting['fill']) {
			\proof\WritingLib::AMOUNT_MISMATCH, \proof\WritingLib::VAT_MISMATCH => 'warning',
			\proof\WritingLib::WRITTEN => 'info',
		};

		return \main\DesignUi::getCallout($tone, $text, 'mt-1');

	}

	/**
	 * À l'engagement, l'opération bancaire ne fait que régler une facture : l'écran dit pourquoi ni le compte
	 * ni les montants ne sont repris, et mène à la saisie de la facture quand c'est elle qui manque. Un
	 * justificatif seul donne encore son tiers et son numéro de pièce (`CashflowUi::getAllocate()`).
	 */
	private function getWritingInvoiceFirst(array $proofWriting): string {

		$eProof = $proofWriting['eProof'];
		$isSingle = ($proofWriting['cProof']->count() === 1);
		$hasThirdParty = ($isSingle and $eProof['thirdParty']->notEmpty());
		$hasDocument = ($isSingle and $eProof->getNumberDocument() !== NULL);

		$isInvoice = ($proofWriting['refusal'] === \preaccounting\BankLib::REASON_PROOF_INVOICE);
		$isSchedule = ($proofWriting['refusal'] === \preaccounting\BankLib::REASON_PROOF_SCHEDULE);

		// Une fois écrits tous les rejets des prélèvements d'avant, il n'y a plus de rejet à enregistrer
		if($isSchedule and $proofWriting['isInstallmentRejected']) {
			$scheduleReason = s("Une autre opération a déjà prélevé cette échéance.");
		} else if($isSchedule and $proofWriting['isInstallmentTaken']) {
			$scheduleReason = s("Une autre opération a déjà prélevé cette échéance. Si ce prélèvement a été rejeté, enregistrez d'abord le rejet.");
		} else {
			$scheduleReason = s("À l'engagement, l'échéance prélevée par cette opération est d'abord enregistrée au compte du fournisseur de l'échéancier, puis l'opération bancaire la règle.");
		}

		if($hasThirdParty and $hasDocument) {
			$taken = $isInvoice ? s("Seuls le tiers et la pièce comptable sont repris de cette facture.") : s("Seuls le tiers et la pièce comptable sont repris du justificatif.");
		} else if($hasThirdParty) {
			$taken = $isInvoice ? s("Seul le tiers est repris de cette facture.") : s("Seul le tiers est repris du justificatif.");
		} else if($hasDocument) {
			$taken = $isInvoice ? s("Seule la pièce comptable est reprise de cette facture.") : s("Seule la pièce comptable est reprise du justificatif.");
		} else {
			$taken = $isInvoice ? s("Rien n'est repris de cette facture.") : s("Rien n'est repris du justificatif.");
		}

		$reason = match($proofWriting['refusal']) {
			\preaccounting\BankLib::REASON_PROOF_INVOICE => s("À l'engagement, elle est d'abord enregistrée au compte de son fournisseur, puis l'opération bancaire la règle."),
			\preaccounting\BankLib::REASON_PROOF_SCHEDULE => $scheduleReason,
			\preaccounting\BankLib::REASON_SETTLEMENT => s("Une facture de ce fournisseur, de ce montant, est déjà enregistrée et attend que cette opération la règle au compte 401."),
			\preaccounting\BankLib::REASON_THIRD_PARTY_INVOICE => s("Ce fournisseur a déjà des factures enregistrées, et une charge passée ici pourrait compter deux fois celle que l'opération règle."),
			\preaccounting\BankLib::REASON_INVOICE_PAYMENTS,
			\preaccounting\BankLib::REASON_INVOICE_SEVERAL,
			\preaccounting\BankLib::REASON_THIRD_PARTY_UNCERTAIN,
			\preaccounting\BankLib::REASON_ACCRUAL_ACCOUNT => s("À l'engagement, la charge est enregistrée avec la facture, que l'opération bancaire ne fait que régler."),
		};

		$text = $taken.' '.$reason;

		if($proofWriting['isWritable']) {

			if($isSchedule) {
				$label = s("Enregistrer l'échéance et son règlement");
			} else {
				$label = $proofWriting['isCashflowPayer'] ? s("Enregistrer la facture et son règlement") : s("Enregistrer la facture");
			}

			// La saisie s'ouvre seule : empilée sur ce panneau, qui porte déjà un formulaire d'écritures aux mêmes
			// identifiants, ses scripts rempliraient les champs communs de celui-ci et la laisseraient vide
			$text .= ' <a href="'.\structure\StructureUi::urlConnected('/journal/operation:create').'&proof='.$proofWriting['eProof']['id'].'" data-ajax-navigation="never">'.$label.'</a>';

		}

		return \main\DesignUi::getCallout('info', $text, 'mt-1');

	}

	protected function getWritingTaken(array $proofWriting, string $for): ?string {

		$hasAccount = $proofWriting['hasAccount'];
		$hasRate = ($proofWriting['rateKept'] !== NULL);

		if($for === 'cash') {

			// Le 0 % d'un échéancier n'est pas lu sur la pièce, qui ne porte aucun taux
			$hasRate = ($hasRate and $proofWriting['eProof']->isPaymentSchedule() === FALSE);

			if($hasAccount and $hasRate) {
				return s("Compte et taux repris");
			} else if($hasAccount) {
				return s("Compte repris");
			} else if($hasRate) {
				return s("Taux repris");
			} else {
				return NULL;
			}

		}

		$cProof = $proofWriting['cProof'];

		$taken = [];

		if($cProof->find(fn(Proof $eProof) => $eProof['thirdParty']->notEmpty())->notEmpty()) {
			$taken[] = s("tiers");
		}

		if($cProof->find(fn(Proof $eProof) => $eProof['number'] !== NULL)->notEmpty()) {
			$taken[] = s("pièce comptable");
		}

		if($hasAccount) {
			$taken[] = s("compte");
		}

		// Un TTC lu seul vaut celui de l'opération, et ne lui apporte rien : les montants se disent repris quand
		// une TVA a été lue, ou quand plusieurs justificatifs se partagent l'opération
		if($proofWriting['fill'] === \proof\WritingLib::FULL and ($proofWriting['rates'] > 0 or $cProof->count() > 1)) {
			$taken[] = $cProof->find(fn(Proof $eProof) => $eProof['eExchangeRate']->notEmpty())->notEmpty() ? s("montants convertis") : s("montants");
		} else if($hasRate) {
			$taken[] = s("taux");
		}

		if($taken === []) {
			return NULL;
		}

		$last = array_pop($taken);
		$list = ($taken === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $taken), 'last' => $last]);

		return s("{list} repris", ['list' => mb_ucfirst($list)]);

	}

	/**
	 * La saisie ouverte depuis le justificatif n'a pas de « Ne pas utiliser » : la fermer suffit.
	 */
	public function getWritingJournal(\util\FormUi $form, array $proofWriting, string $patternField = ''): string {

		\Asset::js('proof', 'writing.js');

		$h = $form->hidden('proof', $proofWriting['eProof']);
		$h .= $this->getWritingField($form, $proofWriting, '', 'journal');
		$h .= $this->getWritingWarning($proofWriting);
		$h .= $this->getWritingDateWarning($proofWriting);
		$h .= $patternField;
		$h .= $this->getWritingPayer($form, $proofWriting);

		return $h;

	}

	public function getWritingDateWarning(array $proofWriting): string {

		if($proofWriting['dateClosed'] === FALSE) {
			return '';
		}

		$text = s("La date n'est pas reprise, la date du justificatif ({date}) tombe dans un exercice clos.", [
			'date' => \util\DateUi::numeric($proofWriting['eProof']['date'], \util\DateUi::DATE),
		]);

		return \main\DesignUi::getCallout('info', $text, 'mt-1');

	}

	/**
	 * Les payeurs de « Payé par », dans l'ordre de la saisie : les comptes, puis l'associé avant le salarié. La
	 * saisie d'un justificatif et celle d'un lot (`BatchUi::writing()`) les montrent sous les mêmes noms.
	 */
	public static function getPayerValues(\Collection $cAccount, bool $credit, bool $withAssociate, bool $hasAssociate): array {

		$values = $cAccount->makeArray(fn($eAccount) => [
			'value' => $eAccount['class'],
			'label' => match($eAccount['class']) {
				\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => $credit ? s("Pas encore remboursé") : s("Pas encore payé"),
				(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS => s("L'exploitant"),
				\proof\WritingLib::EMPLOYEE_CLASS => s("Un salarié"),
				default => encode($eAccount['description']),
			},
		]);

		if($withAssociate) {

			$employee = array_search(\proof\WritingLib::EMPLOYEE_CLASS, array_column($values, 'value'), TRUE);

			array_splice($values, ($employee === FALSE) ? count($values) : $employee, 0, [[
				'value' => \proof\WritingLib::ASSOCIATE,
				'label' => $hasAssociate ? s("Un autre associé") : s("Un associé"),
			]]);

		}

		return $values;

	}

	/**
	 * « Payé par » se présente comme le choix d'un associé au cahier de caisse : le nom, sans le numéro
	 * de compte. Le choix réécrit la contrepartie, première colonne de la grille. Un avoir se rembourse
	 * à celui qui avait payé ; en trésorerie, le remboursement reçu en banque passe par le rattachement,
	 * qui n'écrit qu'une fois l'opération.
	 */
	public function getWritingPayer(\util\FormUi $form, array $proofWriting): string {

		// L'échéance d'un échéancier ne s'enregistre qu'avec son règlement : le 401 seul n'est pas un choix (`WritingLib::checkJournal()`)
		$cAccount = $proofWriting['isInstallment'] ? new \Collection() : $proofWriting['cAccountPayer'];
		$index = 0;

		$label = ($proofWriting['credit'] ? s("Remboursé à") : s("Payé par")).\util\FormUi::asterisk();

		$values = self::getPayerValues($cAccount, $proofWriting['credit'], $proofWriting['withAssociate'], $proofWriting['hasAssociate']);

		$eCashflowPayment = $proofWriting['eCashflowPayment'];

		if($eCashflowPayment->notEmpty()) {
			array_unshift($values, [
				'value' => \proof\WritingLib::CASHFLOW,
				'label' => s("L'opération bancaire du {date} de {amount}", [
					'date' => \util\DateUi::numeric($eCashflowPayment['date'], \util\DateUi::DATE),
					'amount' => \util\TextUi::money(abs($eCashflowPayment['amount'])),
				]),
			]);
		}

		$content = ($values === []) ? '' : $form->radios('paidBy', $values, $proofWriting['payer'], attributes: ['required' => TRUE]);
		$content .= $this->getWritingCashflowPayer($proofWriting);
		$content .= $this->getWritingCashflowAbsence($proofWriting);

		if($proofWriting['credit'] and $proofWriting['accrual'] === FALSE) {
			$content .= \util\FormUi::info(s("Si le remboursement est arrivé sur votre compte bancaire, <link>rapprochez ce justificatif de l'opération bancaire</link> plutôt que de l'écrire ici.", ['link' => '<a href="'.self::url($proofWriting['eProof']).'">']));
		}

		// En trésorerie, la banque de l'opération s'écrit hors de la grille, et une écriture ajoutée complète la
		// grille jusqu'à elle (`OperationAmount.fillRemainder()`). Sinon, la ligne du payeur ouvre la grille, et
		// son tiers, celui qui a payé, ne se reporte pas sur les charges (`Operation.getThirdPartySourceIndex()`).
		$payerAttribute = ($proofWriting['payer'] === \proof\WritingLib::CASHFLOW and $proofWriting['accrual'] === FALSE)
			? ' data-counterpart="'.$eCashflowPayment['amount'].'"'
			: ' data-payer="'.$index.'"';

		// En trésorerie, l'écriture est datée du paiement de l'associé : ses dates suivent « Payé le » (`ProofWriting.applyPaidAt()`)
		$associateAttributes = ' data-associates="'.encode(implode(' ', $proofWriting['associatePayers'])).'"'.($proofWriting['associateSettlement'] ? ' data-settlement="1"' : '').($proofWriting['accrual'] ? '' : ' data-dates-follow="1"');

		$h = '<div id="proof-paid-by" data-url="'.\structure\StructureUi::urlConnected('/proof/writing:selectPaidBy').'" data-proof="'.$proofWriting['eProof']['id'].'" data-index="'.$index.'"'.$payerAttribute.$associateAttributes.'>';
			$h .= $form->group($label, $content, ['data-wrapper' => 'paidBy']);
			if($proofWriting['withAssociate']) {
				$h .= $this->getAssociateField($form, 'associate['.$index.']', $proofWriting['payer'] === \proof\WritingLib::ASSOCIATE);
			}
			$h .= $this->getPaidAtField($form, $proofWriting);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que « Payé par » l'opération bancaire écrit de plus que la grille : à l'engagement, le règlement au 401
	 * contre la banque, à la date de l'opération ; en trésorerie, la banque de l'opération dans le même groupe.
	 * La phrase suit le choix, que `ProofWriting.changePayer()` bascule sans appel au serveur.
	 */
	private function getWritingCashflowPayer(array $proofWriting): string {

		$eCashflow = $proofWriting['eCashflowPayment'];

		if($eCashflow->empty()) {
			return '';
		}

		$date = \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE);

		if($proofWriting['isInstallment']) {
			$text = s("Le règlement de l'opération bancaire du {date} est enregistré avec l'échéance, au 401 contre la banque, et la solde.", ['date' => $date]);
		} else if($proofWriting['accrual']) {
			$text = $proofWriting['credit']
				? s("Le remboursement de l'opération bancaire du {date} s'enregistrera avec l'avoir, au 401 contre la banque, et le soldera.", ['date' => $date])
				: s("Le règlement de l'opération bancaire du {date} s'enregistrera avec la facture, au 401 contre la banque, et la soldera.", ['date' => $date]);
		} else {
			$text = $proofWriting['credit']
				? s("L'avoir s'enregistrera contre la banque, remboursé par l'opération bancaire du {date}.", ['date' => $date])
				: s("La charge s'enregistrera contre la banque, payée par l'opération bancaire du {date}.", ['date' => $date]);
		}

		$hidden = ($proofWriting['payer'] === \proof\WritingLib::CASHFLOW) ? '' : ' hide';

		return \main\DesignUi::getCallout('info', $text, 'proof-cashflow-payer mt-1'.$hidden);

	}

	/**
	 * Pourquoi l'opération bancaire rattachée ne règle pas la facture dans cette saisie : elle s'enregistre
	 * alors au fournisseur, et l'opération la règle ensuite depuis la banque.
	 */
	private function getWritingCashflowAbsence(array $proofWriting): string {

		if($proofWriting['cashflowAbsence'] === NULL) {
			return '';
		}

		$eProof = $proofWriting['eProof'];
		$eCashflow = $proofWriting['eCashflowAttached'];

		if($proofWriting['cashflowAbsence'] === \proof\WritingLib::ABSENCE_OPEN_INVOICE) {
			return \main\DesignUi::getCallout('info', $this->getWritingOpenInvoice($proofWriting), 'mt-1');
		}

		$text = match($proofWriting['cashflowAbsence']) {
			\proof\WritingLib::ABSENCE_SEVERAL => s("L'opération bancaire rattachée porte aussi d'autres justificatifs, ou ce justificatif est rattaché à plusieurs opérations."),
			\proof\WritingLib::ABSENCE_ALLOCATED => s("L'opération bancaire rattachée a déjà ses écritures."),
			\proof\WritingLib::ABSENCE_DIRECTION => $proofWriting['credit']
				? s("L'opération bancaire rattachée est une sortie d'argent, elle ne rembourse pas cet avoir.")
				: s("L'opération bancaire rattachée est une entrée d'argent, elle ne paie pas cette facture."),
			\proof\WritingLib::ABSENCE_AMOUNT => s("Le justificatif fait {proof}, l'opération bancaire {cashflow}.", [
				'proof' => \util\TextUi::money(abs($eProof['amount'])),
				'cashflow' => \util\TextUi::money(abs($eCashflow['amount'])),
			]),
			\proof\WritingLib::ABSENCE_LINES => s("Les montants du justificatif ne sont pas repris, l'opération bancaire ne peut donc pas le régler ici."),
			\proof\WritingLib::ABSENCE_METHOD => s("L'opération bancaire rattachée n'a pas encore de moyen de paiement, que son règlement demande."),
			\proof\WritingLib::ABSENCE_FINANCIAL_YEAR => s("L'opération bancaire du {date} ne tombe pas dans l'exercice où s'enregistre la facture.", [
				'date' => \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE),
			]),
		};

		if($proofWriting['isInstallment']) {
			$text .= ' '.s("L'échéance n'est enregistrée qu'avec son règlement, et les échéances suivantes attendent celle-ci.");
		} else {
			$text .= ' '.($proofWriting['credit'] ? s("Enregistrez l'avoir, puis soldez-le depuis l'opération bancaire.") : s("Enregistrez la facture, puis réglez-la depuis l'opération bancaire."));
		}

		return \main\DesignUi::getCallout('info', $text, 'mt-1');

	}

	/**
	 * Une facture du fournisseur de ce montant attend déjà son règlement, sans porter la pièce du justificatif :
	 * peut-être la même, saisie sous un autre numéro. L'opération ne la règle donc pas d'ici, et l'écran la
	 * nomme pour que l'utilisateur tranche.
	 */
	private function getWritingOpenInvoice(array $proofWriting): string {

		$eOperation = $proofWriting['eOperationOpen'];

		$values = [
			'date' => \util\DateUi::numeric($eOperation['date'], \util\DateUi::DATE),
			'link' => '<a href="'.\structure\StructureUi::urlJournal(eFinancialYear: $eOperation['financialYear']).'/livre-journal?hash='.encode($eOperation['hash']).'">',
		];

		if($proofWriting['credit']) {
			return ($eOperation['document'] === NULL)
				? s("Il y a déjà un avoir du {date}, du même montant, qui n'a pas été remboursé (<link>voir l'écriture</link>). Si c'est le même, enregistrez son remboursement directement depuis l'opération bancaire.", $values)
				: s("Il y a déjà un avoir du {date} (référence {document}), du même montant, qui n'a pas été remboursé (<link>voir l'écriture</link>). Si c'est le même, enregistrez son remboursement directement depuis l'opération bancaire.", $values + ['document' => encode($eOperation['document'])]);
		} else {
			return ($eOperation['document'] === NULL)
				? s("Il y a déjà une facture du {date}, du même montant, qui n'a pas été réglée (<link>voir l'écriture</link>). Si c'est la même, enregistrez son règlement directement depuis l'opération bancaire.", $values)
				: s("Il y a déjà une facture du {date} (référence {document}), du même montant, qui n'a pas été réglée (<link>voir l'écriture</link>). Si c'est la même, enregistrez son règlement directement depuis l'opération bancaire.", $values + ['document' => encode($eOperation['document'])]);
		}

	}

	/**
	 * Le tiers de l'associé dont le compte courant se crée avec l'écriture (G3-16), sous le choix
	 * « Un associé », qui l'affiche ou le cache.
	 */
	public function getAssociateField(\util\FormUi $form, string $name, bool $visible): string {

		return $form->dynamicGroup(new \account\Account(['thirdParty' => new \thirdParty\ThirdParty()]), 'thirdParty', function(\PropertyDescriber $d) use($name, $visible) {
			$d->name = $name;
			$d->label = s("Associé");
			$d->group = ['class' => $visible ? 'proof-associate' : 'proof-associate hide', 'data-wrapper' => 'associate', 'data-url' => \structure\StructureUi::urlConnected('/proof/writing:selectAssociate')];
			$d->labelAfter = \util\FormUi::info(s("Son compte courant est créé avec l'écriture s'il n'en a pas encore."));
			$d->autocompleteBody = ['associate' => 1];
		});

	}

	/**
	 * « Payé le », sous l'associé : la date de la pièce par défaut. À l'engagement, la facture garde la date
	 * de la pièce et le paiement s'écrit à part ; en trésorerie, la charge prend cette date, et
	 * `ProofWriting.applyPaidAt()` la reporte sur les lignes de la grille.
	 */
	private function getPaidAtField(\util\FormUi $form, array $proofWriting): string {

		$visible = in_array($proofWriting['payer'], $proofWriting['associatePayers'], TRUE);

		$label = $proofWriting['credit'] ? s("Remboursé le") : s("Payé le");
		$info = $proofWriting['associateSettlement'] ? \util\FormUi::info(self::getPaidAtInfo($proofWriting['credit'])) : '';

		return $form->group(
			$label,
			$form->date('paidAt', $proofWriting['eProof']['date']).$info,
			['class' => $visible ? 'proof-paid-at' : 'proof-paid-at hide', 'data-wrapper' => 'paidAt']
		);

	}

	/**
	 * Ce que fait le paiement d'un associé qui s'enregistre à part de la facture (`WritingLib::isAssociateSettlement()`),
	 * sous « Payé le » de la saisie d'un justificatif comme sous « Payé par » de la saisie d'un lot.
	 */
	public static function getPaidAtInfo(bool $credit): string {

		return $credit
			? s("L'avoir reste à la date du justificatif. Le remboursement est enregistré à cette date, entre le compte du fournisseur et le compte courant de l'associé.")
			: s("La facture reste à la date du justificatif. Le paiement est enregistré à cette date, entre le compte du fournisseur et le compte courant de l'associé.");

	}

	/**
	 * Le compte que l'enregistrement écrira pour l'associé choisi : son compte courant, ou le numéro que
	 * `AccountLib::getOrCreateAssociate()` lui créera s'il n'en a pas (`$nextClass`).
	 */
	public function getAssociatePlaceholder(\thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), \account\Account $eAccount = new \account\Account(), ?string $nextClass = NULL): string {

		if($eThirdParty->empty()) {
			return s("Compte courant de l'associé");
		}

		if($eAccount->empty()) {
			return s("{value} à créer", $nextClass);
		}

		return $eAccount['class'].' '.$eAccount['description'];

	}

	protected function getWritingRead(Proof $eProof): string {

		$parts = [];

		if($eProof->getThirdPartyName() !== NULL) {
			$parts[] = encode($eProof->getThirdPartyName());
		}

		if($eProof['date'] !== NULL) {
			$parts[] = \util\DateUi::numeric($eProof['date'], \util\DateUi::DATE);
		}

		$vatByRate = $eProof['vatByRate'] ?? [];

		if(count($vatByRate) === 1) {
			$vat = \util\TextUi::money(abs((float)$vatByRate[0]['amount']), $eProof->getCurrency());
		} else {
			$vat = implode(', ', array_map(fn($rate) => s("{amount} à {rate} %", ['amount' => \util\TextUi::money(abs((float)$rate['amount']), $eProof->getCurrency()), 'rate' => \util\TextUi::number((float)$rate['rate'], NULL)]), $vatByRate));
		}

		$parts[] = ($vatByRate === [])
			? \util\TextUi::money(abs($eProof['amount']), $eProof->getCurrency())
			: s("{amount} dont TVA {vat}", ['amount' => \util\TextUi::money(abs($eProof['amount']), $eProof->getCurrency()), 'vat' => $vat]);

		return implode(' · ', $parts);

	}

	public function getWithoutProofFound(\util\FormUi $form, string $treatment): string {

		$content = s("Un justificatif est rapproché de l'opération bancaire de cette écriture.").' ';
		$content .= match($treatment) {
			\proof\WithoutProofLib::NOT_CHARGE => s("Vous pouvez la passer en charge et déduire la TVA."),
			\proof\WithoutProofLib::CHARGE => s("Vous pouvez déduire la TVA."),
		};

		$h = \main\DesignUi::getCallout('info', $content);

		return $form->group(content: $h);

	}

	/**
	 * La TVA dans un champ rapide : autoliquidée, la pièce n'en facture pas, et les taux se masquent
	 * (`proof.css`) ; `Proof::properties()` remplace alors ceux que le formulaire poste encore. Seul un
	 * achat s'autoliquide.
	 *
	 * Chaque rubrique est un groupe du formulaire, son libellé au-dessus de son champ : sous le montant, elle pèse
	 * autant que lui. Dans la feuille de la seule TVA (`$vatSheet`), les taux viennent en premier, et « dont TVA » reste
	 * dans leur bloc, que l'interrupteur masque avec eux : le describer dit à la feuille de ne pas poser le sien
	 * (`quickSheetLabel`).
	 */
	public static function getVatQuickField(\util\FormUi $form, Proof $e, array $attributes, bool $vatSheet = FALSE): string {

		$e->expects(['direction', 'vatAutoLiquidation']);

		// Les lignes de taux n'ont pas de champ unique à viser, et la dernière rendue est celle du modèle. La feuille de la
		// seule TVA porte déjà la propriété sur son groupe, où le serveur rattache son refus : celui des taux n'en reprend
		// pas le nom, sans quoi le message s'écrirait deux fois sous « dont TVA ».
		$rates = $form->group(self::p('vatByRate')->label, self::getVatByRateField($form, $e, $attributes), ['data-wrapper' => $vatSheet ? '' : 'vatByRate', 'for' => FALSE]);

		if($e['direction'] !== Proof::IN) {
			// La mention est un fait du document lu, et seul le sens décide de l'écriture : une vente la garde, pour
			// que la pièce retrouve sa TVA si le sens revient à Achat.
			return $form->hidden('vatAutoLiquidation', $e['vatAutoLiquidation'] ? 1 : 0).$rates;
		}

		$switch = $form->group(self::p('vatAutoLiquidation')->label, $form->dynamicField($e, 'vatAutoLiquidation'), ['data-wrapper' => 'vatAutoLiquidation']);
		$rates = '<div class="proof-vat-quick-rates">'.$rates.'</div>';

		$h = '<div class="proof-vat-quick">';
			$h .= $vatSheet ? $rates.$switch : $switch.$rates;
		$h .= '</div>';

		return $h;

	}

	public static function getVatByRateField(\util\FormUi $form, Proof $e, array $attributes): string {

		$rates = $e['vatByRate'] ?? [['rate' => NULL, 'amount' => NULL]];

		if($attributes['disabled'] ?? FALSE) {

			$h = '';

			foreach($rates as $index => $rate) {
				$h .= $form->inputGroup(
					$form->number('vatByRate['.$index.'][rate]', $rate['rate'], $attributes).
					$form->unit('%').
					$form->number('vatByRate['.$index.'][amount]', $rate['amount'], $attributes).
					$form->unit($e->getCurrency()),
					['class' => 'mb-1']
				);
			}

			return $h;

		}

		$h = '<div class="proof-vat" data-amount="'.$e['amount'].'" data-currency="'.$e->getCurrency().'" onrender="ProofVat.refresh(this)">';

			$h .= '<div class="proof-vat-lines">';
				foreach($rates as $index => $rate) {
					$h .= self::getVatByRateLine($form, $e, $index, $rate['rate'], $rate['amount']);
				}
			$h .= '</div>';

			$h .= '<template>'.self::getVatByRateLine($form, $e, '__index__', NULL, NULL).'</template>';

			$h .= '<a class="btn btn-outline-primary proof-vat-add">'.\Asset::icon('plus-circle').' '.s("Ajouter un taux").'</a>';

		$h .= '</div>';

		return $h;

	}

	protected static function getVatByRateLine(\util\FormUi $form, Proof $e, int|string $index, ?float $rate, ?float $amount): string {

		return $form->inputGroup(
			$form->number('vatByRate['.$index.'][rate]', $rate, ['step' => 0.01, 'class' => 'proof-vat-rate']).
			$form->unit('%').
			$form->number('vatByRate['.$index.'][amount]', $amount, ['step' => 0.01, 'class' => 'proof-vat-amount']).
			$form->unit('<span class="proof-vat-currency">'.$e->getCurrency().'</span>').
			'<a class="input-group-addon proof-vat-remove">'.\Asset::icon('trash').'</a>',
			['class' => 'proof-vat-line mb-1']
		);

	}

	/**
	 * Le libellé d'une propriété hors formulaire. Un libellé écrit en closure reçoit le justificatif : Form.u.php la
	 * résout seul, un affichage nu non.
	 */
	public static function getPropertyLabel(string $property, Proof $eProof): string {

		$label = self::p($property)->label;

		return is_closure($label) ? $label($eProof) : $label;

	}

	/** Le libellé de la somme payée d'une pièce qui la garde (`Proof::hasPaidAmountNature()`). */
	public static function getPaidAmountLabel(Proof $eProof): string {

		return $eProof->isPayslip() ? s("Net payé") : s("Versé");

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Proof::model()->describer($property, [
			'direction' => s("Sens"),
			'nature' => s("Type"),
			'thirdParty' => s("Tiers"),
			'siren' => s("SIREN"),
			'date' => s("Date"),
			'number' => s("Référence"),
			'amount' => s("Montant TTC"),
			'amountDueForPayment' => s("Versé"),
			'currency' => s("Devise"),
			'vatByRate' => s("dont TVA"),
			'vatAutoLiquidation' => s("TVA autoliquidée"),
			'dueDate' => s("Échéance"),
			'folder' => s("Dossier"),
			'name' => s("Nom"),
			'payer' => s("Payé par"),
			'paymentMethod' => s("Règlement"),
		]);

		switch($property) {

			case 'direction' :
				$d->values = [
					Proof::IN => s("Achat"),
					Proof::OUT => s("Vente"),
				];
				break;

			// Vide tant qu'aucun nom n'est donné : prérempli, le nom composé par la lecture se figerait à
			// l'enregistrement et ne suivrait plus une correction (R-40b)
			case 'name' :
				$d->placeholder = fn(Proof $e) => self::getReadingName($e) ?? $e['fileName'];
				break;

			case 'nature' :
				$d->values = [
					Proof::INVOICE => s("Facture"),
					Proof::CREDIT_NOTE => s("Avoir"),
					Proof::RECEIPT => s("Ticket"),
					Proof::OTHER => s("Autre document"),
					Proof::CASH_WITHDRAWAL => s("Retrait d'espèces"),
					Proof::CASH_DEPOSIT => s("Remise d'espèces"),
					Proof::PAYMENT_NOTICE => s("Avis de versement"),
					Proof::SOCIAL_CONTRIBUTION => s("Appel de cotisations sociales"),
					Proof::PAYMENT_SCHEDULE => s("Échéancier"),
					Proof::TAX_PAYMENT => s("Paiement d'impôt"),
					Proof::CHEQUE_DEPOSIT => s("Remise de chèques"),
					Proof::REMINDER => s("Relance"),
					Proof::PAYOUT_STATEMENT => s("Relevé de versements"),
					Proof::PAYSLIP => s("Bulletin de paie"),
					Proof::BANK_STATEMENT => s("Relevé bancaire"),
				];
				break;

			case 'bankImportRefusal' :
				$d->values = [
					Proof::ACCOUNT => s("Choisissez le compte bancaire de ce relevé pour l'envoyer dans ses imports."),
					Proof::REAL_SERVICE => s("Une structure de formation n'importe pas de relevé PDF, ce relevé reste donc dans vos justificatifs."),
					Proof::TEST => s("Une structure de test n'importe pas de relevé PDF, ce relevé reste donc dans vos justificatifs."),
					Proof::SIZE => s("Ce relevé dépasse la taille qu'accepte l'import de la banque."),
					Proof::FORMAT => s("L'import de la banque ne prend que des relevés PDF."),
					Proof::LOCKED => s("Ce relevé est protégé par un mot de passe, l'import de la banque ne peut pas le lire."),
					Proof::UNREADABLE => s("L'import de la banque n'a pas pu lire ce relevé. Téléchargez-le de nouveau depuis votre banque, puis déposez-le."),
					Proof::PAGES => s("Ce relevé dépasse le nombre de pages qu'accepte l'import de la banque."),
					Proof::FILES => s("D'autres relevés sont en cours de lecture sur le compte choisi. Envoyez celui-ci quand leur lecture sera finie, ou choisissez un autre compte."),
					Proof::IMPORTED => s("Ce relevé est déjà déposé dans les imports du compte choisi. Retrouvez-le dans ses imports, ou choisissez un autre compte."),
				];
				break;

			case 'folder' :
				$d->values = [
					Proof::INSURANCE => s("Assurance"),
					Proof::PAYROLL => s("Paie"),
					Proof::LOAN => s("Emprunts"),
					Proof::LEASE => s("Locations et crédit-bail"),
				];
				// Le champ rapide s'ouvre aussi depuis une ligne de la liste : son titre dit quel justificatif on range
				$d->quickTitle = fn(Proof $e) => ProofUi::getName($e);
				// Les dossiers libres se choisissent avec les dossiers fixes : `Proof::properties()` sait les distinguer
				$d->field = fn(\util\FormUi $form, Proof $e, string $property, \PropertyDescriber $d) => $form->radios('folder', array_map(encode(...), ProofUi::getFolderChoices($e['cFolder'])), $e['customFolder']->empty() ? $e['folder'] : $e['customFolder']['id'], $d->attributes);
				$d->after = fn(\util\FormUi $form, Proof $e) => $e['isErasableOutsideFolder'] ? '<div class="util-block-warning">'.ProofUi::getErasableConfirm().'</div>' : '';
				break;

			// La fiche lit le nom de la structure et celui de qui a déposé. Une réponse donnée passe de l'un à
			// l'autre, sans retour à l'absence de réponse que plus aucun geste ne rendrait (`Proof::properties()`)
			case 'payer' :
				$d->field = 'radio';
				$d->label = s("Payé par");
				$d->values = fn(Proof $e) => [
					Proof::STRUCTURE => encode(\structure\Structure::getConnected()['name']),
					// Le nom de qui a déposé, quand la fiche le connaît (`ProofLib::fillAssociate()`)
					Proof::DEPOSITOR => $e['eThirdPartyAssociate']->notEmpty() ? \user\UserUi::name($e['eThirdPartyAssociate']['user']) : s("La personne qui l'a déposé"),
				];
				$d->required = TRUE;
				$d->quickTitle = fn(Proof $e) => ProofUi::getName($e);
				break;

			case 'thirdParty' :
				$d->autocompleteBody = function(\util\FormUi $form, Proof $e) {
					return [
						'origin' => 'proof',
						'proof' => $e['id'],
					];
				};
				new \thirdParty\ThirdPartyUi()->query($d, \structure\Structure::getConnected());
				break;

			// Seul le SIREN sûr se préremplit : celui dont la lecture doute arrive vide, avec « ? », pour qu'aucun
			// numéro douteux ne s'enregistre faute d'avoir été effacé
			case 'siren' :
				$d->prepend = \main\DesignUi::getSirenIcon();
				$d->default = fn(Proof $e) => $e->getSiren();
				$d->placeholder = fn(Proof $e) => $e->isSirenDoubted() ? '?' : NULL;
				$d->labelAfter = fn(Proof $e) => $e->isSirenDoubted() ? \util\FormUi::info(s("Le SIREN est illisible sur le justificatif. Saisissez-le si vous le connaissez.")) : '';
				// Un SIREN se recopie comme il est imprimé, en trois groupes (« 000 000 018 ») : la longueur de la
				// colonne couperait le dernier chiffre, et l'étape `spaces` retire les espaces avant la validation
				$d->attributes = ['inputmode' => 'numeric', 'maxlength' => 11];
				break;

			case 'date' :
				$d->quickTitle = s("Date du justificatif");
				$d->quickTitleIsLabel = TRUE;
				$d->prepend = \Asset::icon('calendar-date');
				break;

			// Le versé d'un relevé de versements ou le net payé d'un bulletin de paie, dans la devise de son montant,
			// comme la TVA
			case 'amountDueForPayment' :
				$d->field = fn(\util\FormUi $form, Proof $e, string $property, \PropertyDescriber $d): string => $form->inputGroup(
					$form->number('amountDueForPayment', $e['amountDueForPayment'], ['step' => 0.01] + $d->attributes).
					$form->unit($e->getCurrency())
				);
				break;

			case 'amount' :
				$d->field = function(\util\FormUi $form, Proof $e, string $property, \PropertyDescriber $d): string {

					$currencies = array_unique([$e->getCurrency(), 'EUR', 'CHF', 'GBP', 'USD']);

					$h = $form->inputGroup(
						$form->number('amount', $e['amount'], ['step' => 0.01] + $d->attributes).
						$form->select('currency', array_combine($currencies, $currencies), $e->getCurrency(), ['required' => TRUE] + $d->attributes)
					);

					// Le champ rapide du montant porte sa TVA : les deux se construisent ensemble (`proof:quick`).
					if($e->isQuick()) {
						$h .= ProofUi::getVatQuickField($form, $e, $d->attributes);
					}

					return $h;

				};
				$d->wrapper = 'amount currency';
				// Comme le mode de règlement : la tête dit de quel justificatif il s'agit
				$d->quickTitle = fn(Proof $e) => ProofUi::getName($e);
				break;

			case 'vatByRate' :
				$d->field = fn(\util\FormUi $form, Proof $e, string $property, \PropertyDescriber $d) => $e->isQuick() ? ProofUi::getVatQuickField($form, $e, $d->attributes, vatSheet: TRUE) : ProofUi::getVatByRateField($form, $e, $d->attributes);
				$d->wrapper = 'vatByRate';
				$d->quickTitle = fn(Proof $e) => ProofUi::getName($e);
				// Le champ rapide rend « dont TVA » dans le bloc des taux, que l'interrupteur « TVA autoliquidée » masque avec eux
				$d->quickSheetLabel = FALSE;
				break;

			case 'vatAutoLiquidation' :
				$d->field = fn(\util\FormUi $form, Proof $e, string $property, \PropertyDescriber $d) => $form->switch('vatAutoLiquidation', $e['vatAutoLiquidation'] ? 1 : 0, [
					'valueOn' => 1,
					'valueOff' => 0,
					'labelOn' => s("Oui"),
					'labelOff' => s("Non"),
				]);
				break;

			case 'dueDate' :
				$d->prepend = \Asset::icon('calendar-date');
				break;

			case 'paymentMethod' :
				$d->values = [
					Proof::TRANSFER => s("Virement"),
					Proof::DIRECT_DEBIT => s("Prélèvement"),
					Proof::CARD => s("Carte bancaire"),
					Proof::CHECK => s("Chèque"),
					Proof::CASH => s("Espèces"),
					Proof::BILL_EXCHANGE => s("Effet de commerce"),
				];
				$d->placeholder = s("Non renseigné");
				$d->quickTitle = fn(Proof $e) => ProofUi::getName($e);
				break;

		}

		return $d;

	}

}
?>
