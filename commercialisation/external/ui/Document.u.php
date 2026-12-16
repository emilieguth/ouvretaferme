<?php
namespace external;

/**
 * Les écrans d'un document déposé, ticket de balance, facture ou ticket de caisse (planches 2 et 4 du
 * chantier) : le dépôt (DA), la fiche de vérification avec ses cartes (émetteur, client) et ses écrans
 * de refus, les photos et la pesée de l'import (W2).
 */
class DocumentUi {

	public function __construct() {

		\Asset::css('external', 'document.css');
		\Asset::js('external', 'document.js');

	}

	public static function url(Document $eDocument): string {

		$eDocument->expects(['id']);

		return \structure\StructureUi::urlBase(new \structure\Structure()).'/vente-externe/'.$eDocument['id'];

	}

	public static function urlWaiting(\structure\Structure $eStructure): string {
		return \structure\StructureUi::urlBase($eStructure).'/ventes-a-importer';
	}

	/**
	 * L'adresse d'une action d'un document ou d'une ligne : les pages du paquet lisent la structure
	 * connectée dans `structure` (`StructureLib::load()`).
	 */
	public static function route(string $page, \Element $e = new Document(), array $arguments = []): string {

		if($e->notEmpty()) {
			$arguments = ['id' => $e['id']] + $arguments;
		}

		return \structure\StructureUi::urlConnected($page).($arguments === [] ? '' : '&'.http_build_query($arguments));

	}

	/**
	 * Le nom d'un document, d'après ce que la lecture a reconnu : son type et ce qui l'identifie. Un
	 * document en lecture, que la lecture n'a pas reconnu, qu'elle a refusé sans lui rendre de type ou
	 * qu'elle n'a pas pu finir, se nomme par son dépôt.
	 */
	public static function getName(Document $eDocument): string {

		if(self::isNamedByDeposit($eDocument)) {

			// Créé depuis un justificatif, il n'a pas été déposé, et son nom se lit aussi sur la fiche du justificatif,
			// loin de l'heure du jour : la date de sa création, faute de nature avant la lecture
			if($eDocument['proof']->notEmpty()) {
				return s("Document du {value}", \util\DateUi::numeric($eDocument['createdAt'], \util\DateUi::DATE));
			}

			return self::getDeposited($eDocument);

		}

		if($eDocument['type'] === Document::INVOICE) {
			return self::getInvoiceName($eDocument);
		}

		if($eDocument['date'] === NULL) {
			return self::p('type')->values[$eDocument['type']];
		}

		$date = \util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE);

		if($eDocument['type'] === Document::ORDER and ($eDocument['software'] ?? NULL) === ReadAmapjLib::SOFTWARE) {
			return s("Feuille de distribution du {value}", $date);
		}

