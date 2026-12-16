<?php
namespace preaccounting;

Class SaleUi {

	public function __construct() {
		\Asset::css('preaccounting', 'import.css');
		\Asset::css('preaccounting', 'invoicing.css');
		\Asset::js('preaccounting', 'import.js');
	}

	public function summary(int $nPayment, int $nCash, int $nWallet): string {

		$payment = p("{value} paiement", "{value} paiements", $nPayment);
		$cash = p("{value} opération de caisse", "{value} opérations de caisse", $nCash);
		$wallet = p("{value} opération de cagnotte", "{value} opérations de cagnotte", $nWallet);

		if($nPayment > 0 and $nCash > 0 and $nWallet > 0) {
			return s("{payment}, {cash} et {wallet}", ['payment' => $payment, 'cash' => $cash, 'wallet' => $wallet]);
		}

		if($nPayment > 0 and $nCash > 0) {
			return s("{payment} et {cash}", ['payment' => $payment, 'cash' => $cash]);
		}

		if($nPayment > 0 and $nWallet > 0) {
			return s("{payment} et {wallet}", ['payment' => $payment, 'wallet' => $wallet]);
		}

		if($nCash > 0 and $nWallet > 0) {
			return s("{cash} et {wallet}", ['cash' => $cash, 'wallet' => $wallet]);
		}

		if($nPayment > 0) {
			return $payment;
		}

		if($nCash > 0) {
			return $cash;
		}

		if($nWallet > 0) {
			return $wallet;
		}

	}

	/**
	 * L'étape d'import de l'écran des ventes, que le choix d'un compte repeint en entier.
	 */
	public function getImport(\structure\Structure $eStructure, \Collection $cOperation, \Collection $cDocument, string $from, string $type, int $step, int $nImportable, array $sections, \cash\Register $eRegister = new \cash\Register()): string {

		$h = '<div id="preaccounting-sale-import">';

			// Avec des documents, la liste numérote elle-même ses deux temps
			if($step > 1 and $cDocument->empty()) {

				$stepTitle = match($type) {
					'invoice' => s("Importer les factures de vente"),
					'sale' => s("Importer les ventes"),
					'cash' => s("Importer les opérations du cahier"),
					'wallet' => s("Importer les cagnottes"),
				};

				$h .= '<h3>'.\Asset::icon($step.'-circle-fill').' '.$stepTitle.'</h3>';

			}

			$h .= $this->list($eStructure, $cOperation, $from, $type, $nImportable, $sections, cDocument: $cDocument, step: $step, eRegister: $eRegister);

		$h .= '</div>';

		return $h;

	}

	/**
	 * @param string $type Ce que l'import écrira. Il ne se lit pas dans l'URL : l'écran des achats
	 *                     n'en pose aucun, et un type vide commitait une transaction sans rien faire.
	 *                     ⚠️ Depuis la fusion, l'URL des ventes ne le porte plus non plus sous sa
	 *                     forme utile — `type=invoicing` y désigne le même écran que `type=invoice`,
	 *                     et le relire ici ferait poster au bouton la moitié de ce qu'il affiche.
	 * @param array $sections Ce que chaque section dit à la place de sa liste (ImportLib::getSectionsBlocked()).
	 * @param string $url La route qui écrit, propre à chaque écran.
	 * @param string $direction Le sens commercial de l'écran, qui nomme la colonne du tiers. Il se
	 *                          passe et ne se devine pas : la même liste sert les ventes et les
	 *                          achats, et le contenu ne dit pas lequel — un mois d'achats sans ligne
	 *                          rendrait « Client » aussi bien qu'un mois de ventes.
	 */
	public function list(\structure\Structure $eStructure, \Collection $cOperation, string $from, string $type, int $nImportable, array $sections, string $url = '/preaccounting/sale:doImport', string $direction = \invoicing\Invoicing::OUT, \Collection $cDocument = new \Collection(), int $step = 1, \cash\Register $eRegister = new \cash\Register()): string {

		if($cOperation->empty() and $cDocument->empty()) {
			return '<div class="util-empty">'.s("Il n'y a aucune opération à importer.").'</div>';
		}

		$nPayment = $cOperation->find(fn($e) => $e instanceof \payment\Payment)->count();
		$nCash = $cOperation->find(fn($e) => $e instanceof \cash\Cash)->count();
		$nWallet = $cOperation->find(fn($e) => $e instanceof \payment\Wallet)->count();
		$nCashflow = $cOperation->find(fn($e) => $e instanceof \bank\Cashflow)->count();

		$hasPaymentMethod = ($type !== 'bank');

		if($nPayment === 0 and $nCash === 0 and $nWallet === 0 and $nCashflow === 0 and $cDocument->empty()) {

			return '<div class="util-empty">'.s("Vous êtes à jour de vos imports !").'</div>';

		}

		$h = '';

		// À l'engagement, le mois se lit en deux temps, numérotés à la suite des étapes qui précèdent :
		// les documents, qui n'ont pas de règlement, puis les règlements
		if($cDocument->notEmpty()) {

			$documentsTitle = match($type) {
				'invoice' => s("Les factures du mois"),
				'sale' => s("Les ventes du mois"),
				'invoicing' => s("Les factures reçues du mois"),
			};

			$h .= '<h3'.(($step > 1) ? ' class="mt-2"' : '').'>'.\Asset::icon($step.'-circle-fill').' '.$documentsTitle.\financialYear\FinancialYearUi::getAccrualBeta().'</h3>';

			$h .= '<div id="preaccounting-import-documents">'.$this->getDocuments($eStructure, $cDocument, $type, $direction, $step, $sections).'</div>';

		}

		$h .= '<div id="preaccounting-import-operations">'.$this->getOperations($eStructure, $cOperation, $cDocument, $direction, $hasPaymentMethod, $step, $sections).'</div>';

		$h .= '<div id="preaccounting-import-footer" class="preaccounting-import-footer">'.$this->getFooter($eStructure, $from, $type, $nImportable, $sections, $url, $eRegister).'</div>';

		return $h;

	}

	/**
	 * La section des documents, sous son titre. Son contenant se repeint quand un geste la fait passer de sa
	 * phrase à sa liste ou l'inverse (ImportLib::getSectionsChanged()).
	 */
	public function getDocuments(\structure\Structure $eStructure, \Collection $cDocument, string $type, string $direction, int $step, array $sections): string {

		// Un compte manquant se paramètre à l'étape qui précède. Un compte qu'aucun article ne porte, celui
		// de la TVA par exemple, n'a pas d'étape : les documents ouvrent alors l'écran, et la phrase ne
		// renvoie à rien.
		if($sections['documents']) {

			if($step > 1) {
				$text = match($type) {
					'invoice', 'invoicing' => s("Aucune facture ne peut être importée tant que les comptes en {step} ne sont pas paramétrés.", ['step' => \Asset::icon(($step - 1).'-circle-fill')]),
					'sale' => s("Aucune vente ne peut être importée tant que les comptes en {step} ne sont pas paramétrés.", ['step' => \Asset::icon(($step - 1).'-circle-fill')]),
				};
			} else {
				$text = match($type) {
					'invoice', 'invoicing' => s("Aucune facture ne peut être importée tant que tous ses numéros de compte ne sont pas paramétrés."),
					'sale' => s("Aucune vente ne peut être importée tant que tous ses numéros de compte ne sont pas paramétrés."),
				};
			}

			return '<div class="util-empty">'.$text.'</div>';

		}

		return $this->getTable($eStructure, $cDocument, $direction, hasPaymentMethod: FALSE);

	}

	/**
	 * La section des règlements, avec son titre à l'engagement, où elle suit celle des documents. Son
	 * contenant reste sur l'écran quand elle disparaît, pour qu'un geste puisse la faire revenir
	 * (ImportLib::getSectionsChanged()).
	 */
	public function getOperations(\structure\Structure $eStructure, \Collection $cOperation, \Collection $cDocument, string $direction, bool $hasPaymentMethod, int $step, array $sections): string {

		if($sections['operations']) {
			return '';
		}

		$h = '';

		if($cDocument->notEmpty()) {

			$h .= '<h3 class="mt-2">'.\Asset::icon(($step + 1).'-circle-fill').' '.s("Les règlements rapprochés").'</h3>';

			if($cOperation->empty()) {
				return $h.'<div class="util-empty">'.s("Aucun règlement rapproché ce mois.").'</div>';
			}

		}

		if($sections['waiting'] !== NULL) {
			$h .= '<div class="util-empty">'.$this->getWaitingSentence($eStructure, $sections['waiting']).'</div>';
		} else if($cOperation->notEmpty()) {
			$h .= $this->getTable($eStructure, $cOperation, $direction, $hasPaymentMethod, documentStep: self::getDocumentStep($step, $sections));
		}

		return $h;

	}

	/**
	 * L'étape où se règle le problème d'un document qui retient son règlement : la section des documents
	 * quand elle montre sa liste, celle des comptes quand sa phrase la remplace, aucun document n'y étant
	 * plus affiché.
	 */
	public static function getDocumentStep(int $step, array $sections): int {

		return $sections['documents'] ? $step - 1 : $step;

	}

	// Le mois d'une date, précédé de « de » élidé devant une voyelle : « d'août », « de septembre »
	public static function getMonthOf(string $date): string {

		$month = (int)mb_substr($date, 5, 2);
		$name = \util\DateUi::getMonthName($month);

		return match($month) {
			4, 8, 10 => s("d'{value}", $name),
			1, 2, 3, 5, 6, 7, 9, 11, 12 => s("de {value}", $name),
		};

	}

	private static function getCloseUrl(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		return \structure\StructureUi::urlConnected('/financialYear/:close', $eStructure).'&id='.$eFinancialYear['id'];

	}

	// Tous les règlements attendent les documents d'un même mois, ou la clôture d'un même exercice : l'écran qui les libère, dans la phrase
	private function getWaitingSentence(\structure\Structure $eStructure, array $waiting): string {

		if($waiting['type'] === 'closing') {
			return s("Clôturez <link>l'exercice {year}</link> pour pouvoir importer les règlements.", [
				'year' => \financialYear\FinancialYearUi::getYear($waiting['eFinancialYear']),
				'link' => '<a href="'.self::getCloseUrl($eStructure, $waiting['eFinancialYear']).'">',
			]);
		}

		$of = self::getMonthOf($waiting['date']);

		$link = '<a href="'.$this->getDocumentMonthUrl($eStructure, $waiting['eFinancialYear'], $waiting['type'], $waiting['date']).'">';

		return match($waiting['type']) {
			'invoice', 'invoicing' => s("Importez <link>les factures {month}</link> pour pouvoir importer les règlements.", ['month' => $of, 'link' => $link]),
			'sale' => s("Importez <link>les ventes {month}</link> pour pouvoir importer les règlements.", ['month' => $of, 'link' => $link]),
		};

	}

	/**
	 * Le pied de la liste : les opérations écartées qui ont un point à corriger, et le geste qui écrit
	 * les autres. Son contenant se repeint quand un geste de l'écran change ce que l'import écrira.
	 */
	public function getFooter(\structure\Structure $eStructure, string $from, string $type, int $nImportable, array $sections, string $url, \cash\Register $eRegister = new \cash\Register()): string {

		if($this->canImport($eStructure) === FALSE) {
			return '';
		}

		$h = '';

		// Une section qui porte sa phrase dit déjà pourquoi rien n'entre, et une opération qui attend une
		// étape la nomme sur sa ligne : le pied ne compte que les points à corriger
		$nFixable = $sections['nFixable'];

		if($nFixable > 0 and $sections['sentence'] === FALSE) {
			$content = '';

			// À côté d'une opération qui attend une étape, ni « les autres seront importées » ni « l'opération de ce mois » ne sont vrais
			if($sections['nAwaiting'] > 0 and $eStructure['eFinancialYear']->isCashReceipts()) {
				$content .= p(
					"<b>Une opération</b> signalée ci-dessus ne pourra pas être importée. Corrigez le point signalé pour l'inscrire dans votre livre des recettes.",
					"<b>{value} opérations</b> signalées ci-dessus ne pourront pas être importées. Corrigez les points signalés pour les inscrire dans votre livre des recettes.",
					$nFixable
				);
			} else if($sections['nAwaiting'] > 0) {
				$content .= p(
					"<b>Une opération</b> signalée ci-dessus ne pourra pas être importée. Corrigez le point signalé pour l'intégrer à votre comptabilité.",
					"<b>{value} opérations</b> signalées ci-dessus ne pourront pas être importées. Corrigez les points signalés pour les intégrer à votre comptabilité.",
					$nFixable
				);
			} else if($nImportable === 0 and $eStructure['eFinancialYear']->isCashReceipts()) {
				$content .= p(
					"L'opération de ce mois ne peut pas être importée en l'état. Corrigez le point signalé pour pouvoir l'inscrire dans votre livre des recettes.",
					"Aucune des <b>{value} opérations</b> de ce mois ne peut être importée en l'état. Corrigez les points signalés pour pouvoir les inscrire dans votre livre des recettes.",
					$nFixable
				);
			} else if($nImportable === 0) {
				$content .= p(
					"L'opération de ce mois ne peut pas être importée en l'état. Corrigez le point signalé pour pouvoir l'intégrer à votre comptabilité.",
					"Aucune des <b>{value} opérations</b> de ce mois ne peut être importée en l'état. Corrigez les points signalés pour pouvoir les intégrer à votre comptabilité.",
					$nFixable
				);
			} else if($eStructure['eFinancialYear']->isCashReceipts()) {
				$content .= p(
					"<b>Une opération</b> signalée ci-dessus ne pourra pas être importée et sera ignorée. Corrigez le point signalé pour l'inscrire dans votre livre des recettes, les autres opérations seront importées normalement.",
					"<b>{value} opérations</b> signalées ci-dessus ne pourront pas être importées et seront ignorées. Corrigez les points signalés pour les inscrire dans votre livre des recettes, les autres opérations seront importées normalement.",
					$nFixable
				);
			} else {
				$content .= p(
					"<b>Une opération</b> signalée ci-dessus ne pourra pas être importée et sera ignorée. Corrigez le point signalé pour l'intégrer à votre comptabilité, les autres opérations seront importées normalement.",
					"<b>{value} opérations</b> signalées ci-dessus ne pourront pas être importées et seront ignorées. Corrigez les points signalés pour les intégrer à votre comptabilité, les autres opérations seront importées normalement.",
					$nFixable
				);
			}

			$h .= \main\DesignUi::getCallout('warning', $content);
		}

		// Rien à importer : le bouton lancerait un import qui n'écrirait aucune écriture
		if($nImportable === 0) {
			return $h;
		}

		$h .= '<div class="hide-sm-down">'.$this->getGenerate($eStructure, $from, $type, $nImportable, $url, $eRegister, 'btn btn-xl btn-primary').'</div>';

		// Au téléphone, chaque opération prend plusieurs lignes et la liste éloigne le geste du titre :
		// la barre le garde sous la main pendant le défilement
		$h .= '<div class="util-basket-bar hide-md-up">';
			$h .= '<div>';
				$h .= '<b>'.p("{value} opération", "{value} opérations", $nImportable).'</b><br/>';
				$h .= \util\DateUi::textual($from, \util\DateUi::MONTH_YEAR);
			$h .= '</div>';
			$h .= $this->getGenerate($eStructure, $from, $type, $nImportable, $url, $eRegister, 'btn btn-primary');
		$h .= '</div>';

		return $h;

	}

	private function canImport(\structure\Structure $eStructure): bool {

		return (
			$eStructure->canManageAccounting() and
			$eStructure['eFinancialYear']->acceptAccountingWrite()
		);

	}

	/**
	 * Le geste qui écrit les opérations du mois, à droite du titre de page et sous la liste. Il ne
	 * s'affiche que s'il écrirait quelque chose.
	 *
	 * Sa classe par défaut est celle du geste principal de l'en-tête ; sous la liste, l'appelant
	 * passe la sienne.
	 *
	 * @param string $url La route qui écrit, propre à chaque écran.
	 */
	public function getGenerate(\structure\Structure $eStructure, string $from, string $type, int $nImportable, string $url = '/preaccounting/sale:doImport', \cash\Register $eRegister = new \cash\Register(), string $class = 'btn btn-secondary'): string {

		if($this->canImport($eStructure) === FALSE or $nImportable === 0) {
			return '';
		}

		$attributes = ['class' => $class];
		$attributes['data-ajax'] = \structure\StructureUi::urlConnected($url);
		$attributes['post-from'] = $from;
		$attributes['post-type'] = $type;
		if($eRegister->notEmpty()) {
			$attributes['post-register'] = $eRegister['id'];
		}
		$attributes['data-waiter'] = s("Import en cours...");
		$attributes['data-confirm'] = s("L'import est définitif ! Confirmez-vous cette action ?");

		return '<a '.attrs($attributes).'>'.p("Importer l'opération", "Importer les {value} opérations", $nImportable).'</a>';

	}

	/**
	 * Le tableau d'une liste d'opérations.
	 */
	public function getTable(\structure\Structure $eStructure, \Collection $cOperation, string $direction, bool $hasPaymentMethod, int $documentStep = 0): string {

		return $this->getTableGroups($eStructure, ['' => $cOperation], $direction, $hasPaymentMethod, $documentStep);

	}

	/**
	 * Plusieurs listes sous les mêmes intitulés, chacune ouverte par son intertitre : un intitulé vide
	 * n'en pose pas.
	 *
	 * @param array<string, \Collection> $groups les opérations, par intertitre
	 */
	public function getTableGroups(\structure\Structure $eStructure, array $groups, string $direction, bool $hasPaymentMethod, int $documentStep = 0): string {

		$cOperation = first($groups);

		$h = '<div class="util-table util-table-even util-table-hover util-table-sticky preaccounting-import-list">';

			$h .= '<div class="util-table-head util-table-groups">';
				$h .= '<div class="preaccounting-import-list-entries">'.s("Écritures").'</div>';
			$h .= '</div>';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="preaccounting-import-list-date text-center">';
					// L'intitulé garde la place de l'interrupteur de chaque ligne, pour rester au-dessus des dates
					if($cOperation->first() instanceof \bank\Cashflow and $cOperation->first()['isDeclinable']) {
						$h .= '<div class="preaccounting-bank-date">'.BankUi::getSwitchPlaceholder().s("Date").'</div>';
					} else {
						$h .= s("Date");
					}
				$h .= '</div>';
				$h .= '<div class="preaccounting-import-list-customer">';
				if($cOperation->first() instanceof \cash\Cash) {
					$h .= s("Libellé");
				} else if($cOperation->first() instanceof \bank\Cashflow) {
					$h .= s("Tiers");
				} else if($direction === \invoicing\Invoicing::IN) {
					$h .= s("Fournisseur");
				} else {
					$h .= s("Client");
				}
				$h .= '</div>';
				// Une opération bancaire n'a pas de document : son libellé tient la place de la référence
				$h .= '<div class="preaccounting-import-list-reference">'.(($cOperation->first() instanceof \bank\Cashflow) ? s("Libellé") : s("Référence")).'</div>';
				$h .= '<div class="preaccounting-import-list-amount text-end t-highlight">'.s("Montant").'</div>';
				$h .= '<div class="preaccounting-import-list-account text-center">'.s("Numéro de compte").'</div>';
				$h .= '<div class="preaccounting-import-list-entry text-end t-highlight">'.s("Montant").'</div>';
				$h .= '<div class="preaccounting-import-list-direction text-center">'.($eStructure['eFinancialYear']->isCashReceipts() ? s("Sens") : s("D/C")).'</div>';
				if($hasPaymentMethod) {
					$h .= '<div class="preaccounting-import-list-payment">'.s("Paiement").'</div>';
				}
			$h .= '</div>';

			foreach($groups as $title => $cOperationGroup) {

				if($title !== '') {
					$h .= '<div class="util-table-title">'.$title.'</div>';
				}

				foreach($cOperationGroup as $eElement) {
					$h .= $this->getTableRow($eStructure, $eElement, $hasPaymentMethod, $documentStep);
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une opération et les écritures qu'elle donnera. Un geste qui change ces écritures repeint son rang, que
	 * l'identifiant retrouve parmi les opérations de toutes les sources.
	 */
	public function getTableRow(\structure\Structure $eStructure, \Element $eElement, bool $hasPaymentMethod, int $documentStep = 0): string {

		$operations = $eElement['operations'];

		[$reference, $amount, $date, $customer] = $this->computeReferenceAmountDateCustomer($eElement, $eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'], $eStructure['eFinancialYear']->isCashReceipts(), $eStructure['eFinancialYear']->isAccrualEnabled() === FALSE);

		$ignoredReason = $eElement['ignoredReason'];

		// Attendre l'import de son document ou la clôture de son exercice est une étape, que l'utilisateur franchit par ce geste : les autres raisons disent une anomalie à corriger
		$isWaiting = in_array($ignoredReason, \preaccounting\ImportLib::IGNORED_AWAITING_STEP, TRUE);

		$rowClass = 'util-table-row';

		if($ignoredReason !== NULL) {
			$rowClass .= ' preaccounting-import-ignored'.($isWaiting ? ' preaccounting-import-ignored-todo' : '');
		}

		$h = '<div class="'.$rowClass.'" id="'.self::getTableRowId($eElement).'">';

			$h .= '<div class="preaccounting-import-list-date text-center">';
				if($eElement instanceof \bank\Cashflow and $eElement['isDeclinable']) {
					$h .= '<div class="preaccounting-bank-date">'.new BankUi()->getSwitch($eStructure, $eElement, mb_substr($eElement['date'], 0, 7).'-01').\util\DateUi::numeric($date).'</div>';
				} else {
					$h .= \util\DateUi::numeric($date);
				}
			$h .= '</div>';
			// Un libellé de paiement porte parfois un identifiant sans espace (Stripe) : il passe à la ligne plutôt que de
			// pousser sa colonne
			$h .= '<div class="preaccounting-import-list-customer text-break">'.$customer.'</div>';

			$h .= '<div class="preaccounting-import-list-reference">';
				$h .= $reference;
				$h .= $this->getDeadInvoicingStatus($eElement);
				if($eElement instanceof \payment\Payment) {
					$h .= $this->getRemaining($eElement);
				}
				if($ignoredReason !== NULL) {
					$h .= '<div class="preaccounting-import-ignored-reason">';
						$h .= \Asset::icon($isWaiting ? 'exclamation-circle-fill' : 'exclamation-triangle-fill').' '.$this->getIgnoredReasonText($ignoredReason, $eElement, $eStructure, $documentStep);
					$h .= '</div>';
				}
			$h .= '</div>';

			// Au téléphone, le chevron est le lien qui couvre la carte et ouvre sa feuille (PreaccountingImport, import.js),
			// au doigt comme au clavier, à la manière d'un rang de Rapprocher ; le bureau le masque. Son nom, que seul un
			// lecteur d'écran lit, suit le montant dans l'ordre de lecture : il nomme l'opération par sa référence, que la
			// feuille prend pour titre (le texte de son premier lien, sans les mentions qui le suivent), et par sa date,
			// un libellé de banque pouvant revenir d'un jour à l'autre
			$name = (preg_match('/<a\b[^>]*>(.*?)<\/a>/s', $reference, $match) === 1) ? trim(strip_tags($match[1])) : trim(strip_tags($reference));

			$h .= '<div class="preaccounting-import-list-amount text-end t-highlight">'.$amount;
				$h .= '<a href="#preaccounting-import-sheet" class="util-link-cover preaccounting-import-list-open">';
					$h .= \Asset::icon('chevron-right');
					$h .= '<span class="util-icon-name">'.s("Voir les écritures de {reference} du {date}", ['reference' => $name, 'date' => \util\DateUi::numeric($date)]).'</span>';
				$h .= '</a>';
			$h .= '</div>';

			$h .= '<div class="preaccounting-import-list-account text-center font-sm">';
				$accountLabels = [];
				foreach($operations as $operation) {

					if(empty($operation[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL])) {

						$accountLabel = '<div>'.$this->emptyData().'</div>';

					} else {

						$eAccount = new \account\Account(['class' => $operation[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], 'description' => $operation[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_DESCRIPTION]]);
						if($operation[FecLib::FEC_COLUMN_OPERATION_NATURE] !== NULL) {
							$operationLinked = array_find($operations, fn($op) => $op[FecLib::FEC_COLUMN_NUMBER] === (int)$operation[FecLib::FEC_COLUMN_OPERATION_NATURE]);
							$more = s(" - rattaché au compte {value}", $operationLinked[FecLib::FEC_COLUMN_ACCOUNT_LABEL]);
						} else {
							$more = '';
						}
						$accountLabel = '<div>'.new \account\AccountUi()->getTooltip($operation[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], $eAccount, $more).'</div>';
					}
					$accountLabels[] = $accountLabel;
				}
				$h .= join('', $accountLabels);
			$h .= '</div>';

			$h .= '<div class="preaccounting-import-list-entry text-end t-highlight font-sm">';
				$amounts = [];
				foreach($operations as $operation) {
					$amounts[] = \util\TextUi::money(abs($operation[\preaccounting\FecLib::FEC_COLUMN_DEVISE_AMOUNT]));
				}
				$h .= join('<br />', $amounts);
			$h .= '</div>';

			$h .= '<div class="preaccounting-import-list-direction text-center font-sm">';
				$directions = [];
				foreach($operations as $operation) {
					if($operation[\preaccounting\FecLib::FEC_COLUMN_DEBIT] !== 0.0) {
						$directions[] = $eStructure['eFinancialYear']->isCashReceipts() ? s("Sortie") : s("D");
					} else {
						$directions[] = $eStructure['eFinancialYear']->isCashReceipts() ? s("Entrée") : s("C");
					}
				}
				$h .= join('<br />', $directions);
			$h .= '</div>';

			if($hasPaymentMethod) {

				$paymentMethods = [];
				foreach($operations as $operation) {
					if(empty($operation[\preaccounting\FecLib::FEC_COLUMN_PAYMENT_METHOD])) {
						$paymentMethods[] = $this->emptyData();
					} else {
						$paymentMethods[] = encode($operation[\preaccounting\FecLib::FEC_COLUMN_PAYMENT_METHOD]);
					}
				}

				// Une opération de caisse se règle par le mode de son cahier, que la tête de l'écran nomme déjà : la
				// feuille du téléphone ne le redit pas sous chaque écriture. Un mode manquant reste dit, c'est un défaut
				$methods = array_unique(array_column($operations, \preaccounting\FecLib::FEC_COLUMN_PAYMENT_METHOD));
				$isRegisterMethod = ($eElement instanceof \cash\Cash and count($methods) === 1 and empty($methods[0]) === FALSE);

				$h .= '<div class="preaccounting-import-list-payment font-sm'.($isRegisterMethod ? ' preaccounting-import-list-payment-register' : '').'">';
					$h .= join('<br />', $paymentMethods);
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public static function getTableRowId(\Element $eElement): string {

		return 'preaccounting-import-'.str_replace('\\', '-', strtolower($eElement->getModule())).'-'.$eElement['id'];

	}

	private function getDeadInvoicingStatus(\Element $eElement): string {

		if($eElement instanceof \invoicing\Invoicing) {
			$eInvoicing = $eElement;
		} else if($eElement instanceof \payment\Payment or $eElement instanceof \cash\Cash) {
			$eInvoicing = $eElement['invoicing'];
		} else {
			return '';
		}

		if($eInvoicing->empty() or $eInvoicing->isDead() === FALSE) {
			return '';
		}

		return '<div class="mt-1">'.new \invoicing\InvoicingUi()->getStatusUpdate($eInvoicing, readonly: TRUE).'</div>';

	}

	/**
	 * Un règlement reçu ou versé avant un document daté après son exercice entre en acompte
	 * (\preaccounting\FecPaymentLib::isAdvancePayment()) : le compte, la raison, et ce qu'une livraison dans l'exercice changerait.
	 */
	private function getAdvanceText(\payment\Payment $ePayment): string {

		$eDocument = $ePayment->getElement();
		$documentDate = \util\DateUi::numeric($ePayment['advanceDocumentDate']);
		$endDate = \util\DateUi::numeric($ePayment['advanceEndDate']);

		$deliveredText = fn(string $date) => s("Ce règlement entre en acompte au compte 4191, car la vente est livrée le {date}, après l'exercice.", ['date' => \util\DateUi::numeric($date)]);

		return match($eDocument::class) {
			\selling\Sale::class => $deliveredText($ePayment['advanceDocumentDate']),
			// Livrée, la facture dit quand ; sans livraison connue, la clôture constate une vente facturée après
			// l'exercice et livrée avant sa fin (ClosingAccrualLib::getInvoicedSales())
			\selling\Invoice::class => ($eDocument['lastDeliveredAt'] !== NULL) ? $deliveredText($eDocument['lastDeliveredAt']) : s("Ce règlement entre en acompte au compte 4191, car la facture du {date} est datée après l'exercice. Si la vente est livrée au plus tard le {end}, la clôture propose de la constater en produit de l'exercice.", ['date' => $documentDate, 'end' => $endDate]),
			\invoicing\Invoicing::class => $eDocument->isBuyer()
				? s("Ce règlement entre en acompte au compte 409, car la facture du {date} est datée après l'exercice.", ['date' => $documentDate])
				: s("Ce règlement entre en acompte au compte 4191, car la facture du {date} est datée après l'exercice.", ['date' => $documentDate]),
		};

	}

	/**
	 * Ce qu'un règlement partiel laisse dû sur son document quand aucun écart n'est à écrire : le
	 * tiers le porte, le document reste ouvert (D9).
	 */
	private function getRemaining(\payment\Payment $ePayment): string {

		if($ePayment['advanceEndDate'] !== NULL) {
			return '<div class="preaccounting-import-remaining">'.$this->getAdvanceText($ePayment).'</div>';
		}

		if($ePayment['remaining'] === 0.0) {
			return '';
		}

		$amount = \util\TextUi::money($ePayment['remaining'], precision: 2);

		$text = match($ePayment['source']) {
			\payment\Payment::INVOICE, \payment\Payment::INVOICING => s("{amount} restent dus, la facture reste ouverte", ['amount' => $amount]),
			\payment\Payment::SALE => s("{amount} restent dus, la vente reste ouverte", ['amount' => $amount]),
		};

		return '<div class="preaccounting-import-remaining">'.$text.'</div>';

	}

	/**
	 * @param bool $withCashflow l'opération bancaire rapprochée se montre sous le montant du règlement : en trésorerie,
	 *  le règlement entre en comptabilité par elle, à l'engagement il solde une facture déjà écrite
	 */
	public function computeReferenceAmountDateCustomer(mixed $eElement, float $gapMax, bool $isCashReceipts, bool $withCashflow): array {

		if(
			$eElement instanceof \payment\Payment and
			in_array($eElement['source'], [\payment\Payment::SALE, \payment\Payment::INVOICE]) and
			$eElement['cashflow']->notEmpty()
		) {

			$e = $eElement->getElement();

			$date = $eElement['paidAt'];
			// Une vente de caisse n'a pas de client : c'est le marché qui la porte qui la nomme
			$eCustomer = ($e instanceof \selling\Sale) ? $e->getAccountingCustomer() : $e['customer'];

			$customer = encode($eCustomer->getName());

			if($eCustomer->notEmpty()) {
				$customer .= '<div class="util-annotation">';
					$customer .= \selling\CustomerUi::getCategory($eCustomer);
				$customer .= '</div>';
			}

			if($eElement['source'] === \payment\Payment::INVOICE) {
				$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\selling\InvoiceUi::url($e).'">';
					$reference .= encode($e['number']);
				$reference .= '</a>';
			} else if($eElement['source'] === \payment\Payment::SALE) {
				$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\selling\SaleUi::url($e).'">';
					$reference .= s("Vente n°{value}", $e['document']);
				$reference .= '</a>';
			}

			$amount = '<div>';
				$amount .= \util\TextUi::money($eElement['amountIncludingVat'], precision: 2);
			$amount .= '</div>';

			if($eElement['partial']) {
				$amount .= '<div class="badge badge-warning">'.s("Partiel").'</div> ';
			}

			if($withCashflow) {
				$amount .= $this->getCashflow($eElement);
			}

			$amount .= '<div>';
				if($eElement['accountingGap'] !== 0.0) {
					$amount .= ' '.\bank\ReconciliationUi::getAccountingGap($eElement['structure'], $eElement['accountingGap'], $gapMax);
				}
			$amount .= '</div>';

		} else if($eElement instanceof \payment\Payment and $eElement['source'] === \payment\Payment::INVOICING) {

			$eInvoicing = $eElement['invoicing'];

			$date = $eElement['paidAt'] ?? $eInvoicing['date'];

			// Le client de la facture OTF dont le règlement vient, et le tiers d'en face seulement à
			// défaut. Depuis la fusion, les deux stades d'une facture se suivent dans la même colonne :
			// la nommer tantôt par le client, tantôt par la contrepartie ferait changer de sens à la
			// colonne d'une ligne à l'autre. Le règlement porte déjà les deux liens, posés ensemble
			// par PaymentTransactionLib::associateInvoicing(), donc aucune requête de plus.
			//
			// ⚠️ L'élément délégué se teste avant d'être lu : le règlement d'un **achat** ne porte
			// aucune facture OTF, et cette liste sert aussi l'écran des achats (`purchase.v.php`).
			// Lire une colonne d'un élément vide y levait un avertissement par ligne et interrompait
			// le rendu du tableau.
			$eInvoice = $eElement['invoice'];
			$eCustomer = $eInvoice->notEmpty() ? $eInvoice['customer'] : new \selling\Customer();

			if($eCustomer->notEmpty()) {

				$customer = encode($eCustomer->getName());
				$customer .= '<div class="util-annotation">'.\selling\CustomerUi::getCategory($eCustomer).'</div>';

			} else {

				$customer = $this->getThirdParty(\invoicing\InvoicingUi::getThirdPartyCounterpart($eInvoicing));

			}

			$reference = $this->getInvoicingReference($eInvoicing);

			$amount = '<div>'.\util\TextUi::money($eElement['amountIncludingVat'], precision: 2).'</div>';

			if($withCashflow) {
				$amount .= $this->getCashflow($eElement);
			}

		} else if($eElement instanceof \payment\Payment and $eElement['methodWallet']->notEmpty()) {

			$amount = '<div>';
				$amount .= \util\TextUi::money($eElement['amountIncludingVat']);
			$amount .= '</div>';

			[$reference, , $date, $customer] = $this->computeReferenceAmountDateCustomerForWallet($eElement['methodWallet']);
			return [$reference, $amount, $date, $customer];

		} else if($eElement instanceof \payment\Wallet) {

			return [...$this->computeReferenceAmountDateCustomerForWallet($eElement)];

		} else if($eElement instanceof \bank\Cashflow) {

			return new BankUi()->getReferenceAmountDateCustomer($eElement);

		} else if($eElement instanceof \cash\Cash) {

			$date = $eElement['date'];

			switch($eElement['source']) {

				case \cash\Cash::WALLET:
					$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\selling\CustomerUi::url($eElement['wallet']['customer']).'">';
						$reference .= \payment\WalletUi::getText($eElement['wallet']['source']);
					$reference .= '</a>';
					break;

				case \cash\Cash::SELL_INVOICE:
				case \cash\Cash::SELL_SALE :
				default:
					$url = \cash\CashUi::getUrl($eElement);
					$reference = '<a class="btn btn-outline-primary btn-xs" href="'.$url.'" data-sheet-label="'.s("Voir dans le cahier").'">';
						$reference .= s("Opération n°{value}", $eElement['position']);
					$reference .= '</a>';
					break;
			}

			if($eElement['description']) {
				$customer = $eElement['description'];
			} else {
				$customer = \cash\CashUi::getText($eElement['source'], $eElement['type'], $isCashReceipts, $date);
			}

			$amount = '<div>';
				$amount .= \util\TextUi::money($eElement['amountIncludingVat']);
			$amount .= '</div>';

		} else if($eElement instanceof \selling\Invoice) {

			$date = $eElement['date'];

			$customer = encode($eElement['customer']->getName());
			$customer .= '<div class="util-annotation">';
				$customer .= \selling\CustomerUi::getCategory($eElement['customer']);
			$customer .= '</div>';

			$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\selling\InvoiceUi::url($eElement).'">';
				$reference .= encode($eElement['number']);
			$reference .= '</a>';

			$amount = '<div>'.\util\TextUi::money($eElement['priceIncludingVat'], precision: 2).'</div>';

		} else if($eElement instanceof \invoicing\Invoicing) {

			$date = $eElement['date'];

			// Le client de la facture OTF dont elle vient, et le tiers d'en face à défaut : la même
			// colonne que pour son règlement
			$eCustomer = $eElement['invoice']->notEmpty() ? $eElement['invoice']['customer'] : new \selling\Customer();

			if($eCustomer->notEmpty()) {

				$customer = encode($eCustomer->getName());
				$customer .= '<div class="util-annotation">'.\selling\CustomerUi::getCategory($eCustomer).'</div>';

			} else {

				$customer = $this->getThirdParty(\invoicing\InvoicingUi::getThirdPartyCounterpart($eElement));

			}

			$reference = $this->getInvoicingReference($eElement);

			$amount = '<div>'.\util\TextUi::money($eElement['priceIncludingVat'], precision: 2).'</div>';

		} else if($eElement instanceof \selling\Sale) {

			// À l'engagement, les ventes sans facture du mois : pas de règlement ici, c'est la vente
			// elle-même qui entre en comptabilité.
			$date = $eElement['deliveredAt'];

			$eCustomer = $eElement->getAccountingCustomer();

			$customer = encode($eCustomer->getName());
			$customer .= '<div class="util-annotation">';
				$customer .= \selling\CustomerUi::getCategory($eCustomer);
			$customer .= '</div>';

			$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\selling\SaleUi::url($eElement).'">';
				$reference .= s("Vente n°{value}", $eElement['document']);
			$reference .= '</a>';

			$amount = '<div>'.\util\TextUi::money($eElement['priceIncludingVat'], precision: 2).'</div>';

		} else {
			throw new \UnsupportedException('type not handled');
		}

		return [$reference, $amount, $date, $customer];
	}

	// Le tiers d'en face d'une facture électronique mène à sa fiche, comme dans la liste des factures
	private function getThirdParty(\thirdParty\ThirdParty $eThirdParty): string {

		if($eThirdParty->empty()) {
			return '-';
		}

		return '<a href="'.\thirdParty\ThirdPartyUi::viewUrl(\structure\Structure::getConnected(), $eThirdParty).'">'.encode(\thirdParty\ThirdPartyUi::getName($eThirdParty)).'</a>';

	}

	/**
	 * Depuis la fusion, les deux stades de la facture se suivent dans la colonne des références sous
	 * une forme rigoureusement identique, même bouton, mêmes classes, même série de numéros, et seule
	 * l'adresse du lien les sépare, donc rien pour un lecteur. Le picto est le signal que le produit
	 * emploie partout ailleurs pour cette même distinction (`Reconciliate.u.php:72`, `Cash.u.php:683`,
	 * `Cashflow.u.php:411`). Une facture masquée ne se lit pas, mais elle reste électronique.
	 */
	private function getInvoicingReference(\invoicing\Invoicing $eInvoicing): string {

		$number = \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem; margin-right: 0.5rem;']).\invoicing\InvoicingUi::getShortName($eInvoicing);

		// Le numéro vient du fournisseur, de la longueur qu'il choisit et parfois sans espace : il passe à la ligne
		// plutôt que de sortir de sa colonne
		return $eInvoicing->assertRead()
			? '<a class="btn btn-outline-primary btn-xs btn-wrap" href="'.\invoicing\InvoicingUi::url($eInvoicing).'">'.$number.'</a>'
			: '<span class="text-break">'.$number.'</span>';

	}

	/** Le montant de l'opération bancaire rapprochée d'un règlement, et le lien qui l'ouvre. */
	private function getCashflow(\payment\Payment $ePayment): string {

		if($ePayment['cashflow']->empty() or $ePayment['reconciliation']->empty()) {
			return '';
		}

		$h = \util\TextUi::money($ePayment['cashflow']['amount']);
		$h .= ' '.\bank\CashflowUi::getOperationLinkIcon($ePayment['cashflow']);

		return $h;

	}

	public function computeReferenceAmountDateCustomerForWallet(\payment\Wallet $eWallet): array {

		$date = $eWallet['payment']['paidAt'] ?? mb_substr($eWallet['createdAt'], 0, 10);

		if($eWallet['cashflow']->notEmpty()) {

			$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\structure\StructureUi::urlBankOperations($eWallet['structure']).'?id='.$eWallet['cashflow']['id'].'">';
				$reference .= \payment\WalletUi::getText($eWallet['source']);
			$reference .= '</a>';

			$amount = \util\TextUi::money($eWallet['amount']);

		} else if($eWallet['invoice']->notEmpty()) {

			$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\selling\InvoiceUi::url($eWallet['invoice']).'">';
			$reference .= \selling\InvoiceUi::getName($eWallet['invoice']);
			$reference .= '</a>';

			$amount = \selling\SaleUi::getIncludingTaxesTotal($eWallet['invoice']);

		} else if($eWallet['sale']->notEmpty()) {

			$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\selling\SaleUi::url($eWallet['sale']).'">';
				$reference .= \selling\SaleUi::getName($eWallet['sale']);
			$reference .= '</a>';

			$amount = \selling\SaleUi::getIncludingTaxesTotal($eWallet['sale']);

		} else {

			$reference = '<a class="btn btn-outline-primary btn-xs" href="'.\selling\CustomerUi::url($eWallet['customer']).'">';
				$reference .= \payment\WalletUi::getText($eWallet['source']);
			$reference .= '</a>';

			$amount = \util\TextUi::money($eWallet['amount']);
		}

		$customer = encode($eWallet['customer']->getName());
		$customer .= '<div class="util-annotation">';
			$customer .= \selling\CustomerUi::getCategory($eWallet['customer']);
		$customer .= '</div>';

		$amount = '<div>'.$amount.'</div>';

		return [$reference, $amount, $date, $customer];

	}

	/**
	 * ⚠️ Cinq de ces six raisons ne se corrigent pas sur cet écran : le rang porte donc le lien
	 * vers celui qui les corrige, plutôt qu'un geste qui échouerait ici.
	 */
	public function getIgnoredReasonText(string $reason, \Element $eElement, \structure\Structure $eStructure, int $documentStep = 0): string {

		return match($reason) {

			\preaccounting\ImportLib::IGNORED_DEAD_INVOICING => s("{status} sur la plateforme agréée, <link>voir la facture</link>", [
				'status' => new \invoicing\EventUi()->getShortStatusText($eElement['invoicing']['pdpStatus']),
				'link' => '<a href="'.\invoicing\InvoicingUi::url($eElement['invoicing']).'">',
			]),

			\preaccounting\ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED => match($eElement['source']) {
				\payment\Payment::INVOICE => s("Importez <link>la facture du {date}</link> avant", [
					'date' => \util\DateUi::numeric($eElement['invoice']['date'], \util\DateUi::DATE),
					'link' => '<a href="'.$this->getDocumentMonthUrl($eStructure, $eElement['eFinancialYearDocument'], 'invoice', $eElement['invoice']['date']).'">',
				]),
				\payment\Payment::INVOICING => s("Importez <link>la facture du {date}</link> avant", [
					'date' => \util\DateUi::numeric($eElement['invoicing']['date'], \util\DateUi::DATE),
					'link' => '<a href="'.$this->getDocumentMonthUrl($eStructure, $eElement['eFinancialYearDocument'], $eElement['invoicing']->isBuyer() ? 'invoicing' : 'invoice', $eElement['invoicing']['date']).'">',
				]),
				\payment\Payment::SALE => s("Importez <link>la vente du {date}</link> avant", [
					'date' => \util\DateUi::numeric($eElement['sale']['deliveredAt'], \util\DateUi::DATE),
					'link' => '<a href="'.$this->getDocumentMonthUrl($eStructure, $eElement['eFinancialYearDocument'], 'sale', $eElement['sale']['deliveredAt']).'">',
				]),
			},

			\preaccounting\ImportLib::IGNORED_FINANCIAL_YEAR_OPEN => s("Clôturez <link>l'exercice {year}</link> avant", [
				'year' => \financialYear\FinancialYearUi::getYear($eElement['eFinancialYearAwaited']),
				'link' => '<a href="'.self::getCloseUrl($eStructure, $eElement['eFinancialYearAwaited']).'">',
			]),

			// Le problème se règle plus haut sur le même écran, à l'étape que nomme getDocumentStep() : un lien n'y mènerait nulle part ailleurs.
			// La page d'import du mois n'a pas d'étapes, le document y est listé juste au-dessus
			\preaccounting\ImportLib::IGNORED_DOCUMENT_BLOCKED => match($eElement['source']) {
				\payment\Payment::INVOICE, \payment\Payment::INVOICING => ($documentStep === 0)
					? s("Réglez d'abord le problème de la facture")
					: s("Réglez le problème de la facture en {step} avant", [
						'step' => \Asset::icon($documentStep.'-circle-fill'),
					]),
				\payment\Payment::SALE => ($documentStep === 0)
					? s("Réglez d'abord le problème de la vente")
					: s("Réglez le problème de la vente en {step} avant", [
						'step' => \Asset::icon($documentStep.'-circle-fill'),
					]),
			},

			\preaccounting\ImportLib::IGNORED_MISSING_ACCOUNT => ($eElement instanceof \payment\Wallet and $eElement->acceptUpdateAccount())
				? s("Numéro de compte manquant (<link>paramétrer</link>)", [
					'link' => '<a href="'.\structure\StructureUi::urlConnected('/preaccounting/sale:updateWalletAccount', $eStructure).'&id='.$eElement['id'].'">',
				])
				: s("Numéro de compte manquant"),
			\preaccounting\ImportLib::IGNORED_NO_ENTRY => s("Aucune écriture générée"),

			\preaccounting\ImportLib::IGNORED_MISSING_CASH_ACCOUNT => s("Numéro de compte manquant sur la ligne du cahier de caisse, <link>à renseigner ici</link>", [
				'link' => '<a href="'.\cash\CashUi::getUrl($eElement).'">',
			]),

			\preaccounting\ImportLib::IGNORED_MISSING_BANK_ACCOUNT => s("Numéro de compte manquant sur la banque de l'opération bancaire rapprochée, <link>à renseigner ici</link>", [
				'link' => '<a href="'.\structure\StructureUi::urlConnected('/bank/account:update', $eStructure).'&id='.$eElement['cashflow']['account']['id'].'">',
			]),

			\preaccounting\ImportLib::IGNORED_MISSING_WALLET_CONF => s("Numéros de compte des cagnottes non paramétrés, <link>à renseigner ici</link>", [
				'link' => '<a href="/selling/configuration:updateWallet?id='.$eStructure['id'].'">',
			]),

			// Seule une ligne de cahier de vente ou de facture le pose (`FecCashLib::generateSellingLines()`)
			\preaccounting\ImportLib::IGNORED_ZERO_DOCUMENT => $eElement['sale']->notEmpty()
				? s("Le client a réglé {amount} pour une vente à 0 €, <link>corrigez la vente</link> avant", [
					'amount' => \util\TextUi::money($eElement['payment']['amountIncludingVat']),
					'link' => '<a href="'.\selling\SaleUi::url($eElement['sale']).'">',
				])
				: s("Le client a réglé {amount} pour une facture à 0 €, <link>corrigez la facture</link> avant", [
					'amount' => \util\TextUi::money($eElement['payment']['amountIncludingVat']),
					'link' => '<a href="'.\selling\InvoiceUi::url($eElement['invoice']).'">',
				]),

			// Les causes des alertes de la fiche du client, qui choisit la contrepartie en société
			\preaccounting\ImportLib::IGNORED_SELF_CONSUMPTION_FINANCIAL_YEAR => s("Client déclaré en autoconsommation, sans exercice comptable ouvert à cette date"),
			\preaccounting\ImportLib::IGNORED_SELF_CONSUMPTION_ACCOUNT => s("Client déclaré en autoconsommation, dont le compte de contrepartie n'existe pas dans votre plan comptable, <link>voir la fiche du client</link>", [
				'link' => '<a href="'.\selling\CustomerUi::url($eElement['sale']['customer']).'">',
			]),
			\preaccounting\ImportLib::IGNORED_SELF_CONSUMPTION_INACTIVE => s("Client déclaré en autoconsommation, dont le compte de contrepartie est désactivé, <link>voir la fiche du client</link>", [
				'link' => '<a href="'.\selling\CustomerUi::url($eElement['sale']['customer']).'">',
			]),

		};

	}

	/** L'écran du mois d'un document : celui des ventes pour une facture ou une vente, celui des achats pour une facture reçue */
	private function getDocumentMonthUrl(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $type, string $date): string {

		$from = mb_substr($date, 0, 7).'-01';

		// Sans exercice, l'écran s'ouvre dans l'exercice consulté
		$url = $eFinancialYear->empty() ? \structure\StructureUi::urlBase($eStructure) : \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure);

		return match($type) {
			'invoice', 'sale' => $url.'/import/ventes?type='.$type.'&from='.$from,
			'invoicing' => $url.'/import/achats?from='.$from,
		};

	}

	public function emptyData(): string {

		return '<span class="color-danger">'.\Asset::icon('three-dots').'</span>';

	}

}