		return match($eDocument['type']) {
			Document::BALANCE => s("Ticket de balance du {value}", $date),
			Document::RECEIPT => s("Ticket de caisse du {value}", $date),
			Document::ORDER => s("Commande du {value}", $date),
			Document::OTHER => s("Document du {value}", $date),
		};

	}

	// Un refus sans type garde celui du dépôt (`DocumentLib::fillTyped()`), qui ne dit rien du document
	protected static function isNamedByDeposit(Document $eDocument): bool {

		return (
			in_array($eDocument['status'], [Document::READING, Document::UNREADABLE, Document::FAILED], TRUE) or
			($eDocument['status'] === Document::REFUSED and $eDocument['typed'] === FALSE)
		);

	}

	// Le type que nomment les gestes d'un document : aucun pour un document nommé par son dépôt
	protected static function getTypeNamed(Document $eDocument): string {
		return self::isNamedByDeposit($eDocument) ? Document::OTHER : $eDocument['type'];
	}

	/**
	 * Le nom court d'un document dans l'identification d'une vente importée : un ticket de balance y perd
	 * « de balance », le plus fréquent des documents déposés.
	 */
	public static function getShortName(Document $eDocument): string {

		if(self::isNamedByDeposit($eDocument)) {
			return s("Document déposé");
		}

		if(
			$eDocument['type'] === Document::BALANCE and
			$eDocument['date'] !== NULL
		) {
			return s("Ticket du {value}", \util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE));
		}

		return self::getName($eDocument);

	}

	protected static function getInvoiceName(Document $eDocument): string {

		if($eDocument['number'] !== NULL) {
			return s("Facture n°{value}", encode($eDocument['number']));
		}

		if($eDocument['documentDate'] !== NULL) {
			return s("Facture du {value}", \util\DateUi::numeric($eDocument['documentDate'], \util\DateUi::DATE));
		}

		return self::p('type')->values[Document::INVOICE];

	}

	// L'heure du dépôt, et sa date quand ce n'était pas aujourd'hui
	protected static function getDeposited(Document $eDocument): string {

		$time = \util\DateUi::numeric($eDocument['createdAt'], \util\DateUi::TIME_HOUR_MINUTE);

		if(substr($eDocument['createdAt'], 0, 10) === \Clock::date()) {
			return s("Document déposé à {time}", ['time' => $time]);
		}

		return s("Document déposé le {date} à {time}", ['date' => \util\DateUi::numeric($eDocument['createdAt'], \util\DateUi::DATE), 'time' => $time]);

	}

	/**
	 * L'en-tête d'une fiche : le titre et l'état, puis ce que la présentation ne dit pas, l'identification
	 * du document (R-31). Une facture dit son émission et son logiciel, un ticket de balance sa balance
	 * et son rapport. Les fichiers se comptent sur un document à déposer de nouveau : c'est à ses photos
	 * qu'il faut en ajouter une, et une facture en photos est un refus (r2) dont le contexte est le dépôt.
	 * Une fois la lecture finie, le compte mène au panneau des fichiers (R-51c). En lecture, il ne
	 * compte que les photos, sans lien : la fiche d'un document en lecture n'a que l'attente à montrer (R-51c).
	 */
	public function getHeader(Document $eDocument, string $state): string {

		$context = [];

		// Un document à vérifier ou importé montre ses fichiers dans la page, pas derrière un lien
		$deposit = (
			$eDocument['status'] !== Document::IMPORTED and (
				$eDocument['status'] !== Document::READ or
				$eDocument['control']['unread']
			)
		);

		$photos = ($deposit and $eDocument['photos'] > 0);

		if(self::isNamedByDeposit($eDocument) === FALSE) {

			if($eDocument['type'] === Document::INVOICE and $photos === FALSE) {

				if($eDocument['documentDate'] !== NULL) {

					$date = \util\DateUi::numeric($eDocument['documentDate'], \util\DateUi::DATE);

					$context[] = ($eDocument['software'] === NULL) ?
						s("Émise le {date}", ['date' => $date]) :
						s("Émise le {date} avec {software}", ['date' => $date, 'software' => encode($eDocument['software'])]);

				} else if($eDocument['software'] !== NULL) {
					$context[] = s("Émise avec {value}", encode($eDocument['software']));
				}

			}

			if($eDocument['type'] === Document::BALANCE) {

				if($eDocument['scale'] !== NULL) {
					$context[] = s("Balance {value}", encode($eDocument['scale']));
				}

				if($eDocument['report'] !== NULL) {
					$context[] = s("rapport {value}", encode($eDocument['report']));
				}

				if($eDocument['tickets'] !== NULL) {
					$context[] = p("{value} vente", "{value} ventes", $eDocument['tickets']);
				}

			}

			if($eDocument['type'] === Document::RECEIPT and $eDocument['number'] !== NULL) {
				$context[] = s("Ticket n°{value}", encode($eDocument['number']));
			}

			// La feuille AmapJ porte le nom de son AMAP, que la page nomme plutôt que le dépôt
			if($eDocument['type'] === Document::ORDER and $eDocument->isSheet() and ($eDocument['buyer']['name'] ?? NULL) !== NULL) {
				$context[] = encode($eDocument['buyer']['name']);
			}

			if($context === [] and $eDocument['proof']->empty()) {
				$context[] = s("Déposé le {date} à {time}", [
					'date' => \util\DateUi::numeric($eDocument['createdAt'], \util\DateUi::DATE),
					'time' => \util\DateUi::numeric($eDocument['createdAt'], \util\DateUi::TIME_HOUR_MINUTE)
				]);
			}

		}

		// Le justificatif d'origine, que `DocumentLib::fillProof()` ne garde que pour qui lit la comptabilité
		if($eDocument['proof']->notEmpty()) {
			$context[] = s("Depuis le justificatif {name}", [
				'name' => '<a href="'.\proof\ProofUi::url($eDocument['proof']).'">'.encode(\proof\ProofUi::getName($eDocument['proof'])).'</a>',
			]);
		}

		if($eDocument['status'] === Document::READING) {

			if($photos) {
				$context[] = p("{value} photo", "{value} photos", $eDocument['photos']);
			}

		} else if($deposit) {

			if($eDocument['photos'] > 0) {
				$files = p("{value} photo", "{value} photos", $eDocument['photos']);
			} else if($eDocument['cFile']->first()['type'] === File::XLS) {
				$files = s("1 fichier Excel");
			} else {
				$files = s("1 PDF");
			}

			$context[] = '<a href="'.self::route('/external/document:files', $eDocument).'">'.$files.'</a>';

		}

		return \main\DesignUi::getPageHeader(
			title: self::getName($eDocument).\structure\FeatureUi::getBetaStampMenu(\structure\Structure::getConnected(), 'betaSalesImport'),
			context: implode(' · ', $context),
			state: $state,
			back: self::getBack($eDocument)
		);

	}

	/**
	 * Le retour mène là où le document se trouve, quel que soit le chemin qui y a conduit : la page des ventes à importer
	 * tant qu'il attend, sa vente une fois importé, et les ventes quand cette vente a été supprimée depuis.
	 */
	protected static function getBack(Document $eDocument): string {

		$eStructure = \structure\Structure::getConnected();

		if(in_array($eDocument['status'], DocumentLib::WAITING, TRUE)) {
			return self::urlWaiting($eStructure);
		}

		if($eDocument['status'] === Document::IMPORTED and $eDocument['sale']->notEmpty()) {
			return \selling\SaleUi::url($eDocument['sale']);
		}

		return \structure\StructureUi::urlSelling($eStructure, 'sale');

	}

	public function getState(Document $eDocument): string {

		if($eDocument['status'] === Document::IMPORTED) {
			return '<span class="badge badge-success">'.match($eDocument['type']) {
				Document::INVOICE, Document::ORDER => s("Importée"),
				Document::BALANCE, Document::RECEIPT, Document::OTHER => s("Importé"),
			}.'</span>';
		}

		if($eDocument['status'] === Document::READING) {
			return '<span class="badge badge-outline">'.s("En lecture").'</span>';
		}

		if($eDocument['status'] === Document::UNREADABLE) {
			return '<span class="badge badge-danger">'.s("Illisible").'</span>';
		}

		// La lecture n'a pas abouti du côté du modèle, pas du fichier : l'état ne l'accuse pas (CL-33)
		if($eDocument['status'] === Document::FAILED) {
			return '<span class="badge badge-outline">'.s("Lecture interrompue").'</span>';
		}

		if($eDocument['status'] === Document::REFUSED) {
			return '<span class="badge badge-danger">'.self::p('refusal')->values[$eDocument['refusal']].'</span>';
		}

		$invoice = ($eDocument['type'] === Document::INVOICE);

		if($eDocument['control']['unread']) {
			return '<span class="badge badge-danger">'.($invoice ? s("Total non lu") : s("Incomplet")).'</span>';
		}

		if($eDocument['eDocumentDuplicate']->notEmpty() and $eDocument['eDocumentDuplicate']['probable'] === FALSE) {
			return '<span class="badge badge-danger">'.($invoice ? s("Déjà importée") : s("Déjà importé")).'</span>';
		}

		if($eDocument['control']['reportImported']->notEmpty() or $eDocument['control']['reportCovered']) {
			return '<span class="badge badge-danger">'.s("Déjà importé").'</span>';
		}

		// Une feuille redéposée dont chaque adhérent a déjà sa vente est un doublon, comme la même feuille importée en une vente
		if($this->isSheetImported($eDocument)) {
			return '<span class="badge badge-danger">'.s("Déjà importé").'</span>';
		}

		if($this->getWaiting($eDocument) !== NULL) {
			return '<span class="badge badge-info">'.s("À paramétrer").'</span>';
		}

		return '<span class="badge badge-info">'.s("À importer").'</span>';

	}

	/**
	 * Le lien de la liste des ventes vers la page des ventes à importer (planche 7bis, piste A), à la façon de celui
	 * des paiements à rapprocher (`PreaccountingUi::getLinkToReconciliate()`). Rien quand aucun document n'attend.
	 */
	public function getLinkToWaiting(\structure\Structure $eStructure, int $nDocument): string {

		if($nDocument === 0) {
			return '';
		}

		return \main\DesignUi::getActionBar(
			'<a href="'.self::urlWaiting($eStructure).'" class="btn btn-secondary">'.\Asset::icon('fire').' '.p("{value} vente à importer", "{value} ventes à importer", $nDocument).'</a>',
			class: 'mb-1'
		);

	}

	/**
	 * La tête de la page des ventes à importer, le cachet au bout du titre et le dépôt en geste. La page verrouillée
	 * d'une structure sans l'offre garde le titre seul.
	 */
	public function getWaitingHeader(\structure\Structure $eStructure, \Collection $cDocument, ?string $depositedFrom, bool $locked): string {

		$create = ($locked === FALSE and new Document()->assertCreate()) ?
			'<a href="'.self::route('/external/document:create').'" class="btn btn-primary">'.\main\DesignUi::getGestureLabel('file-earmark-plus', s("Importer")).'</a>' :
			'';

		return \main\DesignUi::getPageHeader(
			title: s("Ventes à importer").' '.\structure\FeatureUi::getBetaStamp(),
			context: $this->getWaitingContext($cDocument, $depositedFrom),
			back: \structure\StructureUi::urlSellingSales($eStructure),
			create: $create
		);

	}

	// Le compte de la tête, que l'abandon d'une ligne remplace seul
	public function getWaitingContext(\Collection $cDocument, ?string $depositedFrom): string {

		if($cDocument->empty()) {
			return '';
		}

		return '<span id="external-waiting-context">'.p("{value} document déposé le {date}", "{value} documents déposés depuis le {date}", $cDocument->count(), [
			'date' => \util\DateUi::numeric($depositedFrom, \util\DateUi::DATE)
		]).'</span>';

	}

	/**
	 * Les documents qui attendent leur import (planche 7bis, piste A) : une ligne par document, du plus récent dépôt
	 * au plus ancien (R-51b), ce qui reste à faire à côté de son état. Le nom du document mène à la fiche, y compris
	 * pendant la lecture, et une ligne en lecture se remplace d'elle-même quand la lecture finit.
	 */
	public function getWaitingTable(\Collection $cDocument): string {

		if($cDocument->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune vente à importer"));
		}

		$watch = $cDocument->contains(fn($eDocument) => $eDocument['status'] === Document::READING) ?
			' onrender="ExternalRead.watchWaiting(this, \''.self::route('/external/document:checkWaiting').'\')"' :
			'';

		$h = '<div class="util-table util-table-even util-table-hover util-table-middle util-table-stack util-list-cards external-waiting"'.$watch.'>';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Déposé le").'&nbsp;'.\Asset::icon('sort-alpha-down-alt').'</div>';
				$h .= '<div>'.s("Document").'</div>';
				$h .= '<div>'.s("Client").'</div>';
				$h .= '<div class="text-end util-table-veil">'.s("Montant").'</div>';
				$h .= '<div class="external-waiting-state">'.s("État").'</div>';
				$h .= '<div></div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cDocument as $eDocument) {
				$h .= $this->getWaitingRow($eDocument);
			}

		$h .= '</div>';

		return $h;

	}

	public function getWaitingRow(Document $eDocument): string {

		$deposited = s("{date} à {time}", [
			'date' => \util\DateUi::numeric($eDocument['createdAt'], \util\DateUi::DATE),
			'time' => \util\DateUi::numeric($eDocument['createdAt'], \util\DateUi::TIME_HOUR_MINUTE)
		]);

		$reading = ($eDocument['status'] === Document::READING) ? ' data-reading="'.$eDocument['id'].'"' : '';

		// Le client n'est relu que sur un document lu, le seul qui le montre
		$customer = ($eDocument['status'] === Document::READ and $eDocument['customer']->notEmpty()) ? encode($eDocument['customer']->getName()) : '';

		$h = '<div id="external-waiting-'.$eDocument['id'].'" class="util-table-row util-table-row-open"'.$reading.'>';
			$h .= '<div class="external-waiting-deposited">'.$deposited.'</div>';
			$h .= '<div class="external-waiting-document">'.\Asset::icon($this->getWaitingIcon($eDocument)).'<a href="'.self::url($eDocument).'">'.$this->getWaitingName($eDocument).'</a></div>';
			$h .= '<div'.($customer === '' ? '' : ' data-label="'.s("Client").'"').'>'.$customer.'</div>';
			$h .= '<div class="text-end util-table-veil external-waiting-amount">'.($eDocument['amountIncludingVat'] === NULL ? '' : \util\TextUi::money($eDocument['amountIncludingVat'])).'</div>';
			$h .= '<div class="external-waiting-state util-table-stack-action">';
				$h .= $this->getState($eDocument);
				$h .= '<a href="'.self::url($eDocument).'" class="hide-md-up">'.\Asset::icon('chevron-right').'</a>'; // Sans jumeau : au bureau, le nom ouvre la fiche ; au téléphone, ce lien couvre la carte (util-table-row-open), le CSS ne sait pas le poser
			$h .= '</div>';
			$h .= '<div class="external-waiting-todo">'.$this->getWaitingTodo($eDocument).'</div>';
			$h .= '<div class="hide-sm-down">'.$this->getWaitingAbandon($eDocument).'</div>';
		$h .= '</div>';

		return $h;

	}

	// La date du dépôt a sa colonne : un document que la lecture n'a pas nommé ne la répète pas
	protected function getWaitingName(Document $eDocument): string {
		return self::isNamedByDeposit($eDocument) ? s("Document déposé") : self::getName($eDocument);
	}

	/**
	 * L'abandon depuis la page, la même action que le bouton de la fiche (`getAbandon()`) et sa confirmation, qui dit le
	 * document comme la ligne le nomme. `origin` y demande le retrait de la ligne au lieu du retour aux ventes.
	 */
	protected function getWaitingAbandon(Document $eDocument): string {

		$confirm = match(self::getTypeNamed($eDocument)) {
			Document::INVOICE => s("La facture sera abandonnée et ne pourra plus être importée. Continuer ?"),
			Document::BALANCE, Document::RECEIPT => s("Le ticket sera abandonné et ne pourra plus être importé. Continuer ?"),
			Document::ORDER => s("La commande sera abandonnée et ne pourra plus être importée. Continuer ?"),
			Document::OTHER => s("Le document sera abandonné et ne pourra plus être importé. Continuer ?"),
		};

		return '<a data-ajax="'.self::route('/external/document:doAbandon').'" post-id="'.$eDocument['id'].'" post-origin="waiting" class="btn btn-only-icon btn-outline-primary" data-confirm="'.$confirm.'">'.\Asset::icon('trash').'</a>';

	}

	// Un document que la lecture n'a pas encore nommé n'a pas de type à montrer
	protected function getWaitingIcon(Document $eDocument): string {

		if(self::isNamedByDeposit($eDocument)) {
			return 'file-earmark';
		}

		return match($eDocument['type']) {
			Document::BALANCE, Document::RECEIPT => 'receipt-cutoff',
			Document::INVOICE => 'receipt',
			Document::ORDER => 'cart',
			Document::OTHER => 'file-earmark-text',
		};

	}

	/**
	 * Ce qui reste à faire, dans l'ordre où la fiche le demande : un document lu dit ce qui retient son import
	 * (`getWaiting()`), un document refusé ou illisible ce qu'il faut déposer à sa place. Vide quand l'import
	 * n'attend plus que son bouton.
	 */
	protected function getWaitingTodo(Document $eDocument): string {

		return match($eDocument['status']) {
			Document::READING => \Asset::icon('hourglass', ['class' => 'util-animate-turn']).' '.s("En attente de lecture"),
			Document::UNREADABLE => s("Déposez de nouveau le document"),
			Document::FAILED => s("Redéposez le document plus tard"),
			Document::REFUSED => match($eDocument['refusal']) {
				Document::SEVERAL => s("Déposez chaque vente séparément"),
				Document::PHOTO_INVOICE => s("Déposez le PDF de la facture"),
				Document::DRAFT, Document::SPECIMEN => s("Déposez la facture définitive"),
				Document::DEPOSIT => s("Déposez la facture finale"),
				Document::NOT_CLOSED => s("Déposez le rapport de clôture"),
				Document::SHEET => s("Déposez la photo ou le PDF de la vente"),
				Document::SHEETS => s("Déposez la feuille d'une seule date"),
				Document::SHEET_GAP => s("Déposez la feuille sans la retoucher"),
				Document::PURCHASE, Document::QUOTE, Document::CREDIT_NOTE => s("Abandonnez le document, il ne s'importe pas"),
			},
			Document::READ => $this->getWaitingRead($eDocument),
		};

	}

	protected function getWaitingRead(Document $eDocument): string {

		if($eDocument['control']['unread']) {
			return s("Déposez de nouveau le document avec son total");
		}

		if(
			($eDocument['eDocumentDuplicate']->notEmpty() and $eDocument['eDocumentDuplicate']['probable'] === FALSE) or
			$eDocument['control']['reportImported']->notEmpty() or
			$eDocument['control']['reportCovered']
		) {
			return s("Abandonnez le document, sa vente est déjà importée");
		}

		return $this->getWaiting($eDocument) ?? $this->getWaitingLegal($eDocument) ?? '';

	}

	/**
	 * Le badge d'une vente importée dans la liste des ventes (R-51, planche 4, p4) : il dit d'où vient la
	 * vente. Une vente importée avant le lot 3 n'a pas de document et prend le badge générique, avec
	 * l'icône du ticket de balance, seul document importable alors.
	 */
	public static function getSaleBadge(Document $eDocument): string {

		if($eDocument->empty()) {
			$icon = 'receipt-cutoff';
		} else {
			$icon = match($eDocument['type']) {
				Document::INVOICE => 'receipt',
				Document::BALANCE, Document::RECEIPT => 'receipt-cutoff',
				Document::ORDER => 'clipboard-check',
				Document::OTHER => 'file-earmark-text',
			};
		}

		return '<span class="badge badge-info">'.\Asset::icon($icon).' '.self::getSaleLabel($eDocument).'</span>';

	}

	// Le libellé du badge, repris par la ligne de la présentation de la vente
	public static function getSaleLabel(Document $eDocument): string {

		if($eDocument->empty()) {
			return s("Vente importée");
		}

		return match($eDocument['type']) {
			Document::BALANCE => s("Ticket de balance"),
			Document::INVOICE => s("Facture importée"),
			Document::RECEIPT => s("Ticket importé"),
			Document::ORDER => s("Commande"),
			Document::OTHER => s("Document importé"),
		};

	}

	/**
	 * L'adresse de l'original d'une vente importée d'une facture (R-56), servie par les ventes et gardée
	 * par le seul droit de lire la vente : l'original se garde dix ans, même si l'import se ferme.
	 */
	/**
	 * Les ventes des tickets de caisse que la vente d'un rapport Z a retirées à son import (R-31), sur la
	 * vente du rapport : la différence entre le rapport imprimé et la vente s'y lit.
	 */
	public static function getSaleDeducted(\Collection $cDocumentDeducted): string {

		$sales = [];

		foreach($cDocumentDeducted as $eDocumentDeducted) {

			$amount = \util\TextUi::money($eDocumentDeducted['amountIncludingVat']);

			$sales[] = $eDocumentDeducted['sale']->empty() ?
				s("{amount}, vente supprimée", ['amount' => $amount]) :
				s("{sale} de {amount}", [
					'sale' => '<a href="'.\selling\SaleUi::url($eDocumentDeducted['sale']).'">'.s("Vente n°{value}", $eDocumentDeducted['sale']['document']).'</a>',
					'amount' => $amount,
				]);

		}

		// Une vente par div : son lien y est pris dans une phrase, qu'util-presentation souligne (component.css)
		return implode('', array_map(fn(string $sale) => '<div>'.$sale.'</div>', $sales));

	}

	public static function urlOriginal(Document $eDocument): string {

		$eDocument->expects(['sale']);

		return '/vente/'.$eDocument['sale']['id'].'/facture-origine';

	}

	/**
	 * Le document d'une vente importée, dans sa présentation (R-31, I1, planche 4, x1). Une facture se
	 * nomme par son numéro, qui ouvre l'original quand il y en a un, avec en annotation sa date et le
	 * logiciel qui l'a émise. Un ticket se nomme par son numéro de rapport, puis en annotation la date, la
	 * balance et le nombre de ventes imprimé, chacun quand la lecture l'a trouvé. Un ticket sans numéro
	 * de rapport a été importé après la confirmation d'un doublon probable (R-12) : il se nomme par sa
	 * date. Pas de lien vers un ticket, il ne se rouvre pas (R-04).
	 */
	public static function getIdentification(Document $eDocument): string {

		if($eDocument['type'] === Document::INVOICE) {
			return self::getInvoiceIdentification($eDocument);
		}

		$details = [];

		if($eDocument['report'] !== NULL) {
			$h = s("Rapport n°{value}", encode($eDocument['report']));
			if($eDocument['date'] !== NULL) {
				$details[] = s("Du {value}", \util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE));
			}
		} else {
			$h = self::getShortName($eDocument);
		}

		if($eDocument['scale'] !== NULL) {
			$details[] = s("balance&nbsp;{value}", encode($eDocument['scale']));
		}

		if($eDocument['tickets'] !== NULL) {
			$details[] = p("{value}&nbsp;vente", "{value}&nbsp;ventes", $eDocument['tickets']);
		}

		if($details !== []) {
			$h .= '<div class="util-annotation">'.ucfirst(implode(', ', $details)).'</div>';
		}

		return $h;

	}

	protected static function getInvoiceIdentification(Document $eDocument): string {

		$eDocument->expects(['eFileOriginal']);

		$label = ($eDocument['number'] === NULL) ? s("Facture d'origine") : s("N°{value}", encode($eDocument['number']));

		if($eDocument['eFileOriginal']->notEmpty()) {
			$h = '<a href="'.self::urlOriginal($eDocument).'" data-ajax-download>'.\Asset::icon('file-pdf').' '.$label.'</a>';
		} else {
			$h = $label;
		}

		$details = [];

		if($eDocument['documentDate'] !== NULL) {
			$details[] = s("Du {value}", \util\DateUi::numeric($eDocument['documentDate'], \util\DateUi::DATE));
		}

		if($eDocument['software'] !== NULL) {
			$details[] = encode($eDocument['software']);
		}

		if($details !== []) {
			$h .= '<div class="util-annotation">'.implode(', ', $details).'</div>';
		}

		return $h;

	}

	/**
	 * La fiche, un écran par état : le sablier et les fichiers déposés d'un document en lecture, dont la page
	 * se recharge seule à la fin de la lecture (`ExternalRead.watch()`), le refus d'un
	 * document illisible, dont la lecture n'a pas abouti, refusé à la lecture, au total non lu ou déjà importé, sinon l'écran de
	 * vérification (B), sous l'avertissement d'un doublon probable (r4). Sous un refus, les fichiers
	 * déposés en aperçu (R-51c) : c'est eux qu'on regarde pour comprendre ce qui n'a pas été lu.
	 */
	public function display(Document $eDocument): string {

		if($eDocument['status'] === Document::READING) {

			$h = \main\DesignUi::getBlockEmpty(
				\Asset::icon('hourglass', ['class' => 'util-animate-turn']).' '.p("Ouvretaferme lit actuellement votre fichier", "Ouvretaferme lit actuellement vos fichiers", $eDocument['cFile']->count()),
				s("Cette page s'actualisera dès la fin de la lecture."),
				attributes: ['onrender' => 'ExternalRead.watch(this, \''.self::route('/external/document:check', $eDocument).'\')']
			);

			$h .= $this->getFiles($eDocument);

			return $h;

		}

		if($eDocument['status'] === Document::IMPORTED) {
			return ($eDocument->offsetExists('cMember') and $eDocument['cMember']->notEmpty()) ?
				$this->getImportedSheet($eDocument) :
				$this->getImported($eDocument);
		}

		$block = $this->getBlock($eDocument);

		if($block === '') {
			return (($eDocument['sheetMode'] ?? NULL) === SheetMapping::MEMBER) ?
				$this->getVerifySheet($eDocument) :
				$this->getVerify($eDocument);
		}

		return $block.$this->getFiles($eDocument);

	}

	/**
	 * La consultation d'un document importé, sans aucun geste : la vente qu'il a faite, ses fichiers et les
	 * produits choisis. La vente d'un client professionnel se supprime après l'import, et le document
	 * reste importé : il le dit, sans lien ni total de vente.
	 */
	protected function getImported(Document $eDocument): string {

		$h = '<div class="util-block-info">';

			if($eDocument['sale']->empty()) {
				$h .= match($eDocument['type']) {
					Document::INVOICE => s("Cette facture a été importée, et sa vente a été supprimée depuis."),
					Document::BALANCE, Document::RECEIPT => s("Ce ticket a été importé, et sa vente a été supprimée depuis."),
					Document::ORDER => s("Cette commande a été importée, et sa vente a été supprimée depuis."),
					Document::OTHER => s("Ce document a été importé, et sa vente a été supprimée depuis."),
				};
			} else {
				$sale = '<a href="'.\selling\SaleUi::url($eDocument['sale']).'">'.s("vente n°{value}", $eDocument['sale']['document']).'</a>';
				$h .= match($eDocument['type']) {
					Document::INVOICE => s("Cette facture a été importée sous la {value}.", $sale),
					Document::BALANCE, Document::RECEIPT => s("Ce ticket a été importé sous la {value}.", $sale),
					Document::ORDER => s("Cette commande a été importée sous la {value}.", $sale),
					Document::OTHER => s("Ce document a été importé sous la {value}.", $sale),
				};
			}

		$h .= '</div>';

		if($eDocument['cDocumentDeducted']->notEmpty()) {
			$h .= $this->getDeducted($eDocument['cDocumentDeducted'], $eDocument['amountIncludingVat'], $eDocument['sale']->empty() ? NULL : $eDocument['sale']['priceIncludingVat']);
		}

		$h .= $this->getFiles($eDocument);
		$h .= new LineUi()->getImported($eDocument);

		return $h;

	}

	// Le bloc d'un document qui ne se vérifie pas, vide pour un document à vérifier
	protected function getBlock(Document $eDocument): string {

		if($eDocument['status'] === Document::UNREADABLE) {
			return $this->getRefused(
				s("Le document n'a pas pu être lu"),
				s("Il ne ressemble ni à une facture ni à un ticket lisible. Déposez le PDF de la facture, ou reprenez les photos du ticket à plat et bien éclairées."),
				$this->getRedeposit($eDocument)
			);
		}

		// Rien n'est reproché au document : un bloc d'information, pas celui d'un refus
		if($eDocument['status'] === Document::FAILED) {
			return $this->getRefused(
				s("La lecture n'a pas abouti"),
				s("Redéposez le document plus tard."),
				$this->getRedeposit($eDocument),
				'util-block-info'
			);
		}

		if($eDocument['status'] === Document::REFUSED) {
			return $this->getRefusal($eDocument);
		}

		if($eDocument['control']['unread']) {
			return $this->getUnread($eDocument);
		}

		$eDocumentDuplicate = $eDocument['eDocumentDuplicate'];

		if($eDocumentDuplicate->notEmpty() and $eDocumentDuplicate['probable'] === FALSE) {
			return $this->getDuplicate($eDocument);
		}

		if($eDocument['control']['reportImported']->notEmpty()) {
			return $this->getReportImported($eDocument);
		}

		if($eDocument['control']['reportCovered']) {
			return $this->getReportCovered($eDocument);
		}

		return '';

	}

	/**
	 * Le refus posé à la lecture (CL-69 à CL-83, R-42b), un texte par cause. La facture d'achat se dit
	 * de deux façons : reconnue par la lecture (r1), ou déclarée par l'utilisateur sur la carte de
	 * l'émetteur (r1b), qui laisse `sellerConfirmed` à FALSE.
	 */
	protected function getRefusal(Document $eDocument): string {

		$type = self::getTypeNamed($eDocument);

		$abandon = $this->getAbandon($eDocument, $type);

		[$title, $text, $buttons] = match($eDocument['refusal']) {

			Document::PURCHASE => ($eDocument['sellerConfirmed'] === FALSE) ?
				[
					s("Cette facture n'a pas été émise par votre structure"),
					s("Vous avez indiqué que cette facture n'est pas une de vos ventes. Seules les factures de vente s'importent ici."),
					$abandon
				] :
				[
					s("Cette facture est une facture d'achat"),
					($eDocument['seller'] === NULL or $eDocument['seller']['name'] === NULL) ?
						s("Elle est adressée à votre structure. Seules les factures de vente s'importent ici.") :
						s("Elle est émise par {value} à votre structure. Seules les factures de vente s'importent ici.", encode($eDocument['seller']['name'])),
					$abandon
				],

			Document::PHOTO_INVOICE => [
				s("Une facture s'importe en PDF"),
				s("Ces photos montrent une facture. Déposez le PDF émis par votre logiciel de facturation, c'est lui qui est conservé avec la vente."),
				'<a href="'.self::route('/external/document:create', arguments: ['replace' => $eDocument['id']]).'" class="btn btn-primary">'.\Asset::icon('cloud-upload').' '.s("Déposer le PDF").'</a>'.$abandon
			],

			Document::DRAFT => [
				s("Cette facture est provisoire"),
				($eDocument['number'] === NULL) ?
					s("Elle se dit provisoire. Déposez la facture définitive, une fois émise par votre logiciel de facturation.") :
					s("Le numéro {value} la dit provisoire. Déposez la facture définitive, une fois émise par votre logiciel de facturation.", encode($eDocument['number'])),
				$abandon
			],

			Document::SPECIMEN => [
				s("Cette facture est un spécimen"),
				s("Elle porte la mention « Spécimen » et n'est donc pas une facture émise. Déposez la facture définitive."),
				$abandon
			],

			Document::QUOTE => [
				s("Ce document est un devis"),
				s("Seule une facture ou un ticket s'importe comme une vente. Déposez la facture, une fois émise."),
				$abandon
			],

			Document::SEVERAL => match($type) {
				Document::BALANCE => [
					s("Ce document porte plusieurs rapports de balance"),
					s("Une vente s'importe depuis un seul rapport. Déposez chaque rapport séparément."),
					$this->getRereadAsSingle($eDocument, $type).$abandon
				],
				Document::RECEIPT => [
					s("Ce document porte plusieurs tickets de caisse"),
					s("Une vente s'importe depuis un seul ticket. Déposez chaque ticket séparément."),
					$this->getRereadAsSingle($eDocument, $type).$abandon
				],
				Document::ORDER => [
					s("Ce document porte plusieurs commandes"),
					s("Une vente s'importe depuis une seule commande. Déposez chaque commande séparément."),
					$this->getRereadAsSingle($eDocument, $type).$abandon
				],
				Document::OTHER => [
					s("Ce document porte plusieurs ventes"),
					s("Une vente s'importe depuis un seul document. Déposez chaque vente séparément."),
					$this->getRereadAsSingle($eDocument, $type).$abandon
				],
				Document::INVOICE => [
					s("Ce document porte plusieurs factures"),
					s("Une vente s'importe depuis un seul document. Déposez chaque facture séparément."),
					$this->getRereadAsSingle($eDocument, $type).$abandon
				]
			},

			Document::CREDIT_NOTE => [
				s("Ce document est un avoir"),
				s("Un avoir émis par un autre logiciel ne s'importe pas. Pour corriger une vente importée, créez un avoir depuis la vente."),
				$abandon
			],

			Document::DEPOSIT => [
				s("Cette facture est une facture d'acompte"),
				s("Une vente importée est livrée. Déposez la facture finale, une fois émise."),
				$abandon
			],

			Document::NOT_CLOSED => [
				s("Ce ticket n'est pas définitif"),
				s("Déposez le rapport imprimé à la clôture de la session de vente."),
				'<a href="'.self::route('/external/document:create', arguments: ['replace' => $eDocument['id'], 'retake' => 1]).'" class="btn btn-primary">'.\Asset::icon('camera').' '.s("Déposer le rapport de clôture").'</a>'.$abandon
			],

			Document::SHEET => [
				s("Ce fichier Excel n'est pas une feuille de distribution AmapJ"),
				s("Pour une autre vente, déposez sa photo ou son PDF."),
				'<a href="'.self::route('/external/document:create', arguments: ['replace' => $eDocument['id']]).'" class="btn btn-primary">'.\Asset::icon('cloud-upload').' '.s("Déposer la photo ou le PDF").'</a>'.$abandon
			],

			Document::SHEET_GAP => [
				s("Les totaux de cette feuille ne tombent pas juste"),
				s("Téléchargez-la de nouveau dans AmapJ, sans la retoucher, puis déposez-la."),
				'<a href="'.self::route('/external/document:create', arguments: ['replace' => $eDocument['id']]).'" class="btn btn-primary">'.\Asset::icon('cloud-upload').' '.s("Déposer la feuille").'</a>'.$abandon
			],

			Document::SHEETS => [
				s("Ce classeur contient plusieurs dates de distribution"),
				s("Téléchargez dans AmapJ la feuille d'une seule date, puis déposez-la."),
				'<a href="'.self::route('/external/document:create', arguments: ['replace' => $eDocument['id']]).'" class="btn btn-primary">'.\Asset::icon('cloud-upload').' '.s("Déposer la feuille").'</a>'.$abandon
			],

		};

		return $this->getRefused($title, $text, $buttons);

	}

	/**
	 * Le total non lu (R-08b, R-44) : un ticket se redépose avec la photo du bas, une facture en PDF
	 * émis par son logiciel. Rien ne se complète à la main, un total recopié ne contrôlerait plus rien.
	 */
	protected function getUnread(Document $eDocument): string {

		$lines = $eDocument['cLine']->count();

		if($eDocument['type'] === Document::INVOICE) {

			if($eDocument['amountIncludingVat'] === NULL) {
				$title = s("Le total de la facture n'a pas été lu");
				$text = s("Sans son total, la facture ne peut pas être contrôlée.");
			} else {
				$title = s("La TVA totale de la facture n'a pas été lue");
				$text = s("Sans sa TVA totale, la facture ne peut pas être contrôlée.");
			}

			$text .= ' '.s("Déposez le PDF émis par votre logiciel de facturation, et non une copie ou une impression numérisée.");

		} else {

			if($eDocument['amountIncludingVat'] === NULL) {
				$title = s("Le total du ticket n'a pas été lu");
				$text = p("Le total est nécessaire pour vérifier la ligne lue.", "Le total est nécessaire pour vérifier les {value} lignes lues.", $lines);
			} else {
				$title = s("La TVA totale du ticket n'a pas été lue");
				$text = p("La TVA totale est nécessaire pour vérifier la ligne lue.", "La TVA totale est nécessaire pour vérifier les {value} lignes lues.", $lines);
			}

			$text .= ' '.s("Déposez le ticket de nouveau en ajoutant une photo du bas du ticket, là où le total est imprimé.");

		}

		return $this->getRefused($title, $text, $this->getRedeposit($eDocument));

	}

	// Le document déjà importé, reconnu par son numéro (R-12, R-50)
	protected function getDuplicate(Document $eDocument): string {

		$eSale = $eDocument['eDocumentDuplicate']['sale'];

		$sale = [
			'number' => $eSale['document'],
			'customer' => encode($eSale['customer']->getName()),
			'date' => \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE),
			'imported' => \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::DATE)
		];

		[$title, $text] = match($eDocument['type']) {

			Document::INVOICE => [
				s("Cette facture est déjà importée"),
				s("La facture n°{invoice} est dans la vente n°{number} à {customer} du {date}, importée le {imported}.", ['invoice' => encode($eDocument['number'])] + $sale)
			],

			Document::BALANCE => [
				s("Ce ticket est déjà importé"),
				s("Le rapport {report} de la balance {scale} est dans la vente n°{number} à {customer} du {date}, importée le {imported}.", ['report' => encode($eDocument['report']), 'scale' => encode($eDocument['scale'])] + $sale)
			],

			Document::RECEIPT => [
				s("Ce ticket est déjà importé"),
				s("Le ticket n°{ticket} est dans la vente n°{number} à {customer} du {date}, importée le {imported}.", ['ticket' => encode($eDocument['number'])] + $sale)
			],

			Document::ORDER => [
				s("Cette commande est déjà importée"),
				s("La commande livrée le {date} est dans la vente n°{number} à {customer}, importée le {imported}.", $sale)
			],

			Document::OTHER => [
				s("Ce document est déjà importé"),
				s("La vente livrée le {date} est dans la vente n°{number} à {customer}, importée le {imported}.", $sale)
			],

		};

		$buttons = '<a href="'.\selling\SaleUi::url($eSale).'" class="btn btn-primary">'.s("Voir la vente").'</a>';
		$buttons .= $this->getAbandon($eDocument, $eDocument['type']);

		return $this->getRefused($title, $text, $buttons);

	}

	// Le ticket de caisse que compte déjà le rapport Z importé de sa période (règle 2)
	protected function getReportImported(Document $eDocument): string {

		$eDocumentReport = $eDocument['control']['reportImported'];
		$eSale = $eDocumentReport['sale'];

		$text = s("Cette vente est déjà comptée dans le rapport Z n°{report}, importé le {imported} dans la vente n°{number}.", [
			'report' => encode($eDocumentReport['report']),
			'imported' => \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::DATE),
			'number' => $eSale['document'],
		]);

		$buttons = '<a href="'.\selling\SaleUi::url($eSale).'" class="btn btn-primary">'.s("Voir la vente").'</a>';
		$buttons .= $this->getAbandon($eDocument, $eDocument['type']);

		return $this->getRefused(s("Ce ticket est déjà compté"), $text, $buttons);

	}

	// Le rapport Z que les tickets déjà importés de sa période couvrent en entier (CL-98)
	protected function getReportCovered(Document $eDocument): string {

		$deduction = $eDocument['control']['deduction'];

		$h = '<div class="util-block-danger">';
			$h .= '<h4>'.s("Ce rapport est déjà importé en tickets").'</h4>';
			$h .= '<p>'.s("Les tickets déjà importés de sa période couvrent tout le rapport, il ne reste aucune vente à créer.").'</p>';
			$h .= '<div class="flex-buttons">'.$this->getAbandon($eDocument, $eDocument['type']).'</div>';
		$h .= '</div>';

		$h .= $this->getDeducted($deduction['cDocument'], $eDocument['amountIncludingVat'], $deduction['amountIncludingVat']);

		return $h;

	}

	/**
	 * Les tickets de caisse déjà importés qu'un rapport Z retire de sa vente (règle 1), du total imprimé
	 * au total de la vente : sur la fiche du rapport avant l'import, et sur sa consultation une fois
	 * importé (R-31). Un ticket dont la vente a été supprimée depuis l'import du rapport reste dans la
	 * liste, sans lien (CL-102), et un rapport dont la vente a été supprimée n'a plus de total de vente.
	 */
	protected function getDeducted(\Collection $cDocumentDeducted, float $amountReport, ?float $amountSale): string {

		$h = \main\DesignUi::getTitle('h3', s("Déjà importé").' '.\main\DesignUi::getCounter($cDocumentDeducted->count()), class: 'mt-2');

		$h .= '<div class="stick-xs">';
			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Ticket").'</th>';
						$h .= '<th>'.s("Date").'</th>';
						$h .= '<th>'.s("Vente").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					foreach($cDocumentDeducted as $eDocumentDeducted) {
						$h .= '<tr>';
							$h .= '<td>'.(($eDocumentDeducted['number'] === NULL) ? '<span class="util-empty">'.s("Sans numéro").'</span>' : encode($eDocumentDeducted['number'])).'</td>';
							$h .= '<td>'.\util\DateUi::numeric($eDocumentDeducted['documentDate'], \util\DateUi::DATE).'</td>';
							$h .= '<td>';
								if($eDocumentDeducted['sale']->empty()) {
									$h .= '<span class="util-empty">'.s("Supprimée").'</span>';
								} else {
									$h .= '<a href="'.\selling\SaleUi::url($eDocumentDeducted['sale']).'">'.s("Vente n°{value}", $eDocumentDeducted['sale']['document']).'</a>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($eDocumentDeducted['amountIncludingVat']).'</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';
				$h .= '<tfoot>';
					$h .= '<tr>';
						$h .= '<td colspan="3">'.s("Total du rapport").'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($amountReport).'</td>';
					$h .= '</tr>';
					if($amountSale !== NULL) {
						$h .= '<tr class="tr-bold">';
							$h .= '<td colspan="3">'.s("Total de la vente").'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($amountSale).'</td>';
						$h .= '</tr>';
					}
				$h .= '</tfoot>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	// Les articles des tickets déjà importés qui ne se retirent pas du rapport Z : une lecture est fausse, d'un côté ou de l'autre
	protected function getDeductionBlocked(Document $eDocument): string {

		$h = '<div class="util-block-danger">';
			$h .= '<h4>'.s("Un ticket déjà importé ne se retire pas du rapport").'</h4>';
			$h .= '<ul>';
				foreach($eDocument['control']['deduction']['blocked'] as ['eDocument' => $eDocumentReceipt, 'eLine' => $eLine]) {
					$h .= '<li>'.s("L'article {article} du ticket {ticket}, pour {amount}, ne trouve dans le rapport aucune ligne au même numéro et dans la même unité qui le contienne, ni de « Divers » à son taux.", [
						'article' => ($eLine['number'] === NULL) ? encode($eLine['label']) : s("n°{value}", encode($eLine['number'])),
						'ticket' => ($eDocumentReceipt['number'] === NULL) ? s("du {value}", \util\DateUi::numeric($eDocumentReceipt['documentDate'], \util\DateUi::DATE)) : s("n°{value}", encode($eDocumentReceipt['number'])),
						'amount' => \util\TextUi::money($eLine['amountIncludingVat']),
					]).'</li>';
				}
			$h .= '</ul>';
			$h .= '<p>'.s("Vérifiez la lecture du ticket et celle du rapport.").'</p>';
		$h .= '</div>';

		return $h;

	}

	protected function getRefused(string $title, string $text, string $buttons, string $block = 'util-block-danger'): string {

		$h = '<div class="'.$block.'">';
			$h .= '<h4>'.$title.'</h4>';
			$h .= '<p>'.$text.'</p>';
			$h .= '<div class="flex-buttons">'.$buttons.'</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getRedeposit(Document $eDocument): string {

		$h = '<a href="'.self::route('/external/document:create', arguments: ['replace' => $eDocument['id']]).'" class="btn btn-primary">'.\Asset::icon('cloud-upload').' '.s("Déposer de nouveau").'</a>';
		$h .= $this->getAbandon($eDocument, self::getTypeNamed($eDocument));

		return $h;

	}

	/**
	 * Où en est la saisie des règlements : la somme saisie face au total du document, ce qui reste ou ce
	 * qui dépasse, et la barre qui se remplit, posés au rendu puis à chaque frappe par
	 * `ExternalPayment.recalculate()`.
	 */
	protected function getPaymentsTotal(Document $eDocument): string {

		$amount = $eDocument['control']['deduction']['amountIncludingVat'];

		$h = '<div class="external-payment-total" data-external-payment-total="'.$amount.'" data-rest="'.s("Reste {value} €", '@value').'" data-over="'.s("{value} € de trop", '@value').'" data-done="'.s("Le total est atteint").'" onrender="ExternalPayment.recalculate(this.closest(\'form\'))">';
			$h .= \main\DesignUi::getActionBar(
				'<span>'.s("Renseigné {sum} € sur {total}", [
					'sum' => '<b data-external-payment-sum>'.\util\TextUi::number($eDocument['paymentsSum'], 2).'</b>',
					'total' => '<b>'.\util\TextUi::money($amount).'</b>'
				]).'</span>',
				'<span class="color-muted" data-external-payment-rest></span>'
			);
			$h .= \main\DesignUi::getProgress([[0, 'success', ['data-external-payment-bar']]]);
		$h .= '</div>';

		return $h;

	}

	// Le modèle a pu compter plusieurs ventes là où il n'y en a qu'une : le document se relit comme une seule vente
	protected function getRereadAsSingle(Document $eDocument, string $type): string {

		$label = match($type) {
			Document::BALANCE => s("C'est un seul rapport"),
			Document::RECEIPT => s("C'est un seul ticket"),
			Document::ORDER => s("C'est une seule commande"),
			Document::INVOICE => s("C'est une seule facture"),
			Document::OTHER => s("C'est une seule vente"),
		};

		return '<a data-ajax="'.self::route('/external/document:doRereadAsSingle').'" post-id="'.$eDocument['id'].'" class="btn btn-primary">'.$label.'</a>';

	}

	protected function getAbandon(Document $eDocument, string $type): string {

		[$confirm, $label] = match($type) {
			Document::INVOICE => [s("La facture sera abandonnée et ne pourra plus être importée. Continuer ?"), s("Abandonner la facture")],
			Document::BALANCE, Document::RECEIPT => [s("Le ticket sera abandonné et ne pourra plus être importé. Continuer ?"), s("Abandonner le ticket")],
			Document::ORDER => $eDocument->isSheet() ?
				[s("La feuille sera abandonnée et ne pourra plus être importée. Continuer ?"), s("Abandonner la feuille")] :
				[s("La commande sera abandonnée et ne pourra plus être importée. Continuer ?"), s("Abandonner la commande")],
			Document::OTHER => [s("Le document sera abandonné et ne pourra plus être importé. Continuer ?"), s("Abandonner le document")],
		};

		return '<a data-ajax="'.self::route('/external/document:doAbandon').'" post-id="'.$eDocument['id'].'" class="btn btn-outline-primary" data-confirm="'.$confirm.'">'.\Asset::icon('trash').' '.$label.'</a>';

	}

	/**
	 * L'écran de vérification (B), mis en page comme un justificatif ouvert pour une facture (PB) : le
	 * PDF dans la colonne de côté et le récapitulatif sous le règlement. Un ticket tient sur une colonne,
	 * son import dans la présentation. Les cartes passent avant tout le reste, et tant qu'une carte
	 * attend sa réponse, ni les lignes ni le règlement ne s'affichent : ils dépendent de l'émetteur et
	 * du client.
	 */
	protected function getVerify(Document $eDocument): string {

		$cards = $this->getCards($eDocument);

		$main = $this->getDuplicateWarning($eDocument);
		$main .= $this->getLegalMissing($eDocument);
		$main .= $cards;
		$main .= $this->getPresentation($eDocument);

		// Un retrait impossible ne laisse aucune vente dont donner le total : l'encadré nomme le ticket
		if($eDocument['control']['deduction']['blocked'] !== []) {
			$main .= $this->getDeductionBlocked($eDocument);
		} else if($eDocument['control']['deduction']['cDocument']->notEmpty()) {
			$main .= $this->getDeducted($eDocument['control']['deduction']['cDocument'], $eDocument['amountIncludingVat'], $eDocument['control']['deduction']['amountIncludingVat']);
		}

		$aside = self::hasPdfAside($eDocument);

		// Le PDF d'une facture ou d'un bon de commande a déjà son aperçu dans la colonne de côté
		if($aside === FALSE) {
			$main .= $this->getFiles($eDocument);
		}

		if(($eDocument['sheetMode'] ?? NULL) !== NULL) {
			$main .= $this->getSheetChoice($eDocument);
		}

		if($cards === '') {

			if($eDocument->isOrder()) {
				if($eDocument['control']['amountGap'] !== NULL) {
					$main .= $this->getGaps($eDocument);
				}
				$main .= new LineUi()->getTable($eDocument);
				$main .= new LineUi()->getSaleOrder($eDocument, $eDocument['eSaleOrder'], $eDocument['cLine']);

				$form = new \util\FormUi();

				$main .= $form->openAjax(self::route('/external/document:import'), ['id' => 'document-import', 'method' => 'get', 'data-ajax-class' => 'Ajax.Query']);
					$main .= $form->hidden('id', $eDocument);
					$main .= $form->hidden('deliveredAt', $eDocument['date']);
				$main .= $form->close();
			} else {
				$main .= $this->getGaps($eDocument);
				$main .= new LineUi()->getTable($eDocument);
				$main .= $this->getPayments($eDocument);
			}

		}

		if($this->hasSummary($eDocument)) {
			$main .= '<div class="mt-2" id="external-document-summary">'.$this->getSummary($eDocument).'</div>';
		}

		$main .= $this->getEnd($eDocument);

		if($aside) {
			$h = \main\DesignUi::getLayoutAside($main, $this->getPdf($eDocument), NULL);
		} else {
			$h = $main;
		}

		$h .= $this->getBar($eDocument);

		return $h;

	}

	/**
	 * L'identité légale que l'import demandera, dite dès l'ouverture plutôt qu'au dernier geste. Le
	 * formulaire s'ouvre en panneau au-dessus de la fiche, qu'il recharge à l'enregistrement.
	 */
	protected function getLegalMissing(Document $eDocument): string {

		if($eDocument['legalMissing'] === []) {
			return '';
		}

		$h = '<div class="util-block-todo mb-2">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("Renseignez {missing} de votre structure", ['missing' => \structure\StructureUi::getLegalMissingList($eDocument['legalMissing'])]).'</div>';
				$h .= '<div class="util-block-info-help">'.s("L'import de la vente en a besoin.").'</div>';
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.self::urlLegal().'" class="btn">'.s("Compléter mes informations").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	// Le formulaire de l'identité légale, en panneau au-dessus de la fiche
	protected static function urlLegal(): string {
		return '/structure/structure:updateLegal?id='.\structure\Structure::getConnected()['id'];
	}

	protected static function hasPdfAside(Document $eDocument): bool {

		return (
			$eDocument['type'] === Document::INVOICE or (
				$eDocument->isOrder() and
				$eDocument['cFile']->first()['type'] === File::PDF
			)
		);

	}

	// Au téléphone, la ligne « Facture » de la présentation remplace l'aperçu (`getPresentation()`)
	protected function getPdf(Document $eDocument): string {

		$eFile = $eDocument['cFile']->first();

		$h = '<div class="hide-md-down">';
			$h .= '<div class="util-preview util-preview-pdf">';
				$h .= '<iframe src="'.self::route('/external/file:content', $eFile).'"></iframe>';
			$h .= '</div>';
			$h .= '<p class="mt-1">'.$this->getPdfLink($eDocument).'</p>';
		$h .= '</div>';

		return $h;

	}

	protected function getPdfLink(Document $eDocument): string {

		$label = ($eDocument['number'] === NULL) ? s("PDF") : s("N°{value}", encode($eDocument['number']));

		return '<a href="'.self::route('/external/file:content', $eDocument['cFile']->first()).'" target="_blank">'.\Asset::icon('file-pdf').' '.$label.'</a>';

	}

	/**
	 * Les cartes de ce qui reste à dire avant les lignes, dans l'ordre où l'utilisateur y répond :
	 * l'émetteur d'une facture (CL-83), puis le client (R-47, R-48), proposé, imprimé mais inconnu, ou
	 * à choisir. Un client exonéré de TVA se refuse dans la carte du client (R-24b). Rien quand tout
	 * est réglé.
	 */
	protected function getCards(Document $eDocument): string {

		$h = '';

		if($eDocument['sellerConfirmed'] === FALSE) {
			$h .= $this->getCardSeller($eDocument);
		}

		if($eDocument['customerVat'] === FALSE) {
			$h .= $this->getCardExempt($eDocument);
		} else if($eDocument['customer']->empty()) {
			$h .= $this->getCardCustomer($eDocument);
		}

		return $h;

	}

	protected function getCard(string $title, string $content, string $accent = 'todo'): string {

		return \main\DesignUi::getAccentCard($accent, NULL, $title, $content, margin: 'mb-1');

	}

	protected function getCardSeller(Document $eDocument): string {

		// Aucun émetteur lu rend `seller` NULL, et `getSellerConfirmed()` pose alors la question
		$seller = $eDocument['seller'];

		if($seller === NULL or $seller['name'] === NULL) {
			$text = s("Le nom de l'émetteur n'a pas été lu sur la facture.");
		} else {

			$parts = ['<b>'.encode($seller['name']).'</b>'];

			if($seller['city'] !== NULL) {
				$parts[] = encode($seller['city']);
			}

			$parts[] = ($seller['siren'] === NULL) ? s("sans SIREN") : s("SIREN {value}", encode($seller['siren']));

			$text = s("Émise par {value}.", implode(', ', $parts));

		}

		$buttons = '<a data-ajax="'.self::route('/external/document:doConfirmSeller').'" post-id="'.$eDocument['id'].'" class="btn btn-outline-primary">'.s("Oui, c'est ma structure").'</a>';
		$buttons .= '<a data-ajax="'.self::route('/external/document:doRefuseSeller').'" post-id="'.$eDocument['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Cette facture ne sera pas importée, seules les factures de vente s'importent ici. Continuer ?").'">'.s("Non, c'est un achat").'</a>';

		return $this->getCard(
			s("Est-ce votre structure qui a émis cette facture ?"),
			'<p>'.$text.'</p><div class="flex-buttons">'.$buttons.'</div>'
		);

	}

	protected function getCardExempt(Document $eDocument): string {

		$eCustomer = $eDocument['customer']->notEmpty() ? $eDocument['customer'] : $eDocument['eCustomerProposed'];

		[$title, $text] = match($eDocument['type']) {
			Document::INVOICE => [
				s("{value} ne peut pas recevoir cette facture", encode($eCustomer->getName())),
				s("Ce client est exonéré de TVA alors que la facture en porte. Choisissez un autre client pour la vente.")
			],
			Document::BALANCE, Document::RECEIPT => [
				s("{value} ne peut pas recevoir ce ticket", encode($eCustomer->getName())),
				s("Ce client est exonéré de TVA alors que le ticket en a encaissé. Choisissez un autre client pour la vente.")
			],
		};

		$content = '<div data-external-customer>';
			$content .= '<p>'.$text.'</p>';
			$content .= '<div class="flex-buttons">';
				$content .= '<a class="btn btn-outline-primary" onclick="ExternalCustomer.unfold(this)">'.s("Changer de client").'</a>';
			$content .= '</div>';
			$content .= $this->getCustomerField($eDocument, TRUE);
		$content .= '</div>';

		return $this->getCard($title, $content, 'danger');

	}

	protected function getCardCustomer(Document $eDocument): string {

		$eCustomerProposed = $eDocument['eCustomerProposed'];
		$buyer = $eDocument['buyer'];

		if($eCustomerProposed->notEmpty()) {

			$by = $eDocument['customerProposedBySiren'] ?
				s("reconnu parmi vos clients par son SIREN {value}", encode($buyer['siren'])) :
				s("reconnu parmi vos clients par son nom");

			$content = '<p><b>'.encode($eCustomerProposed->getName()).'</b>, '.$by.'.</p>';
			$content .= '<div class="flex-buttons">';
				$content .= '<a data-ajax="'.self::route('/external/document:doUpdateCustomer').'" post-id="'.$eDocument['id'].'" post-customer="'.$eCustomerProposed['id'].'" class="btn btn-outline-primary">'.s("Oui, c'est ce client").'</a>';
				$content .= '<a class="btn btn-outline-primary" onclick="ExternalCustomer.unfold(this)">'.s("Choisir un autre client").'</a>';
			$content .= '</div>';
			$content .= $this->getCustomerField($eDocument, TRUE);

			return $this->getCustomerStep(s("Est-ce bien ce client ?"), $content);

		}

		if($buyer !== NULL and $buyer['name'] !== NULL) {

			$parts = ['<b>'.encode($buyer['name']).'</b>'];

			if($buyer['siret'] !== NULL) {
				$parts[] = s("SIRET imprimé {value}", encode($buyer['siret']));
			} else if($buyer['siren'] !== NULL) {
				$parts[] = s("SIREN imprimé {value}", encode($buyer['siren']));
			}

			if($buyer['address'] !== NULL) {
				$parts[] = encode($buyer['address']);
			}

			$city = array_filter([$buyer['postcode'], $buyer['city']], fn(?string $value) => $value !== NULL);

			if($city !== []) {
				$parts[] = encode(implode(' ', $city));
			}

			$create = \structure\StructureUi::urlConnected('/selling/customer:create').'&'.http_build_query(['origin' => 'external', 'document' => $eDocument['id']]);

			$content = '<p>'.s("{value}, n'est pas encore parmi vos clients.", implode(', ', $parts)).'</p>';
			$content .= '<div class="flex-buttons">';
				$content .= '<a href="'.$create.'" class="btn btn-outline-primary">'.s("Créer ce client").'</a>';
				$content .= '<a class="btn btn-outline-primary" onclick="ExternalCustomer.unfold(this)">'.s("Choisir un client existant").'</a>';
			$content .= '</div>';
			$content .= $this->getCustomerField($eDocument, TRUE);

			return $this->getCustomerStep(s("Client"), $content);

		}

		// Rien à proposer : l'étape se réduit au champ, sous la question qui le demande
		return $this->getCustomerStep(s("Choisissez le client de la vente"), $this->getCustomerField($eDocument, FALSE));

	}

	// Le client se choisit comme une étape du formulaire, au même rang que les articles et le règlement
	protected function getCustomerStep(string $title, string $content): string {

		$h = '<div class="mb-2" data-external-customer>';
			$h .= \main\DesignUi::getTitle('h3', $title);
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le champ client de « Nouvelle vente », dans la carte. Choisir un client l'envoie aussitôt
	 * (`ExternalCustomer`) par le même `build()` que le changement rapide.
	 */
	protected function getCustomerField(Document $eDocument, bool $folded): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::route('/external/document:doUpdateCustomer'), [
			'id' => 'external-customer',
			'class' => $folded ? 'hide mt-1' : ''
		]);
			$h .= $form->hidden('id', $eDocument);
			$h .= $form->dynamicField(new Document(['customer' => new \selling\Customer()]), 'customer');
		$h .= $form->close();

		return $h;

	}

	protected function getDuplicateWarning(Document $eDocument): string {

		$eDocumentDuplicate = $eDocument['eDocumentDuplicate'];

		if($eDocumentDuplicate->empty() or $eDocument['duplicateConfirmed']) {
			return '';
		}

		$h = '<div class="util-block-warning mb-2">';
			$h .= '<div>';
				$h .= '<p>'.self::getDuplicateProbable($eDocumentDuplicate['sale'], $eDocument).'</p>';
				$h .= '<div class="flex-buttons mt-1">';
					$h .= '<a href="'.\selling\SaleUi::url($eDocumentDuplicate['sale']).'" class="btn btn-outline-primary">'.s("Voir la vente").'</a>';
					$h .= '<a href="'.self::url($eDocument).'?duplicate=1" class="btn btn-outline-primary">'.s("C'est un autre document").'</a>';
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La phrase d'un doublon probable (R-12) : même client, même date et même total qu'un document déjà
	 * importé, sans numéro pour trancher. Dite sur la fiche (r4) et par la chaîne d'erreur quand
	 * l'import la rencontre.
	 */
	public static function getDuplicateProbable(\selling\Sale $eSale, Document $eDocument = new Document()): string {

		$text = s("La vente n°{number} à {customer} du {date} vient déjà d'un document importé de {amount}.", [
			'number' => $eSale['document'],
			'customer' => encode($eSale['customer']->getName()),
			'date' => \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE),
			'amount' => \util\TextUi::money($eSale['priceIncludingVat'])
		]);

		if($eDocument->notEmpty()) {
			$text .= ' '.s("Le numéro de celui-ci n'a pas été lu, vérifiez qu'il s'agit bien d'un autre document.");
		}

		return $text;

	}

	/**
	 * La présentation, sœur de celle d'une vente (`SaleUi::getPresentation()`) : le client et la date
	 * se changent sur place, le total et la TVA viennent du document. Le client n'y entre qu'une fois
	 * sa carte réglée. Une facture dit d'où vient la date de vente (R-52) et son total HT.
	 */
	protected function getPresentation(Document $eDocument): string {

		if($eDocument->isOrder()) {
			return $this->getPresentationOrder($eDocument);
		}

		$control = $eDocument['control'];
		$invoice = ($eDocument['type'] === Document::INVOICE);

		Document::setQuickAttribute('structure', \structure\Structure::getConnected()['id']);

		// Une date que la lecture n'a pas trouvée sur le document se choisit ici, comme une vente non planifiée
		$date = ($eDocument['date'] === NULL) ?
			'<span class="util-empty">'.s("À choisir").'</span>' :
			\util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE);

		$h = '<div class="util-block stick-xs">';

			$h .= '<dl class="util-presentation util-presentation-2">';

				if($eDocument['customer']->notEmpty() and $eDocument['customerVat']) {
					$h .= '<dt>'.s("Client").'</dt>';
					$h .= '<dd>'.$eDocument->quick('customer', encode($eDocument['customer']->getName())).'</dd>';
				}

				$h .= '<dt>'.s("Date de vente").'</dt>';
				$h .= '<dd>';
					$h .= $eDocument->quick('date', $date);
					if($invoice and $eDocument['date'] !== NULL and $eDocument['date'] === $eDocument['documentDate']) {
						$h .= '<div class="util-annotation">'.s("Date de la facture").'</div>';
					}
				$h .= '</dd>';

				$h .= '<dt>'.s("Montant total TTC").'</dt>';
				$h .= '<dd>';
					$h .= '<b>'.\util\TextUi::money($eDocument['amountIncludingVat']).'</b>';
					if($invoice and $control['amountExcludingVat'] !== NULL) {
						$h .= '<div class="util-annotation">'.s("{value} HT", \util\TextUi::money($control['amountExcludingVat'])).'</div>';
					}
				$h .= '</dd>';

				if($eDocument['vat'] !== NULL) {

					$h .= '<dt>'.(($control['rateSingle'] === NULL) ? s("Dont TVA") : s("Dont TVA {value} %", \util\TextUi::number($control['rateSingle'], NULL))).'</dt>';
					$h .= '<dd>';
						if(array_key_exists('vat', $control['doubts'])) {
							$h .= new LineUi()->getDoubt().'&nbsp;';
						}
						$h .= \util\TextUi::money($eDocument['vat']);
					$h .= '</dd>';

				}

				if($invoice) {
					$h .= '<dt class="hide-lg-up">'.s("Facture").'</dt>';
					$h .= '<dd class="hide-lg-up">'.$this->getPdfLink($eDocument).'</dd>';
				} else {
					$h .= '<dt>'.s("Produits vendus").'</dt>';
					$h .= '<dd>'.$eDocument['cLine']->count().'</dd>';
				}

			$h .= '</dl>';

			if($control['amountGap'] === 0.0) {

				$lines = $eDocument['cLine']->count();

				$text = $invoice ?
					p("Le montant total de la facture correspond bien à la ligne.", "Le montant total de la facture correspond bien aux {value} lignes.", $lines) :
					p("Le montant total indiqué sur le ticket correspond bien au produit vendu.", "Le montant total indiqué sur le ticket correspond bien aux {value} produits vendus.", $lines);

				$h .= '<p class="color-success mt-1">'.\Asset::icon('check-circle').' '.$text.'</p>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getPresentationOrder(Document $eDocument): string {

		Document::setQuickAttribute('structure', \structure\Structure::getConnected()['id']);

		$date = ($eDocument['date'] === NULL) ?
			'<span class="util-empty">'.s("À choisir").'</span>' :
			\util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE);

		$h = '<div class="util-block stick-xs">';

			$h .= '<dl class="util-presentation util-presentation-2">';

				if($eDocument['customer']->notEmpty()) {
					$h .= '<dt>'.s("Client").'</dt>';
					$h .= '<dd>'.$eDocument->quick('customer', encode($eDocument['customer']->getName())).'</dd>';
				}

				$h .= '<dt>'.s("Date de vente").'</dt>';
				$h .= '<dd>';
					if($eDocument->acceptConfirmDate()) {
						$h .= $this->getDateDeduced($eDocument);
					} else {
						$h .= $eDocument->quick('date', $date);
						if($eDocument['datePhrase'] !== NULL) {
							$h .= '<div class="util-annotation">'.s("D'après « {value} »", encode($eDocument['datePhrase'])).'</div>';
						} else if($eDocument['date'] !== NULL and $eDocument['date'] === $eDocument['documentDate']) {
							$h .= '<div class="util-annotation">'.s("Date de livraison du bon").'</div>';
						}
					}
				$h .= '</dd>';

				if(self::hasPdfAside($eDocument)) {
					$h .= '<dt class="hide-lg-up">'.s("Commande").'</dt>';
					$h .= '<dd class="hide-lg-up">'.$this->getPdfLink($eDocument).'</dd>';
				}

			$h .= '</dl>';

		$h .= '</div>';

		$h .= $this->getCommission($eDocument);
		$h .= $this->getRemarks($eDocument);

		return $h;

	}

	protected function getCommission(Document $eDocument): string {

		if($eDocument['commission'] === NULL) {
			return '';
		}

		$commission = \util\TextUi::money($eDocument['commission']);

		$text = $eDocument['customer']->empty() ?
			s("Le client a retenu une commission de {value} sur cette vente. {siteName} ne l'enregistre pas, c'est à vous de la comptabiliser.", $commission) :
			s("{customer} a retenu une commission de {value} sur cette vente. {siteName} ne l'enregistre pas, c'est à vous de la comptabiliser.", ['customer' => encode($eDocument['customer']->getName()), 'value' => $commission]);

		return '<div class="util-block-info">'.$text.'</div>';

	}

	protected function getRemarks(Document $eDocument): string {

		if($eDocument['remarks'] === NULL) {
			return '';
		}

		$h = '<div class="util-block-info">';

			foreach($eDocument['remarks'] as $position => $remark) {
				$h .= '<p'.($position === array_key_last($eDocument['remarks']) ? ' class="mb-0"' : '').'>'.encode($remark).'</p>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getDateDeduced(Document $eDocument): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::route('/external/document:doUpdateDate'));
			$h .= $form->hidden('id', $eDocument);
			$h .= $form->dynamicField($eDocument, 'date', function(\PropertyDescriber $d) {
				$d->prepend = '<span class="color-warning">'.\Asset::icon('exclamation-triangle-fill').'</span>';
				$d->attributes['onchange'] = 'this.form.requestSubmit()';
			});
		$h .= $form->close();

		$h .= '<div class="util-annotation">';
			$h .= ($eDocument['datePhrase'] === NULL) ?
				s("Date du dépôt, le message ne donne pas de jour") :
				s("Déduite de « {value} »", encode($eDocument['datePhrase']));
		$h .= '</div>';

		$h .= '<div class="mt-1">';
			$h .= '<a data-ajax="'.self::route('/external/document:doConfirmDate').'" post-id="'.$eDocument['id'].'" class="btn btn-outline-primary">'.s("Oui, c'est cette date").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les écarts aux totaux imprimés (R-08, R-44), en un seul bloc : ce qui manque ou ce qui est en trop,
	 * la TVA dans la même phrase, puis le geste qui le comble. Un manque se comble d'un article qui
	 * reprend l'écart, celui que la lecture n'a pas su ajouter seule (`ReadLib::getLinesRemainder()`) ;
	 * pour un ticket de caisse, le saut de numéros désigne souvent une photo oubliée. Un excédent se
	 * corrige sur les lignes. Une balance numérote ses touches et non ses lignes, le saut de numéros n'y
	 * dit rien. Un ticket que la lecture a complété d'un « Divers » le dit aussi, même sans écart : le
	 * « Divers » est l'écart de la lecture. Un ticket en écart demande alors des photos plus nettes (décidé
	 * le 2026-10-15), après la lecture qui n'a pas su le refermer (`ReaderLib`). Un PDF
	 * n'a pas de photo à reprendre : il garde le texte de l'écart, sans ce conseil.
	 */
	protected function getGaps(Document $eDocument): string {

		$control = $eDocument['control'];
		$invoice = ($eDocument['type'] === Document::INVOICE);

		// Une ligne dont la TVA attend son produit ou sa saisie la compte pour zéro : l'écart ne dirait que ce qui reste à compléter
		$vatGap = (
			$eDocument['hasVat'] and
			$control['vatMissing'] === [] and
			$control['vatGap'] !== NULL and
			$control['vatGap'] !== 0.0
		);

		$remainder = (
			$invoice === FALSE and
			$control['remainder'] !== NULL
		);

		$photographed = (
			$invoice === FALSE and
			$eDocument['cFile']->first()->isPhoto()
		);

		if($control['amountGap'] === 0.0 and $vatGap === FALSE and $remainder === FALSE) {
			return '';
		}

		$values = [
			'amount' => \util\TextUi::money($control['amount']),
			'total' => \util\TextUi::money($eDocument['amountIncludingVat']),
		];

		if($remainder) {
			$values['amountRead'] = \util\TextUi::money($control['amountRead']);
			$values['remainder'] = \util\TextUi::money($control['remainder']);
		}

		if($vatGap) {
			$values['vat'] = \util\TextUi::money($control['vat']);
			$values['vatTotal'] = \util\TextUi::money($eDocument['vat']);
		}

		$texts = [];

		if($control['amountGap'] !== 0.0) {

			$title = $this->getAmountGap($control['amountGap']);

			$texts[] = match($eDocument['type']) {
				Document::INVOICE => s("Les lignes totalisent {amount} alors que la facture indique {total}.", $values),
				Document::BALANCE, Document::RECEIPT => s("Les articles totalisent {amount} alors que le ticket indique {total}.", $values),
				Document::OTHER => s("Les articles totalisent {amount} alors que le document indique {total}.", $values),
			};

			if($vatGap) {
				$texts[] = match($eDocument['type']) {
					Document::INVOICE => s("Leur TVA fait {vat} alors que la facture en indique {vatTotal}.", $values),
					Document::BALANCE, Document::RECEIPT => s("Leur TVA fait {vat} alors que le ticket en indique {vatTotal}.", $values),
				};
			}

		} else if($vatGap) {

			$vatAmount = \util\TextUi::money(abs($control['vatGap']));

			$title = ($control['vatGap'] > 0) ? s("Il manque {value} de TVA", $vatAmount) : s("Il y a {value} de TVA en trop", $vatAmount);

			$texts[] = match($eDocument['type']) {
				Document::INVOICE => s("La TVA des lignes fait {vat} alors que la facture en indique {vatTotal}.", $values),
				Document::BALANCE, Document::RECEIPT => s("La TVA des articles fait {vat} alors que le ticket en indique {vatTotal}.", $values),
			};

			$texts[] = s("Vous pouvez reporter cet écart sur une ligne en modifiant sa TVA.");

		} else {
			$title = s("Un article a peut-être été mal lu");
		}

		if($remainder and $control['amountGap'] === 0.0) {
			$texts[] = s("Les articles lus font {amountRead} alors que le ticket indique {total}, et un article « Divers » de {remainder} les complète.", $values);
		}

		if($photographed and ($control['amountGap'] !== 0.0 or $remainder)) {
			$texts[] = match($eDocument['type']) {
				Document::BALANCE, Document::RECEIPT => s("Un chiffre a peut-être été mal lu sur la photo. Pour améliorer la lecture d'un ticket, photographiez-le de plus près, ou en plusieurs photos qui se chevauchent s'il est long."),
				Document::OTHER => s("Un chiffre a peut-être été mal lu sur la photo, ou un article n'a pas pu être lu. Pour améliorer la lecture d'un document, photographiez-le de plus près, ou en plusieurs photos qui se chevauchent s'il est long."),
			};
		}

		if($eDocument['type'] === Document::RECEIPT and $eDocument['numberJump'] !== NULL) {
			$texts[] = s("Les numéros passent de {from} à {to}, est-ce qu'il manque une photo du ticket ?", $eDocument['numberJump']);
		}

		$buttons = '';

		if($control['amountGap'] > 0.0) {
			$buttons .= '<a href="'.self::route('/external/line:create', arguments: ['document' => $eDocument['id'], 'remainder' => 1]).'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un article de {value}", \util\TextUi::money($control['amountGap'])).'</a>';
		}

		if($invoice === FALSE and ($control['amountGap'] !== 0.0 or ($remainder and $photographed))) {
			$confirm = match($eDocument['type']) {
				Document::BALANCE, Document::RECEIPT => s("Le ticket sera relu en entier avec la nouvelle photo, et les corrections éventuelles seront perdues."),
				Document::OTHER => s("Le document sera relu en entier avec la nouvelle photo, et les corrections éventuelles seront perdues."),
			};

			$buttons .= '<a href="'.self::route('/external/document:create', arguments: ['replace' => $eDocument['id']]).'" class="btn btn-outline-primary" data-confirm="'.$confirm.'">'.\Asset::icon('camera').' '.s("Ajouter une photo").'</a>';
		}

		$h = '<div class="util-block mt-2">';
			$h .= '<h4>'.$title.'</h4>';
			$h .= '<p>'.implode(' ', $texts).'</p>';
			if($buttons !== '') {
				$h .= '<div class="flex-buttons">'.$buttons.'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function getAmountGap(float $gap): string {

		$amount = \util\TextUi::money(abs($gap));

		return ($gap > 0) ? s("Il manque {value}", $amount) : s("Il y a {value} de trop", $amount);

	}

	/**
	 * Les règlements, un champ par moyen que le client peut régler à la main, pré-remplis par le
	 * partage proposé (R-26). Une facture dit d'abord si elle est payée (R-54), rien n'étant
	 * présélectionné quand elle ne se dit pas acquittée, et les champs n'apparaissent que sous
	 * « Payée ». Le formulaire part vers la pesée, que les boutons du récapitulatif ouvrent par `form`,
	 * hors de lui.
	 */
	protected function getPayments(Document $eDocument): string {

		$invoice = ($eDocument['type'] === Document::INVOICE);

		// Chaque montant sous le nom de son moyen de paiement, les champs côte à côte
		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax(self::route('/external/document:import'), ['id' => 'document-import', 'method' => 'get', 'data-ajax-class' => 'Ajax.Query']);

			$h .= $form->hidden('id', $eDocument);
			$h .= $form->hidden('deliveredAt', $eDocument['date']);

			if($eDocument['duplicateConfirmed']) {
				$h .= $form->hidden('duplicate', 1);
			}

			$h .= \main\DesignUi::getTitle('h3', s("Mode de règlement"), class: 'mt-2');

			if($invoice) {

				$h .= '<div class="form-info mb-1">'.$this->getInvoiceTerms($eDocument).'</div>';
				$h .= '<div data-wrapper="paid">';
					$h .= $form->yesNo('paid', ($eDocument['paid'] === TRUE) ? 1 : NULL, ['yes' => s("Payée"), 'no' => s("À régler")]);
				$h .= '</div>';

			}

			$folded = ($invoice and $eDocument['paid'] !== TRUE);

			$h .= '<div class="util-block external-payments'.($invoice ? ' mt-1' : '').($folded ? ' hide' : '').'" data-external-paid>';

				$h .= '<div class="external-payment-methods">';

					$position = 0;

					foreach($eDocument['cMethod'] as $eMethod) {

						// Un champ numérique affiche sa valeur telle quelle : 117.5 se lirait « 117,5 » à côté du total
						$amount = array_key_exists($eMethod['id'], $eDocument['payments']) ? number_format($eDocument['payments'][$eMethod['id']], 2, '.', '') : NULL;

						$h .= $form->group(
							encode($eMethod['name']),
							$form->hidden('method['.$position.']', $eMethod).
							$form->inputGroup(
								'<a class="input-group-addon external-payment-magic" data-external-payment-magic>'.\Asset::icon('magic').'</a>'.
								$form->number('amountIncludingVat['.$position.']', $amount, ['step' => 0.01, 'placeholder' => '0,00']).
								$form->unit('€')
							)
						);

						$position++;

					}

				$h .= '</div>';

				$h .= $this->getPaymentsTotal($eDocument);

			$h .= '</div>';

			if($invoice === FALSE) {

				$info = [];

				if($eDocument['cash'] !== NULL) {

					$cash = s("Le ticket indique {cash} en espèces et {nonCash} hors espèces.", [
						'cash' => \util\TextUi::money($eDocument['cash']),
						'nonCash' => \util\TextUi::money($eDocument['nonCash'] ?? 0.0)
					]);

					if($eDocument['cashRegister']) {
						$cash .= ' '.s("Les espèces sont ensuite proposées au cahier de caisse.");
					}

					$info[] = $cash;

				}

				// Un règlement que le ticket ne donne pas n'a pas à être deviné : il se renseigne sur la vente
				if($eDocument['payments'] === []) {
					$info[] = s("La saisie des modes de règlement est facultative.");
				}

				if($info !== []) {
					$h .= \main\DesignUi::getCallout('info', '<p>'.implode('</p><p>', $info).'</p>', 'mt-1');
				}

			}

		$h .= $form->close();

		return $h;

	}

	// Ce que la facture dit de son paiement (R-54) : acquittée, ou payable à une échéance
	protected function getInvoiceTerms(Document $eDocument): string {

		if($eDocument['paid'] === TRUE) {
			return s("La facture se dit acquittée.");
		}

		if($eDocument['dueDate'] === NULL) {
			return s("La facture ne dit pas si elle est acquittée.");
		}

		$date = \util\DateUi::numeric($eDocument['dueDate'], \util\DateUi::DATE);

		if($eDocument['dueDate'] === $eDocument['documentDate']) {
			return s("La facture est payable comptant le {value} et ne dit pas si elle est acquittée.", $date);
		}

		return s("La facture est payable le {value} et ne dit pas si elle est acquittée.", $date);

	}

	// Les libellés lus de plusieurs lignes, en une liste qui se lit dans une phrase
	public static function getLabels(array $labels): string {

		$labels = array_map(encode(...), array_values(array_unique($labels)));
		$last = array_pop($labels);

		return ($labels === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $labels), 'last' => $last]);

	}

	/**
	 * Ce qui retient l'import, dans l'ordre où l'utilisateur le règle : les cartes (l'émetteur, puis le
	 * client), la date, le doublon, les lignes, puis les totaux. NULL quand rien ne le retient.
	 */
	protected function getWaiting(Document $eDocument): ?string {

		if(($eDocument['sheetMode'] ?? NULL) === SheetMapping::MEMBER) {
			return $this->getWaitingSheet($eDocument);
		}

		if($eDocument->isOrder()) {
			return $this->getWaitingOrder($eDocument);
		}

		$control = $eDocument['control'];
		$states = $eDocument['states'];

		if($eDocument['sellerConfirmed'] === FALSE) {

			if($eDocument['customer']->notEmpty()) {
				return s("Confirmez d'abord l'émetteur");
			}

			return $eDocument['eCustomerProposed']->notEmpty() ?
				s("Confirmez d'abord l'émetteur, puis le client") :
				s("Confirmez d'abord l'émetteur, puis choisissez le client");

		}

		if($eDocument['customerVat'] === FALSE) {
			return s("Choisissez un autre client");
		}

		if($eDocument['customer']->empty()) {
			return s("Choisissez d'abord le client");
		}

		if($eDocument['date'] === NULL) {
			return s("Choisissez d'abord la date de vente");
		}

		if($eDocument['eDocumentDuplicate']->notEmpty() and $eDocument['duplicateConfirmed'] === FALSE) {
			return s("Confirmez d'abord qu'il s'agit d'un autre document");
		}

		if($states['error'] + $states['todo'] > 0) {
			return $this->getWaitingLines($states);
		}

		if(array_key_exists('weight', $control['doubts'])) {
			return s("Corrigez d'abord le poids de {labels}", ['labels' => self::getLabels($control['doubts']['weight'])]);
		}

		if($control['quantityMissing'] !== []) {
			return $this->getQuantityMissing($eDocument);
		}

		if($control['deduction']['blocked'] !== []) {
			return s("Un ticket déjà importé ne se retire pas du rapport");
		}

		if($control['amountGap'] !== 0.0) {
			return ($eDocument['type'] === Document::INVOICE) ?
				$this->getAmountGap($control['amountGap']) :
				s("Le montant total des articles n'est pas égal au montant total du ticket");
		}

		if($control['ready'] === FALSE) {
			return ($eDocument['type'] === Document::INVOICE) ?
				s("L'import attend que la TVA des lignes fasse celle de la facture") :
				s("Le montant de TVA des articles n'est pas égal à celui du ticket");
		}

		return NULL;

	}

	/**
	 * L'identité légale retient le bouton d'import sans faire du document un document « À paramétrer » :
	 * elle ne vient qu'après les raisons de `getWaiting()`, que lit aussi l'état de la liste des ventes.
	 */
	protected function getWaitingLegal(Document $eDocument): ?string {
		return ($eDocument['legalMissing'] === []) ? NULL : s("Renseignez d'abord {missing} de votre structure", ['missing' => \structure\StructureUi::getLegalMissingList($eDocument['legalMissing'])]);
	}

	protected function getWaitingOrder(Document $eDocument): ?string {

		if($eDocument['customer']->empty()) {
			return s("Choisissez d'abord le client");
		}

		if($eDocument['date'] === NULL) {
			return s("Choisissez d'abord la date de vente");
		}

		if($eDocument['dateDeduced']) {
			return s("Confirmez d'abord la date de vente");
		}

		if($eDocument['cLine']->empty()) {
			return s("La commande ne porte aucun article");
		}

		$states = $eDocument['states'];

		if($states['error'] + $states['todo'] > 0) {
			return $this->getWaitingLines($states);
		}

		if($eDocument['control']['quantityMissing'] !== []) {
			return $this->getQuantityMissing($eDocument);
		}

		$prices = $eDocument['eSaleOrder']['cItem']->find(fn(\selling\Item $eItem) => $eItem['price'] === NULL)->count();

		if($prices > 0) {
			return p("{value} article attend son prix", "{value} articles attendent leur prix", $prices);
		}

		if(in_array($eDocument['control']['amountGap'], [NULL, 0.0], TRUE) === FALSE) {
			return s("Le montant total des articles n'est pas égal au montant total du document");
		}

		return NULL;

	}

	/**
	 * Les lignes qui restent, groupe par groupe (Q) : « 1 ligne à corriger et 2 à associer ». Le mot
	 * « ligne » ne se dit qu'une fois, accordé au premier nombre.
	 */
	protected function getQuantityMissing(Document $eDocument): string {

		$labels = array_map(fn(int $position) => $eDocument['cLine'][$position]['label'], $eDocument['control']['quantityMissing']);

		return p("{labels} attend sa quantité", "{labels} attendent leur quantité", count(array_unique($labels)), ['labels' => self::getLabels($labels)]);

	}

	protected function getWaitingLines(array $states): string {

		$parts = [];

		foreach([
			'error' => fn($value) => s("{value} à corriger", $value),
			'todo' => fn($value) => s("{value} à associer", $value),
		] as $state => $text) {

			if($states[$state] === 0) {
				continue;
			}

			$parts[] = ($parts === []) ?
				$text(p("{value} ligne", "{value} lignes", $states[$state])) :
				$text($states[$state]);

		}

		$last = array_pop($parts);

		return ($parts === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $parts), 'last' => $last]);

	}

	// Le récapitulatif d'une facture, sous son règlement : un ticket a le sien dans sa présentation
	public function getSummary(Document $eDocument): string {

		if(($eDocument['sheetMode'] ?? NULL) === SheetMapping::MEMBER and $eDocument->offsetExists('cMember')) {
			return $this->getSummarySheet($eDocument);
		}

		$h = '<div class="util-block">';

			$h .= \main\DesignUi::getBasketHead(s("Import"), \Asset::icon('receipt'));
			$h .= \main\DesignUi::getBasketRow('<b>'.s("Lignes").'</b>', $eDocument['cLine']->count());

			if($eDocument->isOrder()) {
				$h .= $this->getSummaryOrder($eDocument, $eDocument['eSaleOrder']);
			} else {
				$h .= \main\DesignUi::getBasketRow(s("Total"), \util\TextUi::money($eDocument['amountIncludingVat']), total: TRUE);
			}

			if($this->getWaiting($eDocument) === NULL) {
				$h .= '<div class="hide-md-down mt-1">'.$this->getImport($eDocument).'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getSummaryOrder(Document $eDocument, \selling\Sale $eSaleOrder): string {

		if($eSaleOrder->empty()) {
			return '';
		}

		$h = '';

		if($eSaleOrder['discountPercent'] > 0) {
			$h .= \main\DesignUi::getBasketRow(s("Remise <i>- {value} %</i>", $eSaleOrder['discountPercent']), $eSaleOrder['priceComplete'] ? \util\TextUi::money(-1 * $eSaleOrder->getDiscountPercentValue(), precision: 2) : '?');
		}

		// Un écart chiffré à côté d'un total inconnu ne dirait rien de la vente. Au prix du catalogue, il vient
		// d'un choix et non d'une lecture à reprendre
		if($eSaleOrder['priceComplete'] and $eSaleOrder['priceReadGap'] !== 0.0) {
			$h .= \main\DesignUi::getBasketRow(s("Écart aux montants lus"), \util\TextUi::money($eSaleOrder['priceReadGap']), tone: ($eDocument['pricing'] === Document::CATALOG) ? '' : 'danger');
		}

		$h .= \main\DesignUi::getBasketRow($eSaleOrder['hasVat'] ? s("Total {value}", $eSaleOrder->getTaxes()) : s("Total"), $eSaleOrder['priceComplete'] ? \util\TextUi::money($eSaleOrder['price']) : '?', total: TRUE);

		return $h;

	}

	/**
	 * Un ticket s'importe au pied de ses lignes, une facture dans son récapitulatif (`getSummary()`), et ce
	 * qui retient l'import se lit au pied, face à l'abandon. Un document déposé par erreur s'abandonne à
	 * toute étape avant l'import, pas seulement sous un refus.
	 */
	public function getEnd(Document $eDocument): string {

		// Pas util-action : son retour à la ligne passerait l'abandon sous la raison d'attente de l'import, quand ici
		// c'est la raison qui se replie à côté de lui.
		$h = '<div class="mt-2 flex-justify-space-between flex-align-center external-document-end" id="external-document-end">';
			if($this->hasSummary($eDocument) === FALSE or $this->getWaiting($eDocument) !== NULL) {
				$h .= '<div class="hide-md-down">'.$this->getImport($eDocument).'</div>';
			}
			$h .= '<div>'.$this->getAbandon($eDocument, $eDocument['type']).'</div>';
		$h .= '</div>';

		return $h;

	}

	protected function hasSummary(Document $eDocument): bool {
		return ($eDocument['type'] === Document::INVOICE or $eDocument->isOrder());
	}

	// Le bouton d'import ne paraît que si rien ne le retient, sinon la raison prend sa place
	protected function getImport(Document $eDocument): string {

		$waiting = $this->getWaiting($eDocument) ?? $this->getWaitingLegal($eDocument);

		if($waiting === NULL) {
			return '<button type="submit" form="document-import" class="btn btn-primary btn-lg">'.match($eDocument['type']) {
				Document::INVOICE => s("Importer la facture"),
				Document::BALANCE, Document::RECEIPT => s("Importer le ticket"),
				Document::ORDER => $eDocument->isSheet() ? s("Importer la vente") : s("Importer la commande"),
				Document::OTHER => s("Importer le document"),
			}.'</button>';
		} else {
			return \main\DesignUi::getCallout('todo', $waiting, 'mb-0');
		}

	}

	/**
	 * La barre du pied au téléphone. Retenue par la seule identité légale, elle mène toute entière au formulaire
	 * qui la complète, comme le bouton du bloc en tête de fiche.
	 */
	public function getBar(Document $eDocument): string {

		$sheet = (($eDocument['sheetMode'] ?? NULL) === SheetMapping::MEMBER and $eDocument->offsetExists('cMember'));

		$waiting = $this->getWaiting($eDocument);
		$legal = ($sheet === FALSE and $waiting === NULL and $eDocument['legalMissing'] !== []);

		if($sheet === FALSE) {
			$waiting ??= $this->getWaitingLegal($eDocument);
		}

		$place = [];

		if($sheet) {
			$cMemberTodo = $this->getSheetTodo($eDocument);
			$place[] = p("{value} vente", "{value} ventes", $cMemberTodo->count());
		} else if($eDocument['customer']->notEmpty() and $eDocument['customerVat']) {
			$place[] = encode($eDocument['customer']->getName());
		}

		if($eDocument['date'] !== NULL) {
			$place[] = \util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE);
		}

		$tag = $legal ? 'a' : 'div';

		$h = '<'.$tag.($legal ? ' href="'.self::urlLegal().'"' : '').' class="util-basket-bar hide-lg-up" id="external-document-bar">';

			if($sheet) {
				$amount = s("{value} TTC", \util\TextUi::money($cMemberTodo->sum('amount')));
			} else if($eDocument->isOrder() === FALSE) {
				$amount = \util\TextUi::money($eDocument['control']['deduction']['amountIncludingVat']);
			} else if($eDocument['eSaleOrder']->empty()) {
				$amount = p("{value} ligne", "{value} lignes", $eDocument['cLine']->count());
			} else {
				$amount = ($eDocument['eSaleOrder']['priceComplete'] ? \util\TextUi::money($eDocument['eSaleOrder']['price']) : '?').' '.$eDocument['eSaleOrder']->getTaxes();
			}

			$h .= '<div><b>'.$amount.'</b><br/>'.implode(', ', $place).'</div>';

			if($waiting === NULL) {
				$h .= '<button type="submit" form="document-import" class="btn btn-primary btn-lg">'.s("Importer").'</button>';
			} else if($legal) {
				// La barre entière est le lien : le bouton dit le geste à la place où se tient « Importer »
				$h .= '<span class="btn btn-primary btn-lg">'.s("Compléter mes informations").'</span>';
			} else {
				$h .= '<span>'.\Asset::icon('lock').' '.$waiting.'</span>';
			}

		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * Le dépôt (DA), sur le modèle de celui des justificatifs (`ProofUi::create()`) : une zone où
	 * glisser au bureau, deux grands choix au téléphone. Le client se choisit ensuite, sur la fiche.
	 * Les fichiers posés se listent au bas de la zone, qui reste, et un PDF, qui fait à lui seul le
	 * document, retire ce qui permettrait d'en ajouter (`ExternalDeposit.sync()`). Déposé de nouveau, un
	 * ticket reprend les photos du document remplacé, que l'on peut retirer avant de lire (E-c, E-e).
	 */
	public function create(Document $eDocumentReplaced, bool $tosFeature = FALSE): \Panel {

		$form = new \util\FormUi();

		// Ces champs ne postent rien : `ExternalDeposit` reprend leurs fichiers dans `files[]`
		$fileAttributes = ['accept' => 'image/*,application/pdf,application/vnd.ms-excel,.xls', 'multiple' => 'multiple', 'data-external-file-input' => ''];
		$input = fn(array $attributes = []) => $form->file('', $attributes + ['class' => 'hide'] + $fileAttributes);

		$h = $form->hidden('structure', \structure\Structure::getConnected()['id']);

		if($eDocumentReplaced->notEmpty()) {
			$h .= $form->hidden('replace', $eDocumentReplaced);
		}

		$camera = \Asset::icon('camera');
		$camera .= '<div>'.s("Prendre une photo").'</div>';
		$camera .= '<span>'.s("Ticket ou bon de commande").'</span>';
		$camera .= $input(['accept' => 'image/*', 'multiple' => NULL, 'capture' => 'environment']);

		$files = \Asset::icon('folder2-open');
		$files .= '<div>'.\main\DropUi::getChoose(s("Choisir des fichiers")).'</div>';
		$files .= '<span>'.s("PDF, photos ou feuille AmapJ").'</span>';
		$files .= $input();

		$tiles = \main\DesignUi::getTileLink('label', $camera).\main\DesignUi::getTileLink('label', $files);

		$h .= \main\DesignUi::getTiles($tiles, ['touch'], 'hide-md-up', ['data-external-deposit' => 'phone']);

		$rows = '';

		if($eDocumentReplaced->notEmpty()) {

			foreach($eDocumentReplaced['cFile'] as $eFile) {

				$rows .= '<div class="util-table-row" data-state="done" data-external-file="photo">';
					$rows .= '<div>'.$form->hidden('keep[]', $eFile).$this->getDepositIcon('image').'</div>';
					$rows .= '<div class="util-drop-name">'.s("Photo {value}", $eFile['position'] + 1).'</div>';
					$rows .= '<div class="util-drop-state"><span data-drop-state="done">'.\Asset::icon('check-lg').' '.s("Déposée").'</span></div>';
					$rows .= \main\DropUi::getRemove(s("Retirer la photo"), ['data-external-file-remove' => '']);
				$rows .= '</div>';

			}

		}

		$labelOne = s("Lire le fichier");
		$labelSeveral = s("Lire les fichiers");

		$h .= \main\DropUi::open('ExternalDeposit.drop(event, this)', 'util-domain-commercialisation');

			// Le champ porte les refus qui jugent tous les fichiers ensemble, un PDF mêlé, le poids et le
			// nombre : ils tombent sous la liste, au-dessus du pied. Le cadriciel n'évalue pas l'onrender
			// posé sur le formulaire d'un panneau, seulement celui de son contenu.
			$h .= '<div data-wrapper="files" onrender="ExternalDeposit.init(this.closest(\'form\'))">';
				$h .= \main\DropUi::getHead(s("Glissez une facture, une commande, une feuille AmapJ ou les photos d'un ticket ici"), s("PDF, JPEG, PNG ou XLS"), s("Choisir des fichiers"), $form, '', $fileAttributes, TRUE);
				$h .= \main\DropUi::getList($rows);
			$h .= '</div>';

			// Un PDF se lit seul, et se compte en fichier, avec les photos auxquelles il se mêle avant qu'on en retire
			$h .= \main\DropUi::getFoot($form->submit(($eDocumentReplaced->notEmpty() and $eDocumentReplaced['cFile']->count() > 1) ? $labelSeveral : $labelOne), [
				'' => ['one' => s("{value} photo", '{value}'), 'many' => s("{value} photos", '{value}')],
				'pdf' => ['one' => s("{value} fichier", '{value}'), 'many' => s("{value} fichiers", '{value}')],
			]);

		$h .= '</div>';

		// Sous la zone au bureau et sous les cases au téléphone, comme le renvoi du dépôt des justificatifs (`ProofUi::getDeposit()`)
		$h .= '<p class="util-annotation mt-1">'.s("Conservez toujours le ticket original dans vos archives. <link>Lire l'aide</link>", ['link' => \learning\HelpUi::getLinkOpening(\learning\HelpUi::url('import-vente-a-quoi'), blank: TRUE)]).'</p>';

		if($tosFeature) {
			$h .= new \user\TosUi()->getFeature(\user\Tos::SALES_IMPORT);
		}

		$h .= '<template data-external-deposit="row">';
			$h .= '<div class="util-table-row" data-state="waiting">';
				$h .= '<div><span data-kind="pdf">'.$this->getDepositIcon('file-pdf').'</span><span data-kind="sheet">'.$this->getDepositIcon('file-spreadsheet').'</span><span data-kind="photo">'.$this->getDepositIcon('image').'</span></div>';
				$h .= '<div class="util-drop-name"></div>';
				$h .= '<div class="util-drop-state"><span class="color-muted" data-drop-state="waiting">'.s("Non envoyé").'</span></div>';
				$h .= \main\DropUi::getRemove(s("Retirer le fichier"), ['data-external-file-remove' => '']);
			$h .= '</div>';
		$h .= '</template>';

		// Les fichiers choisis, les photos réduites dans le navigateur, y sont reposés par `ExternalDeposit.sync()`
		$h .= '<input type="file" name="files[]" multiple class="hide" data-external-file-files/>';

		return new \Panel(
			id: 'panel-document-create',
			title: s("Importer une vente").\structure\FeatureUi::getBetaStampMenu(\structure\Structure::getConnected(), 'betaSalesImport'),
			documentTitle: s("Importer une vente"),
			dialogOpen: $form->openAjax('/external/document:doCreate', [
				'id' => 'document-create',
				'class' => 'panel-dialog',
				'binary' => TRUE,
				'data-photo-size' => ExternalSetting::PHOTO_SIZE,
				'data-photo-quality' => ExternalSetting::PHOTO_QUALITY,
				'data-upload-size' => ExternalSetting::UPLOAD_SIZE,
				'data-too-big' => AlertUi::getError('Document::files.size', [])('{size}'),
				'data-pdf-alone' => AlertUi::getError('Document::files.pdf', []),
				'data-photo-label' => s("Photo {value}", '{value}'),
				'data-label-one' => $labelOne,
				'data-label-several' => $labelSeveral,
			]),
			dialogClose: $form->close(),
			body: $h
		);

	}

	protected function getDepositIcon(string $icon): string {
		return '<div class="util-icon util-icon-round util-icon-commercialisation">'.\Asset::icon($icon).'</div>';
	}

	/**
	 * Les fichiers déposés en aperçu sur la fiche (R-51c), tant qu'ils se consultent : une vignette par
	 * photo, une tuile pour un PDF ou une feuille AmapJ, chacun ouvert dans un nouvel onglet. La page d'un PDF ne se rend
	 * pas, le navigateur l'ouvre.
	 */
	protected function getFiles(Document $eDocument): string {

		if($eDocument->acceptFiles() === FALSE) {
			return '';
		}

		return $this->getPreviews($eDocument, FALSE, 'mt-1');

	}

	public function files(Document $eDocument): \Panel {

		$title = match($eDocument['cFile']->first()['type']) {
			File::PDF => s("PDF déposé"),
			File::XLS => s("Fichier Excel déposé"),
			default => p("Photo déposée", "Photos déposées", $eDocument['cFile']->count()),
		};

		return new \Panel(
			id: 'panel-document-photos',
			title: $title,
			subTitle: self::getName($eDocument),
			body: $this->getPreviews($eDocument, TRUE)
		);

	}

	protected function getPreviews(Document $eDocument, bool $large, string $class = ''): string {

		$h = '';

		foreach($eDocument['cFile'] as $eFile) {

			$label = match($eFile['type']) {
				File::PDF => s("PDF"),
				File::XLS => s("Fichier Excel"),
				File::JPEG, File::PNG => s("Photo {value}", $eFile['position'] + 1),
			};

			$h .= \main\DesignUi::getPreviewsItem($this->getPreview($eFile), $label, url: self::route('/external/file:content', $eFile));

		}

		return \main\DesignUi::getPreviews($h, $large, $class);

	}

	// L'aperçu d'un fichier dans sa vignette : un PDF ou une feuille AmapJ ne se rendent pas, leur icône les montre
	protected function getPreview(File $eFile): string {

		return match($eFile['type']) {
			File::PDF => \Asset::icon('file-pdf'),
			File::XLS => \Asset::icon('file-spreadsheet'),
			File::JPEG, File::PNG => '<img src="'.self::route('/external/file:content', $eFile).'" loading="lazy"/>',
		};

	}

	/**
	 * La pesée de l'import (W2) : le récapitulatif, puis ce que l'import va faire. La TVA
	 * calculée par les taux n'est dite que si elle s'écarte de celle du document, que la vente reprend
	 * (R-23). Une facture à régler n'emporte aucun règlement (R-54) : la pesée le dit.
	 */
	public function import(Document $eDocument): \Panel {

		if($eDocument->isOrder()) {
			return $this->importOrder($eDocument);
		}

		$eCustomer = $eDocument['customer'];
		$control = $eDocument['control'];
		$deduction = $control['deduction'];
		$invoice = ($eDocument['type'] === Document::INVOICE);

		$date = \util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE);
		$customer = encode($eCustomer->getName());

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eDocument);
		$h .= $form->hidden('deliveredAt', $eDocument['date']);

		if($eDocument['duplicateConfirmed']) {
			$h .= $form->hidden('duplicate', 1);
		}

		if($invoice) {
			$h .= $form->hidden('paid', ($eDocument['payments'] === []) ? 0 : 1);
		}

		$position = 0;

		foreach($eDocument['payments'] as $method => $amount) {
			$h .= $form->hidden('method['.$position.']', $method);
			$h .= $form->hidden('amountIncludingVat['.$position.']', $amount);
			$position++;
		}

		$h .= '<h3>'.s("Récapitulatif").'</h3>';

		$h .= '<dl class="util-presentation util-presentation-2">';
			$h .= '<dt>'.s("Client").'</dt><dd>'.$customer.'</dd>';
			$h .= '<dt>'.s("Date de vente").'</dt><dd>'.$date.'</dd>';
			$h .= '<dt>'.s("Montant total TTC").'</dt><dd>'.\util\TextUi::money($deduction['amountIncludingVat']).'</dd>';
			if($deduction['vat'] !== NULL) {
				$h .= '<dt>'.s("Dont TVA").'</dt><dd>'.\util\TextUi::money($deduction['vat']).'</dd>';
			}
			$h .= '<dt>'.($invoice ? s("Lignes") : s("Produits vendus")).'</dt><dd>'.$deduction['cLine']->count().'</dd>';
		$h .= '</dl>';

		$sale = ['date' => $date, 'customer' => $customer];

		$consequences = [
			[
				'icon' => 'basket',
				'text' => ($eDocument['payments'] === []) ?
					s("<b>La vente du {date}</b> à {customer} sera créée et livrée, et restera à régler. Vous pourrez la corriger en la repassant en confirmée.", $sale) :
					s("<b>La vente du {date}</b> à {customer} sera créée, livrée et payée. Vous pourrez la corriger en la repassant en confirmée.", $sale)
			]
		];

		if($deduction['cDocument']->notEmpty()) {
			$consequences[] = [
				'icon' => 'receipt',
				'text' => p(
					"<b>Le ticket déjà importé</b> de la période est retiré du rapport, pour {amount}.",
					"<b>Les {value} tickets déjà importés</b> de la période sont retirés du rapport, pour {amount}.",
					$deduction['cDocument']->count(),
					['amount' => \util\TextUi::money($deduction['amountDeducted'])]
				)
			];
		}

		if(
			$eDocument['vatComputed'] !== NULL and
			$eDocument['vatComputed'] !== $eDocument['vatSale']
		) {

			$vat = [
				'vat' => \util\TextUi::money($eDocument['vatSale']),
				'computed' => \util\TextUi::money($eDocument['vatComputed'])
			];

			if($eDocument['vatPrinted'] === FALSE and $deduction['cDocument']->empty()) {
				$text = $invoice ?
					s("<b>La TVA de la vente</b> sera de {vat}, la somme de celle de chaque article, puisque la facture n'en imprime pas. Calculée sur le total de chaque taux, elle serait de {computed}.", $vat) :
					s("<b>La TVA de la vente</b> sera de {vat}, la somme de celle de chaque article, puisque le ticket n'en imprime pas. Calculée sur le total de chaque taux, elle serait de {computed}.", $vat);
			} else if($invoice) {
				$text = s("<b>La TVA de la vente</b> sera celle imprimée sur la facture, {vat}. Calculée à partir de vos taux, elle serait de {computed}.", $vat);
			} else if($deduction['cDocument']->notEmpty()) {
				$text = s("<b>La TVA de la vente</b> sera de {vat}, celle du rapport moins celle des tickets déjà importés. Calculée à partir de vos taux, elle serait de {computed}.", $vat);
			} else {
				$text = s("<b>La TVA de la vente</b> sera celle imprimée sur le ticket, {vat}. Calculée à partir de vos taux, elle serait de {computed}.", $vat);
			}

			$consequences[] = [
				'icon' => 'exclamation-triangle',
				'alert' => TRUE,
				'text' => $text
			];

		}

		if($eDocument['cashRegistered'] > 0.0) {
			$consequences[] = [
				'icon' => 'cash-coin',
				'text' => s("<b>Les {value} d'espèces</b> seront proposés à votre cahier de caisse.", \util\TextUi::money($eDocument['cashRegistered']))
			];
		}

		$h .= '<div class="mt-2">';
			$h .= \main\DesignUi::getWeigh('info', 'upload', s("Importer la vente du {date} à {customer}", $sale), NULL, $consequences, [], NULL);
		$h .= '</div>';

		$h .= '<div class="mt-2">'.$form->submit(s("Importer la vente")).'</div>';

		return new \Panel(
			id: 'panel-document-import',
			title: match($eDocument['type']) {
				Document::INVOICE => s("Importer la facture"),
				Document::BALANCE => s("Importer le ticket de balance"),
				Document::RECEIPT => s("Importer le ticket de caisse"),
			},
			dialogOpen: $form->openAjax(self::route('/external/document:doImport'), ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h
		);

	}

	protected function importOrder(Document $eDocument): \Panel {

		$eSaleOrder = $eDocument['eSaleOrder'];

		$sale = [
			'date' => \util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE),
			'customer' => encode($eDocument['customer']->getName())
		];

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eDocument);
		$h .= $form->hidden('deliveredAt', $eDocument['date']);

		$h .= '<h3>'.s("Récapitulatif").'</h3>';

		$h .= '<dl class="util-presentation util-presentation-2">';
			$h .= '<dt>'.s("Client").'</dt><dd>'.$sale['customer'].'</dd>';
			$h .= '<dt>'.s("Date de vente").'</dt><dd>'.$sale['date'].'</dd>';
			$h .= '<dt>'.($eSaleOrder['hasVat'] ? s("Montant total {value}", $eSaleOrder->getTaxes()) : s("Montant total")).'</dt><dd>'.\util\TextUi::money($eSaleOrder['price']).'</dd>';
			// Au prix du catalogue, l'écart vient d'un choix et non d'une lecture à reprendre
			if($eSaleOrder['priceReadGap'] !== 0.0) {
				$h .= '<dt>'.s("Écart aux montants lus").'</dt><dd'.(($eDocument['pricing'] === Document::CATALOG) ? '' : ' class="color-danger"').'>'.\util\TextUi::money($eSaleOrder['priceReadGap']).'</dd>';
			}
			$h .= '<dt>'.s("Articles").'</dt><dd>'.$eSaleOrder['cItem']->count().'</dd>';
		$h .= '</dl>';

		$h .= $this->getCommission($eDocument);
		$h .= $this->getRemarks($eDocument);

		$consequences = [
			[
				'icon' => 'basket',
				'text' => s("<b>La vente du {date}</b> à {customer} sera créée et confirmée, et restera à livrer et à régler. Vous pourrez ensuite la modifier comme toute vente.", $sale)
			]
		];

		$h .= '<div class="mt-2">';
			$h .= \main\DesignUi::getWeigh('info', 'upload', s("Importer la vente du {date} à {customer}", $sale), NULL, $consequences, [], NULL);
		$h .= '</div>';

		$h .= '<div class="mt-2">'.$form->submit(s("Importer la vente")).'</div>';

		return new \Panel(
			id: 'panel-document-import',
			title: match($eDocument['type']) {
				Document::ORDER => $eDocument->isSheet() ? s("Importer la feuille") : s("Importer la commande"),
				Document::OTHER => s("Importer le document"),
			},
			dialogOpen: $form->openAjax(self::route('/external/document:doImport'), ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h
		);

	}

	/**
	 * Le choix entre une vente par adhérent et une vente pour la feuille, en tête de la vérification d'une
	 * feuille AmapJ (planche du lot amapj, direction A). Il s'enregistre au clic et recharge la page : il est
	 * retenu pour l'AMAP, que sa feuille suivante retrouve.
	 */
	protected function getSheetChoice(Document $eDocument): string {

		$form = new \util\FormUi();

		$modes = [
			SheetMapping::MEMBER => [
				'label' => s("Une vente par adhérent"),
				'image' => '<span class="util-choice-icon color-primary">'.\Asset::icon('people').'</span>',
			],
			SheetMapping::AMAP => [
				'label' => s("Une vente pour la feuille"),
				'image' => '<span class="util-choice-icon color-primary">'.\Asset::icon('receipt').'</span>',
			],
		];

		$h = \main\DesignUi::getTitle('h3', s("Ventes à créer"), class: 'mt-2');

		$h .= $form->openAjax(self::route('/external/document:doUpdateSheet'));
			$h .= $form->hidden('id', $eDocument);
			$h .= $form->choices('sales', $modes, $eDocument['sheetMode'], [
				'class' => 'util-choices-fill',
				'onchange' => 'this.closest(\'form\').requestSubmit()',
			]);
		$h .= $form->close();

		$h .= '<p class="util-annotation mt-1">'.s("Proposé d'office pour les prochaines feuilles de « {value} ».", encode($eDocument['buyer']['name'])).'</p>';

		// Le refus que l'import opposerait au clic (`SheetLib::fillChanged()`), dit avant lui
		if($eDocument->isSheetMember() and $eDocument['sheetChanged']) {
			$h .= '<div class="util-block-danger mt-1">';
				$h .= '<p>'.AlertUi::getError('Document::sheetChanged', []).'</p>';
				$h .= '<div class="flex-buttons">'.$this->getRedeposit($eDocument).'</div>';
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * La vérification d'une feuille AmapJ importée par adhérent : la date, le fichier, le choix, les articles
	 * de la feuille, dont les produits valent pour tous les adhérents, puis la vente de chaque adhérent. Aucun
	 * client n'est demandé à la feuille, chaque adhérent a le sien.
	 */
	protected function getVerifySheet(Document $eDocument): string {

		Document::setQuickAttribute('structure', \structure\Structure::getConnected()['id']);

		$date = ($eDocument['date'] === NULL) ?
			'<span class="util-empty">'.s("À choisir").'</span>' :
			\util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE);

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Date de vente").'</dt>';
				$h .= '<dd>'.$eDocument->quick('date', $date).'</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		$h .= $this->getFiles($eDocument);
		$h .= $this->getSheetChoice($eDocument);

		if($eDocument['control']['amountGap'] !== NULL) {
			$h .= $this->getGaps($eDocument);
		}

		$h .= new LineUi()->getTable($eDocument);
		$h .= $this->getSheetMembers($eDocument);

		$form = new \util\FormUi();

		$h .= $form->openAjax(self::route('/external/document:importSheet'), ['id' => 'document-import', 'method' => 'get', 'data-ajax-class' => 'Ajax.Query']);
			$h .= $form->hidden('id', $eDocument);
		$h .= $form->close();

		$h .= '<div class="mt-2" id="external-document-summary">'.$this->getSummary($eDocument).'</div>';
		$h .= $this->getEnd($eDocument);
		$h .= $this->getBar($eDocument);

		return $h;

	}

	/**
	 * La vente de chaque adhérent : son nom et ses produits lus sur la feuille, le client qui la recevra,
	 * son montant et ce qu'il en reste à faire. Le client d'un adhérent à importer se change dans sa cellule.
	 */
	protected function getSheetMembers(Document $eDocument): string {

		$cMember = $eDocument['cMember'];

		if($cMember->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("Adhérents").' '.\main\DesignUi::getCounter($cMember->count()), class: 'mt-2');

		$h .= '<div class="stick-xs">';
			$h .= '<table class="tr-even util-table-stack util-list-cards external-line-table">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Sur la feuille").'</th>';
						$h .= '<th>'.s("Client").'</th>';
						$h .= '<th class="text-end">'.s("Montant").' <span class="util-annotation">'.s("TTC").'</span></th>';
						$h .= '<th class="hide-sm-down">'.s("État").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					foreach($cMember as $eMember) {
						$h .= $this->getSheetMember($eMember);
					}
				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getSheetMember(Document $eMember): string {

		$products = $eMember['cLine']->makeArray(fn(Line $eLine) => \util\TextUi::number($eLine['quantity'], NULL).' '.encode($eLine['label']));

		$eCustomer = $eMember['eCustomerSheet'];

		$customer = $eCustomer->empty() ?
			'<span class="badge badge-info">'.s("Client à créer").'</span>' :
			encode($eCustomer->getName());

		$h = '<tr class="external-line">';

			$h .= '<td class="util-list-subject">';
				$h .= encode($eMember['buyer']['name'] ?? '').'<span class="external-line-detail">'.implode(', ', $products).'</span>';
				$h .= '<span class="external-line-detail hide-md-up">'.$this->getSheetMemberState($eMember).'</span>'; // Jumeau de la colonne de l'état, absente de la carte du téléphone : il passe sous le nom, comme la quantité d'une ligne de ticket, et le CSS ne fait pas passer une cellule sous le contenu d'une autre
			$h .= '</td>';

			$h .= '<td>';
				if($eMember['sheetState'] === SheetLib::TODO) {
					$h .= $eMember->quick('customer', $customer);
				} else {
					$h .= '<a href="'.\selling\CustomerUi::url($eCustomer).'">'.$customer.'</a>';
				}
			$h .= '</td>';

			$h .= '<td class="text-end external-line-amount">'.\util\TextUi::money($eMember['amount']).'</td>';

			$h .= '<td class="hide-sm-down">'.$this->getSheetMemberState($eMember).'</td>';

		$h .= '</tr>';

		return $h;

	}

	// L'état de l'adhérent, avec le lien vers la vente qui le retient
	protected function getSheetMemberState(Document $eMember): string {

		$h = match($eMember['sheetState']) {
			SheetLib::TODO => '<span class="badge badge-info">'.s("À importer").'</span>',
			SheetLib::IMPORTED => '<span class="badge badge-neutral">'.s("Déjà importé").'</span>',
			SheetLib::CANCELED => '<span class="badge badge-neutral">'.s("Vente annulée").'</span>',
		};

		if($eMember['eSaleSheet']->notEmpty()) {
			$h .= '<span class="external-line-detail"><a href="'.\selling\SaleUi::url($eMember['eSaleSheet']).'">'.s("vente n°{value}", $eMember['eSaleSheet']['document']).'</a></span>';
		}

		return $h;

	}

	// Ce qui retient l'import d'une feuille par adhérent, comme `getWaitingOrder()` sans le client de la feuille
	protected function getWaitingSheet(Document $eDocument): ?string {

		if($eDocument['date'] === NULL) {
			return s("Choisissez d'abord la date de vente");
		}

		if($this->isSheetImported($eDocument)) {
			return s("La vente de chaque adhérent est déjà importée");
		}

		// Le bouton reste ouvert pour que l'import dise son refus : ce qui retient les lignes n'a plus de geste ici
		if($eDocument->offsetExists('sheetChanged') and $eDocument['sheetChanged']) {
			return NULL;
		}

		if($eDocument['cLine']->empty()) {
			return s("La feuille ne porte aucun article");
		}

		$states = $eDocument['states'];

		if($states['error'] + $states['todo'] > 0) {
			return $this->getWaitingLines($states);
		}

		if($eDocument['control']['quantityMissing'] !== []) {
			return $this->getQuantityMissing($eDocument);
		}

		if(in_array($eDocument['control']['amountGap'], [NULL, 0.0], TRUE) === FALSE) {
			return s("Le montant total des articles n'est pas égal au montant total du document");
		}

		return NULL;

	}

	// Une feuille par adhérent dont aucun adhérent ne reste à importer ; la liste des ventes à importer ne pose pas les adhérents
	protected function isSheetImported(Document $eDocument): bool {

		return (
			($eDocument['sheetMode'] ?? NULL) === SheetMapping::MEMBER and
			$eDocument->offsetExists('cMember') and
			$eDocument['cMember']->notEmpty() and
			$eDocument['cMember']->find(fn(Document $eMember) => $eMember['sheetState'] === SheetLib::TODO)->empty()
		);

	}

	// Les ventes que l'import créera : celles des adhérents qui restent à importer
	protected function getSheetTodo(Document $eDocument): \Collection {
		return $eDocument['cMember']->find(fn(Document $eMember) => $eMember['sheetState'] === SheetLib::TODO);
	}

	protected function getSummarySheet(Document $eDocument): string {

		$cMemberTodo = $this->getSheetTodo($eDocument);
		$creates = $cMemberTodo->find(fn(Document $eMember) => $eMember['eCustomerSheet']->empty())->count();

		$h = '<div class="util-block">';

			$h .= \main\DesignUi::getBasketHead(s("Import"), \Asset::icon('receipt'));
			$h .= \main\DesignUi::getBasketRow('<b>'.s("Ventes").'</b>', ($cMemberTodo->count() === $eDocument['cMember']->count()) ? $cMemberTodo->count() : s("{todo} sur {total}", ['todo' => $cMemberTodo->count(), 'total' => $eDocument['cMember']->count()]));

			if($creates > 0) {
				$h .= \main\DesignUi::getBasketRow('<b>'.s("Clients à créer").'</b>', $creates);
			}

			$h .= \main\DesignUi::getBasketRow(s("Total TTC"), \util\TextUi::money($cMemberTodo->sum('amount')), total: TRUE);

			if($this->getWaiting($eDocument) === NULL) {
				$h .= '<div class="hide-md-down mt-1">';
					$h .= '<button type="submit" form="document-import" class="btn btn-primary btn-lg">'.p("Importer la vente", "Importer les {value} ventes", $cMemberTodo->count()).'</button>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une feuille importée par adhérent n'a pas de vente à elle : la page liste la vente de chacun.
	 */
	protected function getImportedSheet(Document $eDocument): string {

		$h = '<div class="util-block-info">';
			$h .= p("Cette feuille a été importée en une vente.", "Cette feuille a été importée en {value} ventes, une par adhérent.", $eDocument['cMember']->count());
		$h .= '</div>';

		$h .= $this->getFiles($eDocument);

		$h .= \main\DesignUi::getTitle('h3', s("Adhérents").' '.\main\DesignUi::getCounter($eDocument['cMember']->count()), class: 'mt-2');

			$h .= '<div class="stick-xs">';
				$h .= '<table class="tr-even util-table-stack util-list-cards external-line-table">';
					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Sur la feuille").'</th>';
							$h .= '<th>'.s("Vente").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';
					$h .= '<tbody>';
						foreach($eDocument['cMember'] as $eMember) {
							$h .= '<tr>';
								$h .= '<td class="util-list-subject">'.encode($eMember['buyer']['name'] ?? '').'</td>';
								$h .= '<td>';
									if($eMember['sale']->empty() or $eMember['sale']->offsetExists('document') === FALSE) {
										$h .= '<span class="util-empty">'.s("Vente supprimée").'</span>';
									} else {
										$h .= '<a href="'.\selling\SaleUi::url($eMember['sale']).'">'.s("vente n°{value}", $eMember['sale']['document']).'</a>';
										$h .= ' '.encode($eMember['sale']['customer']->getName());
									}
								$h .= '</td>';
							$h .= '</tr>';
						}
					$h .= '</tbody>';
				$h .= '</table>';
			$h .= '</div>';

		$h .= new LineUi()->getImported($eDocument);

		return $h;

	}

	/**
	 * La pesée de l'import par adhérent, sur le modèle de celle d'une commande (`importOrder()`) : les ventes
	 * créées, et les clients créés au nom lu sur la feuille.
	 */
	public function importSheet(Document $eDocument): \Panel {

		$cMemberTodo = $this->getSheetTodo($eDocument);
		$creates = $cMemberTodo->find(fn(Document $eMember) => $eMember['eCustomerSheet']->empty())->count();

		$date = \util\DateUi::numeric($eDocument['date'], \util\DateUi::DATE);

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eDocument);

		$h .= '<h3>'.s("Récapitulatif").'</h3>';

		$h .= '<dl class="util-presentation util-presentation-2">';
			$h .= '<dt>'.s("Date de vente").'</dt><dd>'.$date.'</dd>';
			$h .= '<dt>'.s("Ventes").'</dt><dd>'.$cMemberTodo->count().'</dd>';
			$h .= '<dt>'.s("Montant total TTC").'</dt><dd>'.\util\TextUi::money($cMemberTodo->sum('amount')).'</dd>';
		$h .= '</dl>';

		$consequences = [
			[
				'icon' => 'basket',
				'text' => p("<b>La vente du {date}</b> sera créée et confirmée, et restera à livrer et à régler. Vous pourrez ensuite la modifier comme toute vente.", "<b>{value} ventes du {date}</b>, une par adhérent, seront créées et confirmées, et resteront à livrer et à régler. Vous pourrez ensuite les modifier comme toute vente.", $cMemberTodo->count(), ['date' => $date])
			]
		];

		if($creates > 0) {
			$consequences[] = [
				'icon' => 'person-plus',
				'text' => p("<b>{value} client</b> sera créé, au nom lu sur la feuille.", "<b>{value} clients</b> seront créés, au nom lu sur la feuille.", $creates)
			];
		}

		$title = p("Importer la vente du {date}", "Importer {value} ventes du {date}", $cMemberTodo->count(), ['date' => $date]);

		$h .= '<div class="mt-2">';
			$h .= \main\DesignUi::getWeigh('info', 'upload', $title, NULL, $consequences, [], NULL);
		$h .= '</div>';

		$h .= '<div class="mt-2">'.$form->submit(p("Importer la vente", "Importer les {value} ventes", $cMemberTodo->count())).'</div>';

		return new \Panel(
			id: 'panel-document-import',
			title: s("Importer la feuille"),
			dialogOpen: $form->openAjax(self::route('/external/document:doImportSheet'), ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Document::model()->describer($property, [
			'type' => s("Type de document"),
			'refusal' => s("Refus"),
			'customer' => s("Client"),
			'date' => s("Date de vente"),
			'files' => s("Fichiers du document"),
			'pricing' => s("Prix de la vente"),
		]);

		switch($property) {

			case 'type' :
				$d->values = [
					Document::BALANCE => s("Ticket de balance"),
					Document::INVOICE => s("Facture"),
					Document::RECEIPT => s("Ticket de caisse"),
					Document::ORDER => s("Commande"),
					Document::OTHER => s("Autre document"),
				];
				break;

			case 'pricing' :
				$d->values = [
					Document::DOCUMENT => s("Garder les prix du document"),
					Document::CATALOG => s("Appliquer les prix du catalogue"),
				];
				$d->field = 'select';
				$d->attributes['required'] = TRUE;
				break;

			case 'refusal' :
				$d->values = [
					Document::SEVERAL => s("Plusieurs ventes"),
					Document::PHOTO_INVOICE => s("Photo de facture"),
					Document::PURCHASE => s("Facture d'achat"),
					Document::DRAFT => s("Facture provisoire"),
					Document::QUOTE => s("Devis"),
					Document::SPECIMEN => s("Spécimen"),
					Document::CREDIT_NOTE => s("Avoir"),
					Document::DEPOSIT => s("Acompte"),
					Document::NOT_CLOSED => s("Non définitif"),
					Document::SHEET => s("Autre fichier Excel"),
					Document::SHEETS => s("Plusieurs dates"),
					Document::SHEET_GAP => s("Totaux faux"),
				];
				break;

			case 'customer' :
				$d->autocompleteBody = fn(\util\FormUi $form, Document $e) => [
					'structure' => \structure\Structure::getConnected()['id'],
					'new' => TRUE
				];
				new \selling\CustomerUi()->query($d);
				break;

		}

		return $d;

	}

}
?>
