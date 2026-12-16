<?php
namespace cash;

class CashUi {

	public function __construct() {

		\Asset::css('cash', 'cash.css');
		\Asset::js('cash', 'cash.js');

		\Asset::js('structure', 'structure.js');

	}

	public static function getFirstDate(): string {
		return date('Y-01-01', \Clock::shift(\Clock::date().' - 5 years'));
	}

	public function getChoice(Register $eRegister): string {

		// Un cahier désactivé n'accepte plus rien, quelle que soit son origine. Ce qu'il garde hors de la comptabilité
		// (`CashLib::whereForAccounting()`) se dit aussi à qui ne fait que lire
		if($eRegister['status'] !== Register::ACTIVE) {

			$eRegister->expects(['notImported', 'deactivatedAt', 'paymentsTaken', 'eRegisterReceiver', 'isCashReceipts']);

			$notImported = $eRegister['notImported'];

			$h = '<div class="util-block-info">';
				$h .= '<h3>'.($eRegister['deactivatedAt'] === NULL
					? s("Ce cahier de caisse est désactivé")
					: s("Ce cahier de caisse est désactivé depuis le {value}", \util\DateUi::numeric($eRegister['deactivatedAt'], \util\DateUi::DATE))).'</h3>';
				$h .= '<p>'.s("Vous ne pouvez pas ajouter de nouvelles opérations.").'</p>';

				if($notImported['nCash'] > 0) {

					$arguments = ['value' => \util\TextUi::number($notImported['nCash']), 'amounts' => RegisterUi::getNotImportedAmounts($notImported)];

					$h .= '<p>'.($eRegister['isCashReceipts']
						? p("{value} opération validée de ce cahier, de {amounts}, n'est pas dans votre livre des recettes et n'y sera pas importée.", "{value} opérations validées de ce cahier, de {amounts}, ne sont pas dans votre livre des recettes et n'y seront pas importées.", $notImported['nCash'], $arguments)
						: p("{value} opération validée de ce cahier, de {amounts}, n'est pas en comptabilité et n'y sera pas importée.", "{value} opérations validées de ce cahier, de {amounts}, ne sont pas en comptabilité et n'y seront pas importées.", $notImported['nCash'], $arguments)).'</p>';

				}

				if($eRegister['paymentsTaken'] > 0) {
					$h .= '<p>'.p("Il ne peut pas être réactivé, car un règlement de ses opérations en a été détaché ou est intégré dans un autre cahier de caisse, et entrerait alors deux fois en comptabilité.", "Il ne peut pas être réactivé, car {value} règlements de ses opérations en ont été détachés ou sont intégrés dans un autre cahier de caisse, et entreraient alors deux fois en comptabilité.", $eRegister['paymentsTaken']).'</p>';
				}

				if($eRegister['eRegisterReceiver']->notEmpty()) {
					$h .= '<p>'.s("Il ne peut pas être réactivé, car les règlements {method} sont importés dans le <link>{register}</link>.", [
						'method' => '« '.encode($eRegister['paymentMethod']['name']).' »',
						'register' => RegisterUi::getNameText($eRegister['eRegisterReceiver']),
						'link' => '<a href="'.\structure\StructureUi::urlCash($eRegister['eRegisterReceiver']).'">',
					]).'</p>';
				}

			$h .= '</div>';

			return $h;

		}

		$eCash = new Cash([
			'register' => $eRegister
		]);

		if($eCash->canWrite() === FALSE) {
			return '';
		}

		$h = '';

		if($eRegister->isLinked()) {
			return $h;
		}

		// Cahier Stripe pas encore relié : suspendu. L'affiche d'incitation, affichée plus haut,
		// porte le seul chemin de sortie.
		if($eRegister->isStripeUnlinked()) {

			$title = s("Ce cahier de caisse est verrouillé, connectez votre compte {icon} Stripe", ['icon' => \Asset::icon('stripe')]);
			$content = '<p>'.s("Vous ne pouvez plus y enregistrer d'opération tant qu'il n'est pas lié à votre compte {icon} Stripe. <br />Vous pouvez en revanche valider les opérations déjà saisies.", ['icon' => \Asset::icon('stripe')]).'</p>';

			if($eRegister['acceptLinkPartner']) {
				$content .= '<a href="'.PartnerUi::urlLink($eRegister, Import::STRIPE).'" class="btn btn-primary">'.s("Lier ce cahier à mon compte {icon} Stripe", ['icon' => \Asset::icon('stripe')]).'</a>';
			}

			$h .= \main\DesignUi::getAccentCard('danger', NULL, $title, $content);

			return $h;

		}

		// Seule la saisie manuelle est plafonnée : l'import des transactions alimente le brouillard sans passer par ici
		if($eCash->acceptCreate() === FALSE) {

			$h .= '<div class="util-block-info">';
				$h .= '<h3>'.s("Vous ne pouvez plus saisir de nouvelle opération").'</h3>';
				$h .= '<p>'.s("Vous ne pouvez pas avoir plus de {value} opérations non validées simultanément.<br/>Veuillez valider certaines opérations afin de pouvoir saisir une nouvelle opération de caisse.", CashSetting::DRAFT_LIMIT).'</p>';
			$h .= '</div>';

			return $h;

		}

		if($eRegister['operations'] === 1) {
			
			$start = '<p>'.s("Ce cahier vous permet de répondre à une <mark>obligation légale de traçabilité</mark> des mouvements financiers.", ['mark' => '<b class="util-mark">']).'</p>';
			$start .= '<p>'.s("Il est par conséquent soumis à des contraintes réglementaires d’inaltérabilité, de sécurisation, de conservation et d’archivage des données.").'</p>';
			$start .= '<p>'.s("Nous vous conseillons d'être rigoureux dans la saisie de vos données pour qu'elles reflètent précisément la situation de votre structure.").'</p>';
			$start .= '<p>'.s("La saisie d'une opération dans votre cahier de caisse se fait en <b>deux temps</b> :").'</p>';
			$start .= '<ol>';
				$start .= '<li>'.s("Vous ajoutez ou importez d'abord vos opérations, qui restent modifiables tant que vous ne les avez pas validées").'</li>';
				if($eRegister['isCashReceipts']) {
					$start .= '<li>'.s("Dans un deuxième temps, vous validez vos opérations, qui ne peuvent alors plus être modifiées").'</li>';
				} else {
					$start .= '<li>'.s("Dans un deuxième temps, vous validez vos opérations jusqu'à une date, ce qui les rend <b>inaltérables</b>, et le cahier continue pour la suite").'</li>';
				}
			$start .= '</ol>';

			$h .= \main\DesignUi::getStartPoster(
				title: s("Bienvenue sur votre nouveau cahier de caisse"),
				word: s("cahier de caisse"),
				content: $start
			);
		}

		return $h;

	}

	/**
	 * Le cahier reçoit-il des opérations à importer ? La tuile « À importer » et le panneau qu'elle ouvre
	 * posent la même question.
	 */
	public static function assertImport(Register $eRegister): bool {

		$eCash = new Cash([
			'register' => $eRegister
		]);

		return (
			$eCash->canWrite() and
			$eRegister['status'] === Register::ACTIVE and
			$eRegister->isLinked() === FALSE and
			$eRegister->isStripeUnlinked() === FALSE and
			$eCash->acceptCreate()
		);

	}

	/**
	 * Le cahier se valide-t-il d'ici ? La tuile « À valider » (`getClosingState()`) et le panneau qu'elle ouvre
	 * posent la même question. Une recherche ne montre qu'une partie du brouillard : aucune validation ne s'y propose.
	 * Une validation qui n'emporterait rien et que rien n'attend (`closingEmpty`, `CashLib::isClosingEmpty()`) ne se
	 * propose pas non plus : elle n'avancerait que la date validée.
	 */
	public static function assertClosing(Register $eRegister, \Search $search): bool {

		return (
			$eRegister->canWrite() and
			$eRegister->acceptClose() and
			$search->empty() and
			$eRegister['closingEmpty'] === FALSE
		);

	}

	/**
	 * Ce qu'un cahier non relié peut importer, montré dans le panneau de sa tuile comme la file « À traiter »
	 * d'un cahier relié (`TodoUi::get()`). Il s'offre aux seuls cahiers où `getChoice()` laisse saisir.
	 */
	public function getImport(Register $eRegister, \Collection $cCashflow, \Collection $cInvoice, \Collection $cSale, \Collection $cWallet, \Collection $cInvoicing): string {

		if(self::assertImport($eRegister) === FALSE) {
			return '';
		}

		return self::getSuggestions($eRegister, $cCashflow, $cInvoice, $cSale, $cWallet, $cInvoicing);

	}

	/**
	 * La saisie à la main, en disques parmi les gestes du cahier (`HeaderUi::getActions()`) : Créditer et Débiter ouvrent
	 * la liste de leurs opérations, Constater un écart ne vaut que pour les espèces et s'éteint tant que le brouillard
	 * n'est pas vide.
	 *
	 * Un cahier que son compte alimente n'en a aucun, sauf un cahier Stripe dont l'écart ne s'explique plus par aucun
	 * geste du produit : sans cette issue, l'écart lui refuserait la clôture pour toujours (`RegisterLib::hasStripeGap()`).
	 * `getRegularization()` dit alors pourquoi la saisie s'ouvre. Le reste du temps elle reste fermée, et c'est ce qui
	 * garantit que le cahier suit son compte.
	 */
	public function getManualDiscs(Register $eRegister): string {

		$eCash = new Cash([
			'register' => $eRegister
		]);

		if(
			$eRegister['operations'] === 0 or
			$eCash->canWrite() === FALSE or
			$eRegister['status'] !== Register::ACTIVE or
			($eRegister->isFedByPartner() and $eRegister['stripeRegularization'] === NULL) or
			$eCash->acceptCreate() === FALSE
		) {
			return '';
		}

		$credit = $eRegister['isCashReceipts'] ? s("Ajouter une entrée") : s("Créditer la caisse");
		$debit = $eRegister['isCashReceipts'] ? s("Ajouter une sortie") : s("Débiter la caisse");

		$h = \main\DesignUi::getDiscLink($credit, 'journal-plus', ['data-dropdown' => 'bottom-start']);
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.$credit.'</div>';

			foreach([Cash::BANK_MANUAL, Cash::SELL_MANUAL, Cash::PRIVATE, Cash::OTHER] as $source) {

				// La vente mène ailleurs qu'à `cash:create`, mais elle passe la même porte : sans cette
				// garde, elle s'afficherait sur un cahier Stripe ouvert pour une régularisation, qui
				// n'accepte qu'une opération libre. Sur les autres cahiers, `acceptOperation()` la laisse
				// passer comme avant.
				if($source === Cash::SELL_MANUAL and $eRegister->acceptOperation($source, Cash::CREDIT)) {

					$h .= '<a href="/selling/sale:createCollection?structure='.\structure\Structure::getConnected()['id'].'&register='.$eRegister['id'].'" class="dropdown-item">'.self::getOperation($source, Cash::CREDIT).'</a>';

				} else if($source !== Cash::SELL_MANUAL and $eRegister->acceptOperation($source, Cash::CREDIT)) {

					$h .= '<a href="'.\structure\StructureUi::urlConnected('/cash/cash:create').'&register='.$eRegister['id'].'&source='.$source.'&type='.Cash::CREDIT.'" class="dropdown-item">'.self::getOperation($source, Cash::CREDIT, isCashReceipts: $eRegister['isCashReceipts']).'</a>';

				}
			}

		$h .= '</div>';

		$h .= \main\DesignUi::getDiscLink($debit, 'journal-minus', ['data-dropdown' => 'bottom-start']);
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.$debit.'</div>';
			foreach([Cash::BANK_MANUAL, Cash::BUY_MANUAL, Cash::PRIVATE, Cash::OTHER] as $source) {

				// Au plan des associations, aucun membre ne prélève dans la caisse (`Cash::date.associationDebit`)
				if($source === Cash::PRIVATE and new Cash(['date' => \Clock::date()])->isOnAssociationPlan()) {
					continue;
				}

				if($eRegister->acceptOperation($source, Cash::DEBIT)) {
					$h .= '<a href="'.\structure\StructureUi::urlConnected('/cash/cash:create').'&register='.$eRegister['id'].'&source='.$source.'&type='.Cash::DEBIT.'" class="dropdown-item">'.self::getOperation($source, Cash::DEBIT, isCashReceipts: $eRegister['isCashReceipts']).'</a>';
				}
			}
		$h .= '</div>';

		if($eRegister['paymentMethod']['fqn'] === \payment\MethodLib::CASH) {

			if($eRegister->acceptUpdateBalance()) {
				$h .= \main\DesignUi::getDiscLink(s("Constater un écart"), 'plus-slash-minus', ['href' => \structure\StructureUi::urlConnected('/cash/cash:updateBalance').'&id='.$eRegister['id']]);
			} else {
				$reason = s("Toutes les opérations doivent être validées");
				$h .= \main\DesignUi::getDiscLink(s("Constater un écart").'<span class="util-annotation">'.$reason.'</span>', 'plus-slash-minus', [], disabled: TRUE);
			}

		}

		return $h;

	}

	/**
	 * L'explication d'une saisie ouverte sur un cahier Stripe pour régulariser son écart (`getManualDiscs()`), sous la
	 * frise : sans elle, Créditer et Débiter surgiraient sans raison visible.
	 */
	public function getRegularization(Register $eRegister): string {

		if(
			$eRegister['stripeRegularization'] === NULL or
			$this->getManualDiscs($eRegister) === ''
		) {
			return '';
		}

		return '<div class="util-block-info">'.self::getManualEntryGap($eRegister['stripeRegularization'], $eRegister['isCashReceipts']).'</div>';

	}

	/**
	 * Pourquoi la saisie s'ouvre sur un cahier Stripe, qui la refuse le reste du temps.
	 *
	 * Sans cette explication le bloc surgirait sans raison visible. Les deux soldes y sont donnés en
	 * clair : c'est le seul écran qui les rapproche, et un écart annoncé sans ses termes ne se
	 * vérifie pas. Le total n'est pas le solde annoncé en tête de page, qui ne compte que le validé —
	 * c'est tout ce que le cahier finira par porter, et c'est lui seul qui se compare au compte.
	 */
	protected static function getManualEntryGap(array $regularization, bool $isCashReceipts): string {

		$h = \main\DesignUi::getCallout('info', s("{siteName} ne trouve aucune opération pour expliquer l'écart avec le solde de votre compte {icon} Stripe. Saisissez l'opération manquante pour resynchroniser les soldes de votre cahier de caisse et de votre compte {icon} Stripe pour permettre la validation.", ['icon' => \Asset::icon('stripe')]));

		$h .= '<dl class="util-presentation util-presentation-1 mb-1">';

			$h .= '<dt>'.s("Total de votre cahier").'</dt>';
			$h .= '<dd>';
				$h .= \util\TextUi::money($regularization['journal']);
				$h .= '<div class="color-muted font-xs">'.s("Opérations à valider et transactions en attente comprises").'</div>';
			$h .= '</dd>';

			$h .= '<dt>'.s("Solde de votre compte {icon} Stripe", ['icon' => \Asset::icon('stripe')]).'</dt>';
			$h .= '<dd>'.\util\TextUi::money($regularization['balance']).'</dd>';

			$h .= '<dt>'.s("Opération à saisir").'</dt>';
			$h .= '<dd class="t-highlight">'.match($regularization['type']) {
				Cash::DEBIT => $isCashReceipts ?
					s("{value} en sortie", '<b>'.\util\TextUi::money($regularization['amount']).'</b>') :
					s("{value} en débit", '<b>'.\util\TextUi::money($regularization['amount']).'</b>'),
				Cash::CREDIT => $isCashReceipts ?
					s("{value} en entrée", '<b>'.\util\TextUi::money($regularization['amount']).'</b>') :
					s("{value} en crédit", '<b>'.\util\TextUi::money($regularization['amount']).'</b>'),
			}.'</dd>';

		$h .= '</dl>';

		return $h;

	}

	protected static function getSuggestions(Register $eRegister, \Collection $cCashflow, \Collection $cInvoice, \Collection $cSale, \Collection $cWallet, \Collection $cInvoicing): string {

		$sources = [
			Cash::BANK_CASHFLOW => $cCashflow,
			Cash::INVOICING => $cInvoicing,
			Cash::SELL_INVOICE => $cInvoice,
			Cash::SELL_SALE => $cSale,
			Cash::WALLET => $cWallet,
		];

		if(
			array_all($sources, fn($cSource) => $cSource->empty()) and
			$eRegister['cRegisterAwaiting']->empty()
		) {
			return '';
		}

		$cSuggestion = self::mergeSuggestions($sources, TRUE);
		$cSuggestionOld = self::mergeSuggestions($sources, FALSE);

		// La répartition par origine, à gauche des gestes de masse. Avec une seule origine elle ne fait
		// que répéter le décompte déjà affiché : on s'en passe.
		$counts = [];

		foreach($sources as $label => $cSource) {

			$count = $cSource->find(fn($eSuggestion) => $eSuggestion['isAfter'] === TRUE)->count();

			if($count > 0) {
				$counts[] = match($label) {
					Cash::BANK_CASHFLOW => p("{value} opération bancaire", "{value} opérations bancaires", $count),
					Cash::INVOICING => p("{value} facture électronique", "{value} factures électroniques", $count),
					Cash::SELL_INVOICE => p("{value} facture", "{value} factures", $count),
					Cash::SELL_SALE => p("{value} vente", "{value} ventes", $count),
					Cash::WALLET => p("{value} cagnotte", "{value} cagnottes", $count),
				};
			}

		}

		$h = '';

		// Le panneau titre déjà ce qui est à importer : cette liste-là s'y pose sans pile
		if($cSuggestion->notEmpty()) {
			$h .= self::getSuggestionList($eRegister, $cSuggestion, 'suggestions', (count($counts) > 1) ? implode('  ·  ', $counts) : NULL);
		}

		$h .= AwaitingUi::getStacks($eRegister);

		if($cSuggestionOld->notEmpty()) {
			$h .= self::getSuggestionStackOld($eRegister, $cSuggestionOld);
		}

		return $h;

	}

	/**
	 * Les suggestions de toutes les origines dans une seule liste, du plus ancien au plus récent.
	 * `isAfter` sépare ce qui suit la clôture de ce qui la précède : les secondes auraient dû être
	 * importées avant, et n'ont plus le même caractère.
	 */
	protected static function mergeSuggestions(array $sources, bool $isAfter): \Collection {

		$cSuggestion = new \Collection();

		foreach($sources as $cSource) {
			$cSuggestion->mergeCollection($cSource->find(fn($eSuggestion) => $eSuggestion['isAfter'] === $isAfter));
		}

		return $cSuggestion->sort([
			'date' => SORT_ASC,
			'id' => SORT_ASC
		]);

	}

	/**
	 * La pile qui annonce des suggestions, identique à celle des transactions à rapprocher d'un
	 * cahier Stripe : elle déplie sa liste au clic.
	 */
	protected static function getSuggestionStackOld(Register $eRegister, \Collection $cSuggestion): string {

		$label = p("{value} opération non importée avant le {date}", "{value} opérations non importées avant le {date}", $cSuggestion->count(), ['date' => \util\DateUi::numeric($eRegister['closedAt'])]);

		return HeaderUi::getSummaryStack('suggestionsOld', 'exclamation-circle', $label, $cSuggestion->count(), self::getSuggestionList($eRegister, $cSuggestion, 'suggestionsOld'));

	}

	/**
	 * `$info` dit la répartition par origine, à gauche des gestes de masse.
	 */
	protected static function getSuggestionList(Register $eRegister, \Collection $cSuggestion, string $type, ?string $info = NULL): string {

		$buttons = '';

		if($eRegister->acceptSuggestionsMass($cSuggestion->count())) {

			$importable = $cSuggestion->find(fn($eSuggestion) => ($eSuggestion['cCashMatch'] ?? new \Collection())->empty())->count();

			// Borné, le panneau borne ses gestes de masse à ce qu'il montre (`importUntil`, `index.p.php`)
			$range = ($eRegister['importUntil'] === NULL) ? '' : ' post-until="'.$eRegister['importUntil'].'"';

			if($eRegister->acceptCash() and $importable > 0) {
				$buttons .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doImportByMethod').'" data-ajax-origin="panel" post-filter="'.$type.'" post-id="'.$eRegister['id'].'"'.$range.' class="btn btn-outline-primary" data-confirm="'.s("Vous allez importer {value} opérations dans le cahier de caisse. Continuer ?", $importable).'" data-waiter="'.s("Import en cours...").'">'.s("Tout importer dans le cahier").'</a>';
			}

			$buttons .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doIgnoreByMethod').'" data-ajax-origin="panel" post-filter="'.$type.'" post-id="'.$eRegister['id'].'"'.$range.' class="btn btn-outline-primary" data-confirm="'.s("Ces opérations ne vous seront plus jamais proposées à l\'importation dans vos cahiers de caisse. Continuer ?").'">'.s("Tout ignorer").'</a>';

		}

		$h = '';

		if($info !== NULL or $buttons !== '') {
			$h .= \main\DesignUi::getTitle(NULL, '<div class="color-muted">'.($info ?? '').'</div>', '<div>'.$buttons.'</div>');
		}

		$h .= self::suggestionTable($eRegister, $cSuggestion, $type);

		return $h;

	}

	public static function suggestionTable(Register $eRegister, \Collection $cSuggestion, string $filter, ?\Closure $status = NULL): string {

		// Les colonnes sont celles du gabarit de .cash-suggestion-list (cash.css), où chaque cellule se place par sa classe.
		// Le mode de chaque ligne ne se lit que dans un cahier qui en reçoit d'autres que le sien ; sans ses cellules, sa
		// piste reste vide et ne prend aucune place.
		$hasMethods = $eRegister['cMethodReceived']->notEmpty();

		$h = '<div class="util-table util-table-even cash-suggestion-list mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="cash-suggestion-list-date">'.s("Date").'</div>';
				$h .= '<div class="cash-suggestion-list-label">'.s("Libellé").'</div>';
				if($hasMethods) {
					$h .= '<div class="cash-suggestion-list-method hide-sm-down">'.s("Mode de règlement").'</div>';
				}
				$h .= '<div class="cash-suggestion-list-amount text-end hide-md-up">'.s("Montant").'</div>';
				$h .= '<div class="cash-suggestion-list-debit util-table-veil text-end hide-sm-down">'.self::getTypeLabel(Cash::DEBIT, $eRegister['isCashReceipts']).'</div>';
				$h .= '<div class="cash-suggestion-list-credit util-table-veil text-end hide-sm-down">'.self::getTypeLabel(Cash::CREDIT, $eRegister['isCashReceipts']).'</div>';
				$h .= '<div class="cash-suggestion-list-actions"></div>';
			$h .= '</div>';

			foreach($cSuggestion as $eSuggestion) {

				$h .= '<div class="util-table-row">';

					$h .= '<div class="cash-suggestion-list-date">';
						$h .= \util\DateUi::numeric($eSuggestion['date']);
					$h .= '</div>';

					$h .= '<div class="cash-suggestion-list-label">';
						$h .= self::getOperation($eSuggestion['source'], $eSuggestion['type'], $eSuggestion, $eRegister['isCashReceipts']);

						if($eSuggestion['source'] === Cash::BANK_CASHFLOW) {
							$h .= '<div class="cash-auto-description">';
								$h .= \Asset::icon('arrow-return-right').'  '.encode($eSuggestion['description']);
							$h .= '</div>';
						}

						if(
							$eSuggestion['source'] === Cash::SELL_SALE and
							$eSuggestion['eFinancialYearDelivery']->notEmpty()
						) {

							$year = \financialYear\FinancialYearUi::getYear($eSuggestion['eFinancialYearDelivery']);

							$h .= '<div class="cash-suggestion-match">';
								$h .= \Asset::icon('exclamation-triangle-fill').'  ';
								$h .= s("Livrée le {date}, sur l'exercice {year}, cette vente a un paiement daté hors de cet exercice. Si elle a été payée sur l'exercice {year}, corrigez la date du paiement dans la vente avant de l'importer.", ['date' => \util\DateUi::numeric($eSuggestion['sale']['deliveredAt']), 'year' => $year]);
							$h .= '</div>';

						}

						$cCashMatch = $eSuggestion['cCashMatch'] ?? new \Collection();

						if($cCashMatch->notEmpty()) {

							$names = [];

							foreach($cCashMatch as $eCash) {
								$names[] = ($eCash['status'] === Cash::VALID) ? self::getName($eCash) : s("Cahier n°{value}, opération à valider", $eCash['register']['id']);
							}

							$h .= '<div class="cash-suggestion-match">';
								$h .= \Asset::icon('exclamation-triangle-fill').'  ';
								$h .= p("Cette opération est déjà saisie dans le cahier ({cash}) : rapprochez-la au lieu de l'importer, sinon elle y figurera deux fois.", "Cette opération est déjà saisie dans le cahier ({cash}) : rapprochez-la à l'une d'elles au lieu de l'importer, sinon elle y figurera deux fois.", $cCashMatch->count(), ['cash' => implode(', ', $names)]);
							$h .= '</div>';

						}

					$h .= '</div>';

					if($hasMethods) {
						$h .= '<div class="cash-suggestion-list-method hide-sm-down">';
							if($eSuggestion['method']->notEmpty()) {
								$h .= RegisterUi::getMethodBadge($eRegister, $eSuggestion['method']['name']);
							}
						$h .= '</div>';
					}

					// Débit et crédit en couleur, comme le tableau du cahier (`getTypeColor()`)
					$h .= '<div class="cash-suggestion-list-amount text-end hide-md-up '.match($eSuggestion['type']) {
						Cash::DEBIT => 'color-danger',
						Cash::CREDIT => 'color-success',
					}.'">';
						$h .= \util\TextUi::money(self::getSignedAmount($eSuggestion['type'], $eSuggestion['amountIncludingVat']));
					$h .= '</div>';

					$h .= '<div class="cash-suggestion-list-debit util-table-veil text-end hide-sm-down color-danger">';
						if($eSuggestion['type'] === Cash::DEBIT) {
							$h .= \util\TextUi::money(abs($eSuggestion['amountIncludingVat']));
						}
					$h .= '</div>';

					$h .= '<div class="cash-suggestion-list-credit util-table-veil text-end hide-sm-down color-success">';
						if($eSuggestion['type'] === Cash::CREDIT) {
							$h .= \util\TextUi::money(abs($eSuggestion['amountIncludingVat']));
						}
					$h .= '</div>';

					$h .= '<div class="cash-suggestion-list-actions">';

						if($status !== NULL) {

							$h .= $status($eSuggestion);

						} else {

							$h .= '<div class="flex-buttons">';

								if($cCashMatch->notEmpty()) {

									$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/cashflow:cash').'&id='.$eSuggestion['reference'].'" class="btn btn-outline-primary">'.s("Rapprocher").'</a> ';

								} else if($eRegister->acceptCash()) {

									$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doImport').'" data-ajax-origin="panel" post-filter="'.$filter.'" post-id="'.$eRegister['id'].'" post-source="'.$eSuggestion['source'].'" post-reference="'.$eSuggestion['reference'].'" class="btn btn-outline-primary">'.s("Importer dans le cahier").'</a> ';
								}

								$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doIgnore').'" data-ajax-origin="panel" post-filter="'.$filter.'" post-source="'.$eSuggestion['source'].'" post-reference="'.$eSuggestion['reference'].'" class="btn btn-outline-primary" data-confirm="'.s("Cette ligne ne vous sera plus jamais proposée à l'importation dans vos cahiers de caisse. Continuer ?").'">'.s("Ignorer").'</a>';

							$h .= '</div>';

						}

					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Annuler » sur la pastille qui confirme un écart (`Lime.Alert.showToast()`) : un lien `data-ajax`,
	 * que la pastille laisse partir à la réponse.
	 */
	public static function getIgnoreUndo(string $source, int $reference): array {

		return [
			'label' => s("Annuler"),
			'attributes' => [
				'href' => '#',
				'data-ajax' => \structure\StructureUi::urlConnected('/cash/suggestion:doCancelIgnore'),
				'data-ajax-origin' => 'panel',
				'post-source' => $source,
				'post-reference' => $reference,
			],
		];

	}

	/**
	 * Le montant d'une opération au téléphone, où l'en-tête Débit / Crédit disparaît : un crédit fait entrer
	 * l'argent dans la caisse, il est positif.
	 */
	public static function getSignedAmount(string $type, float $amount): float {

		return match($type) {
			Cash::CREDIT => abs($amount),
			Cash::DEBIT => -abs($amount),
		};

	}

	public static function getName(Cash $eCash): string {

		return s("Cahier n°{register}, opération n°{cash}", ['register' => $eCash['register']['id'], 'cash' => $eCash['position']]);

	}

	/**
	 * `$query` s'ajoute à l'adresse avant l'ancre de la ligne, par exemple l'origine d'une ligne ouverte depuis la fiche
	 * d'un justificatif (`ProofUi::getOriginQuery()`).
	 */
	public static function getUrl(Cash $eCash, string $query = ''): string {

		return \structure\StructureUi::urlCash($eCash['register']).'&month='.mb_substr($eCash['date'], 0, 7).'&position='.$eCash['position'].$query.'#cash-'.$eCash['id'];

	}

	public static function getOperationUrl(Cash $eCash): string {

		return \structure\StructureUi::urlBase(new \structure\Structure()).'/cahier-de-caisse/operation/'.$eCash['id'];

	}

	/**
	 * Une opération validée porte son numéro d'ordre dans le cahier ; au brouillard, elle n'en a pas encore et se
	 * nomme par sa date.
	 */
	public static function getOperationTitle(Cash $eCash): string {

		return ($eCash['position'] !== NULL) ?
			s("Opération n°{value}", $eCash['position']) :
			s("Opération du {value}", \util\DateUi::numeric($eCash['date']));

	}

	public static function getOperationHeader(Cash $eCash): string {

		return \main\DesignUi::getPageHeader(
			self::getOperationTitle($eCash),
			context: RegisterUi::getName($eCash['register']),
			back: self::getMonthUrl($eCash['register'], $eCash['date']).'#cash-'.$eCash['id']
		);

	}

	/**
	 * La page d'une opération du cahier, sur la forme de celle d'une facture (`\selling\InvoiceUi::view()`) : sa fiche,
	 * dont la ligne « Opération » mène à la vente ou à la facture qu'elle règle, et l'opération liée, puis à côté ses
	 * gestes, ceux de l'ancienne roue de sa ligne avec leurs gardes, et son historique (`CashLib::getEvents()`). Sous
	 * 992 px, les deux colonnes se fondent en une seule, où chaque bloc prend son rang par `order`.
	 */
	public function view(Cash $eCash, array $events): string {

		$content = $this->getOperationRecord($eCash);

		if($eCash['cTransactionGroup']->notEmpty()) {
			$content .= '<div style="order: var(--util-layout-aside-rank-content)">'.$this->getOperationGroup($eCash).'</div>';
		}

		if($eCash['cCashLinked']->notEmpty()) {
			$content .= '<div style="order: var(--util-layout-aside-rank-content)">'.$this->getOperationLinked($eCash).'</div>';
		}

		$side = $this->getOperationActions($eCash);

		$side .= '<div class="util-block bg-secondary-tint" style="order: var(--util-layout-aside-rank-history)">';
			$side .= '<h3>'.s("Historique").'</h3>';
			$side .= $this->getOperationHistory($eCash, $events);
		$side .= '</div>';

		return \main\DesignUi::getLayoutAside($content, $side, 'md');

	}

	protected function getOperationRecord(Cash $eCash): string {

		$eRegister = $eCash['register'];

		$amount = '<span class="util-record-lead">'.\util\TextUi::money($eCash['amountIncludingVat']).'</span>';

		if($eCash['vat'] !== NULL) {
			$vat = $eCash['vatAutoLiquidation'] ? s("TVA autoliquidée {value}", \util\TextUi::money($eCash['vat'])) : s("TVA {value}", \util\TextUi::money($eCash['vat']));
			$amount .= '<div class="util-annotation">'.$vat.($eCash['vatRate'] !== NULL ? '  ·  '.\util\TextUi::pc($eCash['vatRate'], 2) : '').'</div>';
		}

		$documentLink = self::isDocumentReadable($eCash);

		if($this->isImportedOperation($eCash)) {
			$operation = self::joinIcon(...$this->getImportedOperationParts($eCash, $documentLink));
		} else {
			$operation = CashUi::getCashOperation($eCash, $eRegister['isCashReceipts'], $documentLink);
		}

		if($this->isDisputeFunds($eCash)) {
			$operation .= TransactionUi::getDisputeBadge($eCash['transaction']);
		}

		$details = $this->getDetails($eCash, FALSE);

		// Le détail fait partie de l'opération et passe à la ligne avec elle : posé seul dans la valeur, il serait lu
		// comme une précision courte, que la fiche garde sur une ligne (`.util-record-value:has(> .util-annotation)`, component.css)
		if($details !== '') {
			$operation = '<div>'.$operation.'<div class="util-annotation">'.$details.'</div></div>';
		}

		$h = '<ul class="util-record-list">';

			$h .= \main\DesignUi::getRecordItem(self::getTypeLabel($eCash['type'], $eRegister['isCashReceipts']), $amount);
			$h .= \main\DesignUi::getRecordItem(s("Date"), \util\DateUi::numeric($eCash['date']));
			$h .= \main\DesignUi::getRecordItem(s("Opération"), $operation);

			if($eCash['accountNumber'] !== NULL) {
				$h .= \main\DesignUi::getRecordItem(s("Compte"), $this->getAccount($eCash));
			}

			$h .= \main\DesignUi::getRecordItem(s("État"), self::getStateBadge($eCash));

			if($eCash['balance'] !== NULL) {

				$balance = \util\TextUi::money($eCash['balance']);

				$h .= match($eCash['status']) {
					Cash::DRAFT => \main\DesignUi::getRecordItem(
						$eRegister['isCashReceipts'] ? s("Solde avant validation") : s("Solde théorique"),
						$eCash['balanceNegative'] ? '<span class="badge badge-danger">'.$balance.'</span>' : $balance
					),
					Cash::VALID => \main\DesignUi::getRecordItem(s("Solde théorique"), $balance),
				};

			}

			if(\structure\Structure::getConnected()->canProof()) {

				// La ligne qui reflète une opération bancaire n'a pas de geste propre : son justificatif est celui de
				// l'opération bancaire, et la rangée ne paraît que s'il y en a un à montrer
				$tags = ($eCash->acceptProof() or $eCash->isCashflowMirror()) ? new \proof\ProofUi()->getTags($eCash) : '';

				if($eCash->acceptProof()) {
					$h .= \main\DesignUi::getRecordItem(s("Justificatif"), $tags !== '' ? $tags : '<span class="util-empty">'.s("Aucun").'</span>');
				} else if($tags !== '') {
					$h .= \main\DesignUi::getRecordItem(s("Justificatif"), $tags);
				}

			}

		$h .= '</ul>';

		return \main\DesignUi::getRecord($h, fit: 'wide');

	}

	/**
	 * Les transactions qui paient ensemble la vente de caisse (`TransactionLib::reconciliateGroup()`) : la ligne de la
	 * vente n'en porte qu'une, la première importée, et la fiche les nomme toutes avec leur montant, dans la forme du
	 * tableau des opérations liées.
	 */
	protected function getOperationGroup(Cash $eCash): string {

		$cTransactionGroup = $eCash['cTransactionGroup'];
		$partner = TransactionUi::getPartnerName($eCash['transaction']['partner']);

		$h = '<h3>'.s("Paiements {partner} qui règlent la vente", ['partner' => $partner]).'</h3>';

		$h .= '<table class="util-table-stack util-list-cards util-list-cards-rows util-list-cards-plain">';
			$h .= '<thead><tr>';
				$h .= '<th>'.s("Paiement").'</th>';
				$h .= '<th class="text-end">'.s("Montant (€)").'</th>';
			$h .= '</tr></thead>';
			$h .= '<tbody>';

				foreach($cTransactionGroup as $eTransaction) {

					$h .= '<tr class="util-list-row">';
						$h .= '<td class="util-list-subject">'.TransactionUi::getPartnerIcon($eTransaction['partner']).' '.s("Paiement {partner} de {time}", ['partner' => $partner, 'time' => \util\DateUi::numeric($eTransaction['date'], \util\DateUi::TIME_HOUR_MINUTE)]).'</td>';
						$h .= '<td class="text-end" data-label="'.s("Montant (€)").'">'.\util\TextUi::number($eTransaction['amount'], 2).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';
			$h .= '<tfoot><tr>';
				$h .= '<td>'.p("{value} paiement", "{value} paiements", $cTransactionGroup->count()).'</td>';
				$h .= '<td class="text-end" data-label="'.s("Montant (€)").'">'.\util\TextUi::number($cTransactionGroup->sum('amount'), 2).'</td>';
			$h .= '</tr></tfoot>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Les autres lignes que la même transaction a écrites au cahier : chacune mène à sa page par son libellé, qui mène
	 * à celle-ci. Le titre nomme la transaction comme le partenaire la décrit, parce qu'une transaction n'est pas
	 * toujours un paiement : un versement porte ses frais, un litige retient des fonds et prélève les frais de
	 * contestation (`TransactionLib::importDisputeInCash()`), un remboursement peut porter les siens. Le montant se pose
	 * dans la colonne de son sens et se lit sans signe, comme dans la liste du cahier ; au téléphone, la carte n'en garde
	 * qu'une cellule, nommée par son sens, comme les écritures d'une opération bancaire (`CashflowUi`).
	 */
	protected function getOperationLinked(Cash $eCash): string {

		$eTransaction = $eCash['transaction'];
		$nCashLinked = $eCash['cCashLinked']->count();

		if($eTransaction->isPayout()) {
			$title = p("Opération issue du même versement", "Opérations issues du même versement", $nCashLinked);
		} else if($eTransaction['source'] === Transaction::DISPUTE) {
			$title = p("Opération issue du même litige", "Opérations issues du même litige", $nCashLinked);
		} else if($eTransaction->isRefund()) {
			$title = p("Opération issue du même remboursement", "Opérations issues du même remboursement", $nCashLinked);
		} else if($eCash['cTransactionGroup']->notEmpty()) {
			$title = p("Opération issue des mêmes paiements", "Opérations issues des mêmes paiements", $nCashLinked);
		} else {
			$title = p("Opération issue du même paiement", "Opérations issues du même paiement", $nCashLinked);
		}

		$isCashReceipts = $eCash['register']['isCashReceipts'];

		$debit = $isCashReceipts ? s("Sortie (€)") : s("Débit (€)");
		$credit = $isCashReceipts ? s("Entrée (€)") : s("Crédit (€)");

		$h = '<h3>'.$title.'</h3>';

		$h .= '<table class="tr-bordered util-table-stack util-list-cards util-list-cards-rows util-list-cards-plain">';
			$h .= '<thead><tr>';
				$h .= '<th>'.s("Opération").'</th>';
				$h .= '<th class="td-min-content text-end hide-sm-down">'.$debit.'</th>';
				$h .= '<th class="td-min-content text-end hide-sm-down">'.$credit.'</th>';
				$h .= '<th class="text-end hide-md-up">'.s("Montant (€)").'</th>'; // Comme les écritures d'une opération bancaire : au téléphone, une seule cellule de montant par rang, que la carte place au même endroit d'un rang à l'autre.
			$h .= '</tr></thead>';
			$h .= '<tbody>';

				foreach($eCash['cCashLinked'] as $eCashLinked) {

					$label = ($eCashLinked['description'] !== NULL) ? encode($eCashLinked['description']) : self::getOperationTitle($eCashLinked);
					$amount = \util\TextUi::number($eCashLinked['amountIncludingVat'], 2);
					$isDebit = ($eCashLinked['type'] === Cash::DEBIT);

					$h .= '<tr class="util-list-row">';
						$h .= '<td class="util-list-subject"><a href="'.self::getOperationUrl($eCashLinked).'">'.$label.'</a></td>';
						$h .= '<td class="td-min-content text-end t-highlight hide-sm-down">'.($isDebit ? $amount : '').'</td>';
						$h .= '<td class="td-min-content text-end t-highlight hide-sm-down">'.($isDebit ? '' : $amount).'</td>';
						$h .= '<td class="text-end hide-md-up" data-label="'.($isDebit ? $debit : $credit).'">'.$amount.'</td>'; // Le jumeau du téléphone, comme l'en-tête.
					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Le plateau du glissé d'une ligne du cahier : la modification et la suppression, sous les gardes de
	 * `getOperationActions()`. La validation n'y est pas : elle porte sur un mois, et se propose depuis son titre et
	 * depuis la fiche de l'opération (décidé le 2026-12-08).
	 */
	protected function getSwipe(Cash $eCash): string {

		if($eCash->canUpdate() === FALSE) {
			return '';
		}

		$actions = '';

		if($eCash->acceptUpdate()) {
			$actions .= \main\DesignUi::getListSwipeAction('pencil', s("Modifier"), 'secondary', 'href="'.\structure\StructureUi::urlConnected('/cash/cash:update').'&id='.$eCash['id'].'"');
		}

		$delete = self::getDelete($eCash);

		if($delete !== NULL) {
			$actions .= \main\DesignUi::getListSwipeAction('trash', s("Supprimer"), 'danger', attrs([
				'data-ajax' => \structure\StructureUi::urlConnected('/cash/cash:doDelete'),
				'post-id' => $eCash['id'],
				'data-confirm' => $delete['confirm'],
			]));
		}

		return $actions;

	}

	/**
	 * Le libellé et la confirmation de la suppression d'une opération, NULL quand elle ne se supprime pas : seul un
	 * brouillon se supprime, et rien sur un cahier relié, dont les opérations reproduisent des mouvements déjà
	 * survenus sur le compte. La fiche et le glissé de la liste la proposent ainsi tous les deux.
	 *
	 * @return array{label: string, confirm: string}|null
	 */
	private static function getDelete(Cash $eCash): ?array {

		if($eCash['status'] !== Cash::DRAFT or $eCash['register']->isLinked()) {
			return NULL;
		}

		[$label, $confirm] = match($eCash['source']) {
			Cash::SELL_INVOICE => [
				s("Retirer la facture du cahier de caisse"),
				s("Les opérations de la {value} sortent du cahier de caisse. La facture n'est pas modifiée et vous pourrez l'ajouter de nouveau au cahier ultérieurement.", lcfirst(\selling\InvoiceUi::getName($eCash['invoice']))),
			],
			Cash::SELL_SALE => $eCash['sale']->isCreditNote() ? [
				s("Retirer l'avoir du cahier de caisse"),
				s("Les opérations de l'{value} sortent du cahier de caisse. L'avoir n'est pas modifié et vous pourrez l'ajouter de nouveau au cahier ultérieurement.", lcfirst(\selling\SaleUi::getName($eCash['sale']))),
			] : [
				s("Retirer la vente du cahier de caisse"),
				s("Les opérations de la {value} sortent du cahier de caisse. La vente n'est pas modifiée et vous pourrez l'ajouter de nouveau au cahier ultérieurement.", lcfirst(\selling\SaleUi::getName($eCash['sale']))),
			],
			default => [s("Supprimer l'opération"), s("Vous allez supprimer cette opération. Continuer ?")],
		};

		return ['label' => $label, 'confirm' => $confirm];

	}

	/**
	 * La fiche d'une opération à valider propose la validation de son mois quand ce mois se valide (`closeDate`, posé
	 * par `CashLib::fillOperation()`) : la date de validation que le titre du mois propose, et le panneau de ce titre.
	 * Le panneau dit ce qui retient la validation, comme depuis le titre du mois.
	 */
	private static function assertValidateMonth(Cash $eCash): bool {

		return (
			$eCash['status'] === Cash::DRAFT and
			$eCash['closeDate'] !== NULL and
			$eCash['register']->canWrite() and
			$eCash['register']->acceptClose()
		);

	}

	/**
	 * Les gestes de l'ancienne roue de la ligne, avec les mêmes gardes. Ceux qui font disparaître l'opération
	 * portent `origin=operation` : leur route ramène alors au mois du cahier au lieu de recharger la page.
	 */
	protected function getOperationActions(Cash $eCash): string {

		if($eCash->canUpdate() === FALSE) {
			return '';
		}

		$eRegister = $eCash['register'];
		$canProof = \structure\Structure::getConnected()->canProof();

		$actions = '';

		if($eCash->acceptUpdate()) {
			$actions .= \main\DesignUi::getDiscLink(s("Modifier l'opération"), 'pencil', ['href' => \structure\StructureUi::urlConnected('/cash/cash:update').'&id='.$eCash['id']]);
		}

		if($eCash['status'] === Cash::DRAFT) {

			if(self::assertValidateMonth($eCash)) {
				$actions .= \main\DesignUi::getDiscLink(s("Valider jusqu'au {date}", ['date' => \util\DateUi::textual($eCash['closeDate'], \util\DateUi::DAY_MONTH)]), 'lock', ['href' => HeaderUi::urlPanel($eRegister, 'validate', mb_substr($eCash['date'], 0, 7))]);
			}

			// La ligne de frais ou d'écart partage la transaction de la ligne du document et part avec elle : le
			// geste ne se pose que sur celle qui porte la vente ou la facture
			if(
				$eCash['transaction']->notEmpty() and
				$eCash['transaction']->acceptCancelReconciliation() and
				($eCash['sale']->notEmpty() or $eCash['invoice']->notEmpty())
			) {
				$actions .= \main\DesignUi::getDiscLink(s("Annuler le rapprochement"), 'x-lg', [
					'data-ajax' => \structure\StructureUi::urlConnected('/cash/transaction:doCancelReconciliation'),
					'post-id' => $eCash['transaction']['id'],
					'post-origin' => 'operation',
					'data-confirm' => TransactionUi::getCancelReconciliationConfirm($eCash['transaction'], $eCash),
				]);
			}

		}

		$proofActions = $canProof ? new \proof\ProofUi()->getActions($eCash) : '';

		if($proofActions !== '') {
			$actions .= \main\DesignUi::getDiscLink(s("Justificatif"), 'paperclip', ['data-dropdown' => 'bottom-start']);
			$actions .= '<div class="dropdown-list">'.$proofActions.'</div>';
		}

		$delete = self::getDelete($eCash);

		if($delete !== NULL) {
			$actions .= \main\DesignUi::getDiscLink($delete['label'], 'trash', [
				'data-ajax' => \structure\StructureUi::urlConnected('/cash/cash:doDelete'),
				'post-id' => $eCash['id'],
				'post-origin' => 'operation',
				'data-confirm' => $delete['confirm'],
			]);
		}

		if($actions === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$actions.'</div>';

	}

	/**
	 * L'historique en fil, comme celui d'une facture électronique (`\invoicing\EventUi::getHistory()`).
	 */
	protected function getOperationHistory(Cash $eCash, array $events): string {

		$eStructure = \structure\Structure::getConnected();

		$stepItems = '';

		foreach($events as $event) {

			[$text, $tint] = match($event['type']) {
				'accounting' => [
					'<a href="'.\structure\StructureUi::urlConnected('/journal/livre-journal', $eStructure).'&hash='.$eCash['accountingHash'].'&financialYearReset">'.s("Importée en comptabilité").'</a>',
					'accounting'
				],
				'validated' => [
					($event['to'] !== NULL) ? s("Validée avec le cahier jusqu'au {value}", \util\DateUi::numeric($event['to'])) : s("Validée"),
					'success'
				],
				'cashflow' => [
					'<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'?id='.$event['cashflow'].'">'.s("Reliée à l'opération bancaire du {value}", \util\DateUi::numeric($event['date'])).'</a>',
					'accounting'
				],
				'reconciled' => [
					$this->getOperationReconciled($eCash),
					'accounting'
				],
				'imported' => [s("Importée depuis {value}", TransactionUi::getPartnerName($eCash['transaction']['partner'])), 'secondary'],
				'created' => [s("Ajoutée au cahier"), 'secondary'],
			};

			$details = [];

			if($event['at'] !== NULL) {
				$details[] = \util\DateUi::numeric($event['at'], \util\DateUi::DATE_HOUR_MINUTE);
			}

			if($event['by']->notEmpty()) {
				$details[] = s("par {value}", $event['by']->getName());
			}

			$stepContent = '<div>'.$text.'</div>';
			if($details !== []) {
				$stepContent .= '<div class="util-annotation">'.implode('  ·  ', $details).'</div>';
			}
			$stepItems .= \main\DesignUi::getProcedureStep($stepContent, tint: 'var(--'.$tint.')');

		}

		$h = \main\DesignUi::getProcedure($stepItems, 'dots', class: 'mb-0');

		return $h;

	}

	/**
	 * Le droit de lire la vente ou la facture, posé par la page de l'opération (`CashLib::fillOperation()`) et par la
	 * liste (`CashLib::fillDocumentReadable()`) : sans lui, chaque renvoi au document s'écrit sans lien, faute de quoi il
	 * mènerait à un refus.
	 */
	protected static function isDocumentReadable(Cash $eCash): bool {

		return $eCash['documentReadable'];

	}

	protected function getOperationReconciled(Cash $eCash): string {

		$name = $eCash['sale']->notEmpty() ?
			lcfirst(\selling\SaleUi::getName($eCash['sale'])) :
			lcfirst(\selling\InvoiceUi::getName($eCash['invoice']));

		$url = $eCash['sale']->notEmpty() ?
			\selling\SaleUi::url($eCash['sale']) :
			\selling\InvoiceUi::url($eCash['invoice']);

		$document = self::isDocumentReadable($eCash) ? '<a href="'.$url.'">'.$name.'</a>' : $name;

		return $eCash['transaction']->isReconciledAutomatically() ?
			s("Rapprochée automatiquement de {value}", $document) :
			s("Rapprochée de {value}", $document);

	}

	/**
	 * Le mois du cahier où vit une date : là où mène un geste qui fait disparaître l'opération qu'on regardait.
	 */
	public static function getMonthUrl(Register $eRegister, string $date): string {

		return \structure\StructureUi::urlCash($eRegister).'&month='.mb_substr($date, 0, 7);

	}

	/**
	 * Un remboursement payé par le Compte pro s'écrit comme un retrait depuis la banque (`Transaction::getCashSource()`),
	 * dont il a le compte et le sens, mais l'argent ne vient pas de la banque : la transaction le nomme mieux que la source.
	 */
	public static function getCashOperation(Cash $eCash, bool $isCashReceipts, bool $documentLink = TRUE): string {
		return self::joinIcon(...self::getCashOperationParts($eCash, $isCashReceipts, $documentLink));
	}

	/**
	 * L'icône de l'opération et son libellé, séparés pour une ligne qui garde l'icône devant le libellé quand il passe
	 * à la ligne (util-with-icon). L'icône vaut NULL quand l'opération n'en a pas.
	 */
	public static function getCashOperationParts(Cash $eCash, bool $isCashReceipts, bool $documentLink = TRUE): array {

		if($eCash['transaction']->notEmpty() and $eCash['transaction']->isPaidByAccount()) {
			return ['bank', TransactionUi::getText($eCash['transaction'])];
		}

		[$icon, $text] = self::getOperationParts($eCash['source'], $eCash['type'], $eCash, $isCashReceipts, $documentLink);

		// Seul le tiers choisi dans le formulaire d'une saisie à la main s'affiche : celui qu'une transaction tient de
		// son partenaire garde l'affichage de la ligne. Une ligne neuve n'en a pas encore
		$eThirdParty = $eCash['thirdParty'] ?? new \thirdParty\ThirdParty();

		if(
			$eCash->acceptThirdParty() and
			$eThirdParty->notEmpty()
		) {
			$text .= '  '.self::getPartyName($eThirdParty->getName());
		}

		return [$icon, $text];

	}

	/**
	 * `$documentLink` à FALSE nomme la vente ou la facture sans lien, pour un lecteur qui ne peut pas l'ouvrir.
	 */
	public static function getOperation(string $source, ?string $type = NULL, \Element $e = new Cash(), bool $isCashReceipts = FALSE, bool $documentLink = TRUE): string {
		return self::joinIcon(...self::getOperationParts($source, $type, $e, $isCashReceipts, $documentLink));
	}

	private static function getOperationParts(string $source, ?string $type, \Element $e, bool $isCashReceipts, bool $documentLink): array {

		return match($source) {

			Cash::INITIAL => [NULL, self::getText($source, $type)],
			Cash::INITIAL_CORRECTION => ['bandaid', self::getText($source, $type)],
			Cash::BALANCE => ['plus-slash-minus', self::getText($source, $type)],

			// Une ligne nomme celui qui apporte selon le plan de l'exercice de sa date, un menu ou un formulaire neuf selon celui du jour
			Cash::PRIVATE => ['person-fill', self::getText($source, $type, date: $e['date'] ?? \Clock::date())],

			Cash::BANK_MANUAL, Cash::BANK_CASHFLOW => match($type) {
				Cash::CREDIT => ['bank', self::getText($source, $type)],
				Cash::DEBIT => ['bank', self::getText($source, $type)],
			},

			Cash::OTHER => match($type) {
				Cash::CREDIT => ['three-dots', self::getText($source, $type, $isCashReceipts)],
				Cash::DEBIT => ['three-dots', self::getText($source, $type, $isCashReceipts)],
			},

			Cash::WALLET => ['coin', self::getText($source, $type).'  '.self::getPartyName($e['customer']->getName())],

			Cash::BUY_MANUAL => ['wallet', self::getText($source, $type)],
			Cash::SELL_MANUAL => ['wallet', self::getText($source, $type)],
			Cash::SELL_INVOICE => ['wallet', self::getPartyName($e['customer']->getName()).($documentLink ? self::getInvoiceButton($e['invoice']) : \selling\InvoiceUi::getName($e['invoice']))],
			Cash::INVOICING => ['wallet', self::getPartyName($e['thirdParty']->getName()).self::getInvoicingButton($e['invoicing'])],
			Cash::SELL_SALE => ['wallet', self::getPartyName($e['customer']->getName()).($documentLink ? self::getSaleButton($e['sale']) : \selling\SaleUi::getName($e['sale']))]

		};

	}

	private static function joinIcon(?string $icon, string $text): string {
		return ($icon === NULL) ? $text : \Asset::icon($icon).'  '.$text;
	}

	private static function getPartyName(string $name): string {
		return '<u class="mr-1">'.encode($name).'</u>';
	}

	private static function getSaleButton(\selling\Sale $eSale): string {
		return '<a href="'.\selling\SaleUi::url($eSale).'" class="btn btn-outline-number btn-sm">'.\selling\SaleUi::getName($eSale).'</a>';
	}

	private static function getInvoiceButton(\selling\Invoice $eInvoice): string {
		return '<a href="'.\selling\InvoiceUi::url($eInvoice).'" class="btn btn-outline-number btn-sm">'.\selling\InvoiceUi::getName($eInvoice).'</a>';
	}

	private static function getInvoicingButton(\invoicing\Invoicing $eInvoicing): string {
		return '<a href="'.\invoicing\InvoicingUi::url($eInvoicing).'" class="btn btn-outline-primary btn-xs">'.\Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem; margin-right: 0.5rem']).\invoicing\InvoicingUi::getName($eInvoicing).'</a>';
	}

	/** Une date dont l'exercice suit le plan des associations (`Cash::isOnAssociationPlan()`). */
	public static function isMemberDate(?string $date): bool {
		return ($date !== NULL and new Cash(['date' => $date])->isOnAssociationPlan());
	}

	public static function getTypeLabel(string $type, bool $isCashReceipts): string {

		return match($type) {
			Cash::DEBIT => $isCashReceipts ? s("Sortie") : s("Débit"),
			Cash::CREDIT => $isCashReceipts ? s("Entrée") : s("Crédit"),
		};

	}

	/**
	 * `$date` est celle de l'opération : un apport au plan des associations vient d'un membre, et une sortie vers un
	 * membre n'est pas un prélèvement, puisque le patrimoine de l'association n'appartient pas à ses membres (ANC 2018-06,
	 * art. 131-2). Sans date, l'apport est celui de l'exploitant.
	 */
	public static function getText(string $source, ?string $type = NULL, bool $isCashReceipts = FALSE, ?string $date = NULL): string {

		return match($source) {

			Cash::INITIAL => s("Solde initial de la caisse"),
			Cash::INITIAL_CORRECTION => s("Correction du solde initial"),
			Cash::BALANCE => s("Écart de caisse"),

			Cash::PRIVATE => self::isMemberDate($date)
				? match($type) {
					Cash::CREDIT => s("Apport d'un membre à la caisse"),
					Cash::DEBIT => s("Sortie de la caisse vers un membre"),
				}
				: match($type) {
					Cash::CREDIT => s("Apport de l'exploitant à la caisse"),
					Cash::DEBIT => s("Prélèvement par l'exploitant dans la caisse"),
				},

			Cash::BANK_MANUAL, Cash::BANK_CASHFLOW => match($type) {
				Cash::CREDIT => s("Retrait depuis la banque"),
				Cash::DEBIT => s("Dépôt à la banque"),
			},

			Cash::OTHER => match($type) {
				Cash::CREDIT => $isCashReceipts ? s("Autre recette") : s("Autre opération créditrice"),
				Cash::DEBIT => $isCashReceipts ? s("Autre sortie") : s("Autre opération débitrice"),
			},

			Cash::WALLET => match($type) {
				Cash::CREDIT => s("Encaissement d'un règlement sur une cagnotte"),
				Cash::DEBIT => s("Annulation d'encaissement de règlement sur une cagnotte"),
			},

			// Le sens dit si l'espèce entre ou sort, pas si la facture est une vente : un avoir fournisseur
			// remboursé est un encaissement sur une facture d'achat
			Cash::INVOICING => match($type) {
				Cash::CREDIT => s("Encaissement d'une facture électronique"),
				Cash::DEBIT => s("Paiement d'une facture électronique"),
			},

			Cash::BUY_MANUAL => s("Achat à un fournisseur"),
			Cash::SELL_MANUAL, Cash::SELL_INVOICE, Cash::SELL_SALE => s("Vente à un client"),

		};

	}

	/**
	 * Ce que la validation proposée emporterait et ce qui la retient, lu une fois pour la tuile « À valider »
	 * de la tête et pour le panneau qu'elle ouvre : les deux disent la même date et la même raison. NULL quand
	 * le cahier ne se valide pas d'ici ; `closeDate` vaut NULL quand il n'y a rien à valider.
	 */
	public static function getClosingState(Register $eRegister, \Collection $ccCash, ?array $monthData, \Search $search): ?array {

		if(self::assertClosing($eRegister, $search) === FALSE) {
			return NULL;
		}

		$closeDate = CashLib::getClosingDate($eRegister, $monthData);

		if($closeDate === NULL) {
			return ['closeDate' => NULL];
		}

		// Tout ce que la validation emportera, préparé par la page : en vue mensuelle, le brouillard des
		// mois d'avant part avec celui du mois affiché
		$cCashDraft = $eRegister['cCashDraftUntilClose'];

		// Le solde théorique porté par la dernière opération validée par la clôture ; à défaut,
		// le cahier reste sur son solde actuel
		$balance = $cCashDraft->notEmpty() ? $cCashDraft->first()['balance'] : $eRegister['balance'];

		// Le premier passage sous zéro, jugé par la page (`CashLib::getClosingNegative()`)
		['negative' => $negative, 'eCash' => $eCashNegative] = $eRegister['closingNegative'];

		// Un écart avec le compte Stripe refuse la clôture : elle figerait un solde dont on sait déjà
		// qu'il est faux, et une période close n'accepte plus l'écriture qui le comblerait — le
		// mouvement manquant n'aurait donc jamais sa place. Le serveur repose la question au moment
		// du geste, l'écart pouvant apparaître entre l'affichage de la carte et le clic.
		$gap = $eRegister['stripeGap'] ?? NULL;

		$gapped = ($gap !== NULL and abs($gap['gap']) >= CashSetting::STRIPE_GAP_TOLERANCE);

		$waiting = CashLib::isClosingBlocked($eRegister, $closeDate);

		$blocked = match(TRUE) {
			$negative and $eRegister->isStripeLinked() => RegisterUi::getCashAccountNegative($eRegister),
			$eCashNegative->notEmpty() => s("La caisse passe en négatif le {date} (solde théorique : {value}). Une caisse ne peut pas passer en négatif, corrigez ou complétez vos saisies avant de valider.", ['date' => \util\DateUi::textual($eCashNegative['date']), 'value' => \util\TextUi::money($eCashNegative['balance'])]),
			$negative => s("Cette période ne peut pas être validée tant que le cahier présente un solde négatif. Corrigez vos saisies avant de valider."),
			$waiting => self::getClosingWaitingText($eRegister['todoUntilClose'], $closeDate),
			$gapped => self::getClosingGapText($gap),
			default => NULL,
		};

		// Passé la clôture, ce qui reste hors du cahier sur la période n'entrerait plus à sa date
		$suggestions = $eRegister['suggestionsUntilClose'] ?? 0;
		$cashflows = $eRegister['cashflowsWithoutCashUntilClose'] ?? 0;

		return [
			'closeDate' => $closeDate,
			'cCashDraft' => $cCashDraft,
			'balance' => $balance,
			'negative' => $negative,
			'waiting' => $waiting,
			'blocked' => $blocked,
			'suggestions' => $suggestions,
			'cashflows' => $cashflows,
		];

	}

	/**
	 * La clôture, en une seule carte.
	 *
	 * Elle en remplace trois : le bandeau « votre cahier est clôturé au … », le bloc de clôture du
	 * mois, et le bouton posé dans l'en-tête du brouillard — trois endroits qui annonçaient trois
	 * dates différentes sans jamais dire laquelle allait s'appliquer.
	 *
	 * Une seule action suffit : `register:doClose` valide d'abord tout ce qui précède la date
	 * (`RegisterLib::close()`), la clôture d'une période emportant donc la validation de son
	 * brouillard.
	 */
	public function getClosing(Register $eRegister, \Collection $ccCash, ?array $monthData, \Search $search): string {

		$state = self::getClosingState($eRegister, $ccCash, $monthData, $search);

		if($state === NULL) {
			return '';
		}

		if($state['closeDate'] === NULL) {
			return self::getClosingNothing($eRegister);
		}

		['closeDate' => $closeDate, 'cCashDraft' => $cCashDraft, 'balance' => $balance, 'negative' => $negative, 'waiting' => $waiting, 'blocked' => $blocked, 'suggestions' => $suggestions, 'cashflows' => $cashflows] = $state;

		if($blocked !== NULL) {
			return self::getClosingBlocked($cCashDraft, $closeDate, $balance, $negative, ($negative === FALSE and $waiting), $blocked, $eRegister['isCashReceipts']);
		}

		if($suggestions > 0 or $cashflows > 0) {

			if($eRegister['importAndCloseOffered']) {
				return $this->getClosingImport($eRegister, $closeDate, $cCashDraft);
			}

			return self::getClosingPending($closeDate, $suggestions, $cashflows, self::assertImport($eRegister));

		}

		return self::getClosingCard($eRegister, $closeDate, $cCashDraft, $balance);

	}

	/**
	 * La carte « Valider jusqu'au … », ses conséquences et son geste. Avec $importDraft (`CashLib::getDraftAfterImport()`),
	 * elle dit aussi ce que l'import fait entrer au cahier, porte le solde d'après l'import, et son geste importe avant de
	 * valider (`register:doImportAndClose`) : le reste de ce qu'elle dit et offre est le même.
	 */
	protected static function getClosingCard(Register $eRegister, string $closeDate, \Collection $cCashDraft, ?float $balance, ?array $importDraft = NULL): string {

		$eFinancialYearEnding = self::getClosingFinancialYear($eRegister, $closeDate);

		$consequences = [];

		if($importDraft !== NULL) {

			$imports = $eRegister['cSuggestionUntilClose']->count();

			$consequences[] = ['icon' => 'box-arrow-in-down', 'text' => p("<b>L'opération à importer</b> entrera dans le cahier et sera validée.", "<b>Les {value} opérations à importer</b> entreront dans le cahier et seront validées.", $imports)];

			// Une période déjà validée n'accepte plus d'écriture : ce qui y est daté entre au premier jour ouvert
			if($importDraft['redated'] > 0) {
				$consequences[] = ['icon' => 'calendar-event', 'text' => p(
					"<b>Une opération à importer</b> est datée d'une période déjà validée jusqu'au {closed}. Elle entrera dans le cahier le {open} et non à sa date.",
					"<b>{value} opérations à importer</b> sont datées d'une période déjà validée jusqu'au {closed}. Elles entreront dans le cahier le {open} et non à leur date.",
					$importDraft['redated'],
					['closed' => \util\DateUi::textual($eRegister['closedAt']), 'open' => '<b>'.\util\DateUi::textual($eRegister->getFirstOpenDate()).'</b>']
				)];
			}

		}

		if($cCashDraft->notEmpty()) {
			$consequences[] = ['icon' => 'check2-all', 'text' => p("<b>L'opération en attente</b> sera validée.", "<b>Les {value} opérations en attente</b> seront validées.", $cCashDraft->count())];
		}

		if($eRegister['draftsBeforeMonth'] > 0) {
			$consequences[] = ['icon' => 'clock-history', 'text' => p("<b>1 opération antérieure à {month}</b> est comprise.", "<b>{value} opérations antérieures à {month}</b> sont comprises.", $eRegister['draftsBeforeMonth'], ['month' => \util\DateUi::getMonthName((int)mb_substr($closeDate, 5, 2))])];
		}

		$consequences[] = ['icon' => 'lock', 'text' => s("<b>Les opérations jusqu'au {date}</b> ne pourront plus être ajoutées, modifiées ni supprimées.", ['date' => \util\DateUi::textual($closeDate)])];
		// Même règle que le message de succès (`Cash::acceptCreate()` lu après la validation) : un cahier
		// alimenté par son compte n'accepte aucune saisie, et la validation ne retire du brouillard que
		// ce qui est daté jusqu'à la date, les brouillons d'après pouvant le laisser plein
		$entryOpen = (
			$eRegister->isFedByPartner() === FALSE and
			$eRegister['pending?']('draft') - $cCashDraft->count() < CashSetting::DRAFT_LIMIT
		);

		if($entryOpen) {
			$consequences[] = ['icon' => 'arrow-right-circle', 'text' => s("<b>Le cahier</b> reste ouvert, vous y saisissez la suite à partir du {date}.", ['date' => \util\DateUi::textual(date('Y-m-d', strtotime($closeDate.' + 1 day')))])];
		}
		$consequences[] = ['icon' => 'cash-stack', 'text' => s("<b>Le solde du cahier</b> sera arrêté à {value}.", \util\TextUi::money($balance))];

		// Valider n'importe pas : l'import au livre reste un geste à part, que l'icône du menu d'import désigne
		if($eRegister['isCashReceipts'] and $cCashDraft->notEmpty()) {
			$consequences[] = ['icon' => 'magic', 'text' => p("<b>L'opération validée</b> restera à importer dans le livre des recettes.", "<b>Les opérations validées</b> resteront à importer dans le livre des recettes.", $cCashDraft->count())];
		}

		if($eFinancialYearEnding->notEmpty()) {
			$consequences[] = self::getClosingWarning($eRegister, $eFinancialYearEnding, $closeDate);
		}

		// Un rapprochement Stripe ou SumUp peut ne jamais venir : la vente qui l'attend se signale sans retenir la clôture
		array_push($consequences, ...AwaitingUi::getClosings($eRegister, $closeDate));

		$action = ($importDraft === NULL) ?
			'<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/register:doClose').'" post-id="'.$eRegister['id'].'" post-date="'.$closeDate.'" class="btn btn-secondary" data-waiter="'.s("Validation en cours...").'">'.s("Valider").'</a>' :
			'<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/register:doImportAndClose').'" post-id="'.$eRegister['id'].'" post-date="'.$closeDate.'" class="btn btn-secondary" data-waiter="'.s("Import et validation en cours...").'">'.self::getClosingImportTitle($closeDate).'</a>';

		if($eFinancialYearEnding->notEmpty()) {
			$action .= ' <a href="'.\structure\StructureUi::urlConnected('/cash/cash:updateBalance').'&id='.$eRegister['id'].'" class="btn btn-outline-primary">'.s("Constater un écart de caisse").'</a>';
		}

		$h = '<div class="mb-2">';
			$h .= \main\DesignUi::getWeigh(
				'info',
				'lock',
				($importDraft === NULL) ? self::getClosingTitle($closeDate) : self::getClosingImportTitle($closeDate),
				$eFinancialYearEnding->notEmpty() ? s("Comptez votre caisse avant de valider.") : NULL,
				$consequences,
				[],
				FALSE
			);

			$h .= $action;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre de la carte, son bouton et le bouton du mois (`getMonthAction()`) disent la date de validation : la fin du
	 * mois, ou celle de l'exercice qui l'arrête avant.
	 */
	protected static function getClosingTitle(string $closeDate): string {

		return s("Valider jusqu'au {date}", ['date' => \util\DateUi::textual($closeDate)]);

	}

	protected static function getClosingImportTitle(string $closeDate): string {

		return s("Importer et valider jusqu'au {date}", ['date' => \util\DateUi::textual($closeDate)]);

	}

	protected static function getClosingBlocked(\Collection $cCashDraft, string $closeDate, ?float $balance, bool $negative, bool $waiting, string $blocked, bool $isCashReceipts): string {

		// Le refus se pose à plat dans le panneau, sans le bloc qui pèse une validation possible (`getClosing()`) : un
		// titre, ce que le brouillard porte, puis la raison du refus. Un solde négatif est une erreur de saisie à corriger,
		// pas une attente : titre et raison prennent alors la teinte du danger, comme sa tuile.
		$color = $negative ? 'color-danger' : 'color-secondary';

		$draft = ($cCashDraft->count() > 0) ?
			p("{value} opération à valider", "{value} opérations à valider", $cCashDraft->count()).'  ·  '.($isCashReceipts ?
				s("Solde avant validation au {date} : {value}", ['date' => \util\DateUi::textual($closeDate), 'value' => \util\TextUi::money($balance)]) :
				s("Solde théorique au {date} : {value}", ['date' => \util\DateUi::textual($closeDate), 'value' => \util\TextUi::money($balance)])) :
			s("Rien à valider  ·  Solde : {value}", \util\TextUi::money($balance));

		$h = '<h3 class="util-with-icon '.$color.'">'.\Asset::icon($waiting ? 'lock' : 'x-lg').'<span>'.($waiting ? self::getClosingTitle($closeDate) : s("Validation impossible au {value}", \util\DateUi::textual($closeDate))).'</span></h3>';
		$h .= '<div class="util-with-icon mb-1">'.\Asset::icon('cash-stack').'<span>'.$draft.'</span></div>';
		$h .= '<div class="util-with-icon mb-2 '.$color.'">'.\Asset::icon('exclamation-triangle-fill').'<span>'.$blocked.'</span></div>';

		// Les lignes qui retiennent la validation sont dans le panneau de la file
		if($waiting) {
			$h .= '<a href="'.\util\HttpUi::setArgument(\util\HttpUi::setArgument(\util\HttpUi::removeArgument(LIME_REQUEST, 'todo'), 'until', $closeDate), 'panel', 'todo').'" class="btn btn-outline-primary mb-2">'.s("Voir ces lignes").'</a>';
		}

		return $h;

	}

	/**
	 * L'exercice ouvert que cette clôture fermerait au comptage de la caisse, vide s'il n'y en a pas.
	 *
	 * `CashLib::create()` refuse toute opération dont la date satisfait `Register::isClosedByDate()`,
	 * c'est-à-dire `date <= closedAt`, et il la refuse par une exception, pas par un message. Une fois
	 * le cahier clôturé au dernier jour d'un exercice, l'écart de caisse ne peut donc plus y être
	 * daté — alors même que le point « caisse » de la clôture d'exercice exige cette clôture-là.
	 *
	 * `acceptUpdateBalance()` porte exactement la condition qui décide du bouton « Constater un écart
	 * de caisse » : cahier actif et payé en espèces. Un cahier de chèques ou de carte n'a pas de
	 * comptage à faire, et l'avertir lui demanderait un geste qui n'existe pas pour lui.
	 *
	 * La collection vient de la page, triée du plus récent au plus ancien : le dernier de ceux qui se
	 * terminent dans la période close est donc le plus ancien, celui qui perd le plus à cette clôture.
	 */
	protected static function getClosingFinancialYear(Register $eRegister, string $closeDate): \financialYear\FinancialYear {

		if($eRegister->acceptUpdateBalance() === FALSE) {
			return new \financialYear\FinancialYear();
		}

		$cFinancialYear = ($eRegister['cFinancialYearOpen'] ?? new \Collection())
			->find(fn($eFinancialYear) => $eFinancialYear['endDate'] <= $closeDate);

		return $cFinancialYear->notEmpty() ? $cFinancialYear->last() : new \financialYear\FinancialYear();

	}

	protected static function getClosingWarning(Register $eRegister, \financialYear\FinancialYear $eFinancialYear, string $closeDate): array {

		$arguments = [
			'end' => '<b>'.\util\DateUi::textual($eFinancialYear['endDate']).'</b>',
			'year' => \financialYear\FinancialYearUi::getYear($eFinancialYear),
		];

		return [
			'icon' => 'calendar-x',
			'text' => match($eRegister['isCashReceipts']) {
				TRUE => ($eFinancialYear['endDate'] === $closeDate)
					? s("<b>L'année {year}</b> se termine le {end}, dernier jour de cette validation, et n'est pas encore clôturée. Après la validation du cahier, un écart de caisse ne pourra plus être écrit dans l'année {year}.", $arguments)
					: s("<b>L'année {year}</b> se termine le {end}, avant la fin de cette validation, et n'est pas encore clôturée. Après la validation du cahier, un écart de caisse ne pourra plus être écrit dans l'année {year}.", $arguments),
				FALSE => ($eFinancialYear['endDate'] === $closeDate)
					? s("<b>L'exercice {year}</b> se termine le {end}, dernier jour de cette validation, et n'est pas encore clôturé. Après la validation du cahier, un écart de caisse ne pourra plus être écrit dans l'exercice {year}.", $arguments)
					: s("<b>L'exercice {year}</b> se termine le {end}, avant la fin de cette validation, et n'est pas encore clôturé. Après la validation du cahier, un écart de caisse ne pourra plus être écrit dans l'exercice {year}.", $arguments),
			}
		];

	}

	/**
	 * La validation d'une période dont des opérations restent à importer, quand un seul geste peut les importer puis
	 * valider (`RegisterLib::importAndClose()`) : les opérations à importer, chacune avec son import et son écart, la
	 * carte de validation et son geste, puis le brouillard du mois que la validation emporte. Une caisse qui passerait
	 * sous zéro après l'import n'a pas de geste : la carte dit pourquoi, comme pour un solde négatif sans import.
	 */
	protected function getClosingImport(Register $eRegister, string $closeDate, \Collection $cCashDraft): string {

		$cSuggestion = $eRegister['cSuggestionUntilClose'];
		$importDraft = $eRegister['importDraft'];

		// Des titres à compteur : le brouillard n'y est que nommé, la page le montre déjà sous le panneau
		$h = \main\DesignUi::getTitle('h2', s("Opérations à importer").' '.\main\DesignUi::getCounter($cSuggestion->count()));

		$h .= self::suggestionTable($eRegister, $cSuggestion, 'suggestions');

		$h .= \main\DesignUi::getTitle('h2', s("Opérations à valider").' '.\main\DesignUi::getCounter($cCashDraft->count()), class: 'mt-2');

		if($importDraft['negative'] !== NULL) {
			$h .= self::getClosingBlocked($cCashDraft, $closeDate, $importDraft['balance'], TRUE, FALSE, s("Après l'import, la caisse passerait en négatif le {date} (solde théorique : {value}). Une caisse ne peut pas passer en négatif, corrigez ou complétez vos saisies avant de valider.", ['date' => \util\DateUi::textual($importDraft['negative']['date']), 'value' => \util\TextUi::money($importDraft['negative']['balance'])]), $eRegister['isCashReceipts']);
		} else {
			$h .= self::getClosingCard($eRegister, $closeDate, $cCashDraft, $importDraft['balance'], $importDraft);
		}

		return $h;

	}

	/**
	 * La carte de clôture d'une période où il reste à faire entrer dans le cahier : des opérations à
	 * importer, des versements bancaires à rattacher. Elle dit ce qui reste et ne propose pas le bouton,
	 * pour que la clôture ne parte pas d'un clic par erreur avant eux. Clôturer reste possible depuis le
	 * menu d'une opération.
	 */
	protected static function getClosingPending(string $closeDate, int $suggestions, int $cashflows, bool $importable): string {

		$tasks = [];

		if($suggestions > 0) {
			$tasks[] = p("importez l'opération de cette période qui n'est pas encore dans le cahier", "importez les {value} opérations de cette période qui ne sont pas encore dans le cahier", $suggestions);
		}

		if($cashflows > 0) {
			$tasks[] = p("rattachez à une opération du cahier le versement bancaire de cette période", "rattachez à une opération du cahier les {value} versements bancaires de cette période", $cashflows);
		}

		$arguments = [
			'date' => \util\DateUi::textual($closeDate, \util\DateUi::DAY_MONTH),
			'tasks' => implode(s(" et "), $tasks),
		];

		$h = '<div class="util-block-info mb-2">';
			$h .= s("Pour valider jusqu'au {date}, {tasks}.", $arguments);
		$h .= '</div>';

		// Les opérations à importer sont dans le panneau de la tuile « À importer », comme les lignes qui retiennent
		// une validation dans celui de la file (`getClosingBlocked()`)
		if($suggestions > 0 and $importable) {
			$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'panel', 'import').'" class="btn btn-outline-primary mb-2">'.p("Voir cette opération", "Voir ces opérations", $suggestions).'</a>';
		}

		return $h;

	}

	/**
	 * Rien à valider : on le dit plutôt que de laisser la page muette, parce qu'un cahier libre
	 * peut rester des semaines sans que rien n'y soit validé et que l'absence de bouton ne
	 * s'explique pas d'elle-même.
	 *
	 * Le mois validé ne ferme pas le cahier : quand le cahier porte le mois qui suit la date validée,
	 * la carte y mène, pour qu'on n'aille pas ouvrir un second cahier pour continuer. Vu depuis un
	 * mois plus tardif, c'est le mois resté à valider, et la carte y mène de même.
	 */
	protected static function getClosingNothing(Register $eRegister): string {

		// Un mois pas encore fini qui porte des opérations à valider ne se valide qu'une fois fini : la carte le dit à
		// la place de la date validée, qui ne le couvre pas
		if($eRegister['monthClosableFrom'] !== NULL and $eRegister['monthDraft'] > 0) {

			$content = '';

			if($eRegister['monthNext'] !== NULL) {
				$content .= '<div class="util-card-buttons mt-1">'.self::getMonthNextButton($eRegister).'</div>';
			}

			return \main\DesignUi::getAccentCard('info', NULL, self::getClosableFromText($eRegister['monthClosableFrom'], $eRegister['monthClosableMonth']), $content, icon: 'clock');

		}

		if($eRegister['closedAt'] === NULL) {
			return '';
		}

		// Même carte que la clôture disponible, à ceci près qu'il n'y a rien à y faire : la coche
		// remplace le cadenas, et il n'y a pas de bouton de validation. Les deux disent l'état de la
		// clôture, elles ne peuvent donc pas se présenter autrement l'une que l'autre.
		if($eRegister['monthNext'] === NULL) {
			$content = '<div class="util-card-info">'.s("Il n'y a rien de plus à valider pour l'instant.").'</div>';
		} else {
			$content = '<div class="util-card-buttons mt-1">'.self::getMonthNextButton($eRegister).'</div>';
		}

		return \main\DesignUi::getAccentCard('success', NULL, s("Tout est validé jusqu'au {date}", ['date' => \util\DateUi::textual($eRegister['closedAt'])]), $content, icon: 'check-lg');

	}

	protected static function getClosingWaitingText(int $lines, string $closeDate): string {

		return p("{value} ligne bloque une validation au {date}", "{value} lignes bloquent une validation au {date}", $lines, ['date' => \util\DateUi::textual($closeDate, \util\DateUi::DAY_MONTH)]);

	}

	/**
	 * Le motif du refus opposé à un cahier Stripe en écart, à côté du bouton de clôture désactivé, avec les deux soldes que
	 * l'écart compare (`RegisterLib::getPartnerGap()`) : celui du cahier, opérations et transactions en attente
	 * comprises, et celui que le compte a rendu à la dernière synchronisation.
	 */
	protected static function getClosingGapText(array $gap): string {

		return s("Le solde de votre cahier, opérations à valider et transactions en attente comprises ({register}), ne correspond pas à celui de votre compte {icon} {partner} ({account}).", [
			'register' => \util\TextUi::money($gap['journal'] + $gap['waiting']),
			'icon' => \Asset::icon('stripe'),
			'partner' => PartnerUi::getName(Import::STRIPE),
			'account' => \util\TextUi::money($gap['balance']),
		]);

	}

	/**
	 * Les opérations du cahier en un seul tableau, sous `$title` : celles à valider puis celles validées, chacune avec
	 * son état dans la colonne « État » (planche validée le 2026-12-07). La validation, la file « À traiter » et l'import
	 * vivent dans les panneaux que le titre du mois et les tuiles ouvrent (`HeaderUi::getPanel()`).
	 *
	 * Chaque date porte le total de ses opérations dans les colonnes des montants, en petit, hors recherche, où la liste
	 * ne montre qu'une partie d'un jour. Au téléphone, ni total du jour ni solde (cash.css).
	 */
	public function getFlowList(Register $eRegister, \Collection $ccCash, \Collection $ccCashDay, \Search $search, ?int $page = NULL, string $title = '') {

		if($ccCash->empty()) {
			return $title.'<div class="util-empty">'.s("Il n'y a aucune opération à afficher.").'</div>';
		}

		$eStructure = \structure\Structure::getConnected();
		$canProof = $eStructure->canProof();

		$hasVat = $ccCash->contains(fn($cCash) => $cCash->contains(fn($eCash) => $eCash['vat'] !== NULL));
		$hasDayTotal = $search->empty();

		// Un seul état garde le libellé du solde de cet état ; mêlés, les soldes théoriques restent en italique
		if($ccCash->count() === 1 and $ccCash->offsetExists(Cash::DRAFT)) {
			$balanceLabel = $eRegister['isCashReceipts'] ? s("Solde avant validation") : s("Solde théorique");
		} else {
			$balanceLabel = s("Solde");
		}

		$h = $title;

		// Les colonnes sont celles du gabarit de .cash-flow-list (cash.css), où chaque cellule se place par sa classe : une
		// colonne que la liste n'affiche pas (TVA, solde en recherche) n'a de cellule ni en en-tête ni dans les rangs
		$h .= '<div class="util-table util-table-even util-link-cover-wide util-list-cards cash-flow-list">';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="cash-flow-list-position"></div>';
				$h .= '<div class="cash-flow-list-operation"></div>';
				$h .= '<div class="cash-flow-list-state">'.s("État").'</div>';
				$h .= '<div class="cash-flow-list-amount text-end hide-md-up">'.s("Montant").'</div>';
				$h .= '<div class="cash-flow-list-debit util-table-veil text-end hide-sm-down">'.self::getTypeLabel(Cash::DEBIT, $eRegister['isCashReceipts']).'</div>';
				$h .= '<div class="cash-flow-list-credit util-table-veil text-end hide-sm-down">'.self::getTypeLabel(Cash::CREDIT, $eRegister['isCashReceipts']).'</div>';

				if($hasVat) {
					$h .= '<div class="cash-flow-list-vat-head text-end">'.s("TVA").'</div>';
				}

				if($search->empty()) {
					$h .= '<div class="cash-flow-list-balance">'.$balanceLabel.'</div>';
				}

				$h .= '<div class="cash-flow-list-gear"></div>';
			$h .= '</div>';

			foreach($ccCash as $status => $cCash) {

				// Un jour à cheval sur la date validée reprend son titre sous chaque état
				$previousSubtitle = NULL;

				foreach($cCash as $eCash) {

					$currentSubtitle = $eCash['date'];

					if($currentSubtitle !== $previousSubtitle) {

						$eCashDay = $hasDayTotal ? $ccCashDay[$status][$currentSubtitle] : new Cash(['debit' => 0.0, 'credit' => 0.0]);

						// Le petit gris du total se pose sur le montant et non sur la cellule : `.util-annotation:empty`
						// masquerait la cellule vide, qui perdrait le voile de sa colonne
						$h .= '<div class="util-table-row cash-flow-list-day">';
							$h .= '<div class="cash-flow-list-day-label">';
								$h .= '<span>'.\util\DateUi::textual($currentSubtitle).'</span>';
							$h .= '</div>';
							$h .= '<div class="cash-flow-list-debit util-table-veil text-end hide-sm-down">'.($eCashDay['debit'] > 0 ? '<span class="util-annotation">'.\util\TextUi::money($eCashDay['debit']).'</span>' : '').'</div>';
							$h .= '<div class="cash-flow-list-credit util-table-veil text-end hide-sm-down">'.($eCashDay['credit'] > 0 ? '<span class="util-annotation">'.\util\TextUi::money($eCashDay['credit']).'</span>' : '').'</div>';
						$h .= '</div>';

						$previousSubtitle = $currentSubtitle;

					}

					$highlighted = (GET('id', 'int') === $eCash['id'] or GET('position', 'int') === $eCash['position']);
					$h .= '<div class="util-table-row cash-flow-list-row'.($highlighted ? ' row-highlight' : '').'" id="cash-'.$eCash['id'].'">';

						$h .= '<div class="cash-flow-list-position text-end">';
							if($eCash['position'] !== NULL) {
								$h .= '<span class="badge badge-reference">'.$eCash['position'].'</span>';
							}
						$h .= '</div>';

						$h .= '<div class="cash-flow-list-operation">';

							$h .= '<div class="cash-flow-list-operation-line util-with-icon">';

								$badges = '';

								if($eCash['payment']->notEmpty() and $eRegister->isCardFallback($eCash['payment'])) {
									$badges .= '<span class="badge ml-1" style="flex-shrink: 0">'.\payment\MethodUi::getName($eCash['payment']['method']).'</span>';
								}

								if($eCash['transaction']->notEmpty() and $eCash['transaction']->isReconciledAutomatically()) {
									// Le repère d'un état, sans rien à ouvrir : l'icône nue des repères (\bank\CashflowUi::getLinkIcon()), sans lien
									$badges .= '<span class="util-tooltip ml-1" data-tooltip="'.s("Rapprochée automatiquement").'">'.\Asset::icon('check2-all').'</span>';
								}

								if($this->isDisputeFunds($eCash)) {
									$badges .= TransactionUi::getDisputeBadge($eCash['transaction']);
								}

								if($canProof) {

									$tags = new \proof\ProofUi()->getTags($eCash);

									if($tags !== '') {
										$badges .= '<span class="ml-1">'.$tags.'</span>';
									}

								}

								// La marque mène à la page des rapprochements, que seul ouvre canManageAccounting(), alors que le
								// cahier s'ouvre aussi à l'observateur
								if($eStructure->canManageAccounting()) {
									$badges .= \preaccounting\ReconciliateUi::getTag($eCash, 'ml-1');
								}

								if($eCash['accountingHash'] !== NULL) {
									$badges .= '<span class="ml-1">'.\bank\CashflowUi::getLinkIcon(\structure\StructureUi::urlConnected('/journal/livre-journal', $eStructure).'&hash='.$eCash['accountingHash'].'&financialYearReset', 'journal-bookmark', match($eRegister['isCashReceipts']) {
										TRUE => s("Écritures"),
										FALSE => s("Écritures comptables"),
									}).'</span>';
								}

								// L'icône devant un seul nœud, où le libellé, le client, la vente et les badges passent à la ligne
								// comme une phrase, alignés sur le début du libellé
								if($this->isImportedOperation($eCash)) {
									[$icon, $text] = $this->getImportedOperationParts($eCash, self::isDocumentReadable($eCash));
								} else {
									[$icon, $text] = CashUi::getCashOperationParts($eCash, $eRegister['isCashReceipts'], self::isDocumentReadable($eCash));
								}

								$h .= ($icon === NULL ? '' : \Asset::icon($icon)).'<span>'.$text.$badges.'</span>';

							$h .= '</div>';

							$h .= '<div class="cash-item-details">'.$this->getDetails($eCash).'</div>';

							if(
								$eCash->offsetExists('cSaleMarket') and
								$eCash['cSaleMarket']->notEmpty()
							) {

								$h .= '<div class="cash-item-children">';
									$h .= '<span>'.s("Ventes supérieures à {value} € :", CashSetting::AMOUNT_THRESHOLD).'</span>';
									foreach($eCash['cSaleMarket'] as $eSale) {
										$h .= \selling\SaleUi::link($eSale, size: 'btn-xs');
									}
								$h .= '</div>';
							}

						$h .= '</div>';

						$h .= '<div class="cash-flow-list-state">'.self::getStateBadge($eCash).'</div>';

						// La TVA autoliquidée se dit sous le montant, celui du téléphone puis celui du débit : la colonne de la TVA ne paraît
						// qu'à partir de 1600 px (cash.css), et elle suit alors le débit
						$h .= '<div class="cash-flow-list-amount text-end hide-md-up '.self::getTypeColor($eCash).'">';
							$h .= \util\TextUi::money($eCash->getSignedAmountIncludingVat());
							if($eCash['vatAutoLiquidation']) {
								$h .= '<div class="util-annotation">'.s("TVA autoliquidée").'</div>';
							}
						$h .= '</div>';

						$h .= '<div class="cash-flow-list-debit util-table-veil text-end hide-sm-down color-danger">';
							if($eCash['type'] === Cash::DEBIT) {
								$h .= \util\TextUi::money($eCash['amountIncludingVat']);
							}
							if($eCash['vatAutoLiquidation']) {
								$h .= '<div class="util-annotation">'.s("TVA autoliquidée").'</div>';
							}
						$h .= '</div>';

						$h .= '<div class="cash-flow-list-credit util-table-veil text-end hide-sm-down color-success">';
							if($eCash['type'] === Cash::CREDIT) {
								$h .= \util\TextUi::money($eCash['amountIncludingVat']);
							}
						$h .= '</div>';

						if($hasVat) {

							// Au téléphone, l'en-tête disparaît : la cellule se nomme et porte le taux, que la suivante tient au bureau
							$h .= '<div class="cash-flow-list-vat text-end">';
								if($eCash['vat'] !== NULL) {
									$h .= '<span class="cash-flow-list-vat-label">'.s("TVA").' </span>'.\util\TextUi::money($eCash['vat']);

									if($eCash['vatRate'] !== NULL) {
										$h .= '<span class="hide-md-up util-annotation"> '.\util\TextUi::pc($eCash['vatRate'], 2).'</span>';
									}
								}
							$h .= '</div>';

							$h .= '<div class="cash-flow-list-vat-rate util-annotation hide-sm-down">';
								if($eCash['vatRate'] !== NULL) {
									$h .= \util\TextUi::pc($eCash['vatRate'], 2);
								}
							$h .= '</div>';

						}

						if($search->empty()) {

							$h .= '<div class="cash-flow-list-balance">';

								if($eCash['balance'] !== NULL) {

									$balance = \util\TextUi::money($eCash['balance']);

									$h .= match($eCash['status']) {
										Cash::DRAFT => '<span class="'.($eCash['balanceNegative'] ? 'badge badge-danger' : 'cash-item-balance-waiting').'">'.$balance.'</span>',
										Cash::VALID => $balance
									};

								}

							$h .= '</div>';

						}

						// Au téléphone, le glissé découvre les deux gestes courants de la page de l'opération
						$h .= \main\DesignUi::getListSwipe($this->getSwipe($eCash), 'div');

						// La ligne entière ouvre la page de l'opération, qui porte ses gestes, son historique et le
						// mouvement bancaire d'où l'écriture tient sa contrepartie
						$h .= '<div class="cash-flow-list-gear text-end">';
							$h .= '<a href="'.self::getOperationUrl($eCash).'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>';
						$h .= '</div>';

					$h .= '</div>';

				}

			}

		$h .= '</div>';

		if($ccCash->getFound() !== NULL and $page !== NULL) {
			$h .= \util\TextUi::pagination($page, $ccCash->getFound() / 200);
		}

		return $h;

	}

	/**
	 * L'état d'une opération, le badge de la colonne « État » et de la fiche, celui d'une facture et de son règlement.
	 */
	public static function getStateBadge(Cash $eCash): string {

		return match($eCash['status']) {
			Cash::VALID => '<span class="badge badge-success badge-dot">'.s("Validée").'</span>',
			Cash::DRAFT => '<span class="badge badge-neutral badge-dot">'.s("À valider").'</span>',
		};

	}

	// Le montant en rouge au débit, en vert au crédit, comme sur la liste des opérations bancaires
	private static function getTypeColor(Cash $eCash): string {

		return match($eCash['type']) {
			Cash::DEBIT => 'color-danger',
			Cash::CREDIT => 'color-success',
		};

	}

	/**
	 * Les opérations du mois choisi dans la frise, sous un titre qui porte le mois et, à sa droite, son geste
	 * (`getMonthAction()`).
	 */
	public function getMonthlyList(Register $eRegister, \Collection $ccCash, \Collection $ccCashDay, string $selectedMonth, ?array $closing): string {

		$title = \main\DesignUi::getTitle(
			NULL,
			'<h2 class="cash-month-title">'.mb_ucfirst(\util\DateUi::textual($selectedMonth.'-01', \util\DateUi::MONTH_YEAR)).'</h2>',
			$this->getMonthAction($eRegister, $closing, $selectedMonth),
			'mt-2'
		);

		if($ccCash->empty()) {
			return $title.'<div class="util-empty">'.s("Il n'y a aucune opération dans votre cahier de caisse pour le mois {month}.", ['month' => self::getMonthOf($selectedMonth)]).'</div>';
		}

		return $this->getFlowList($eRegister, $ccCash, $ccCashDay, new \Search(), title: $title);

	}

	// « de novembre 2026 », « d'octobre 2026 » : avril, août et octobre s'élident
	private static function getMonthOf(string $month): string {

		$label = \util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR);

		return match((int)substr($month, 5, 2)) {
			4, 8, 10 => s("d'{month}", ['month' => $label]),
			1, 2, 3, 5, 6, 7, 9, 11, 12 => s("de {month}", ['month' => $label]),
		};

	}

	/**
	 * Le geste du mois, à droite de son titre, avec dessous ce qu'il emporte ou ce qui l'attend. Le bouton nomme
	 * la date de validation (`CashLib::getClosingDate()`), le dernier jour du mois, comme le panneau qu'il ouvre.
	 * - des lignes de la file jusqu'à la date du mois : leurs gestes (`TodoUi::getGestures()`), qui ouvrent la file
	 *   bornée ; quand une transaction retient la validation, ce bouton est seul, « Valider » mènerait à un refus ;
	 * - un solde négatif, un écart avec le compte : pas de bouton, la tuile « À régulariser » le dit ;
	 * - des opérations à importer : « Importer et valider jusqu'au … » quand un seul geste peut les importer puis valider,
	 *   « Importer N opérations » sinon, ou « après l'import de N opérations » à qui ne peut pas importer ;
	 * - rien qui retienne : « Valider jusqu'au … » ;
	 * - un mois pas encore fini qui porte des opérations à valider : le jour à partir duquel il se validera, sans la date
	 *   validée, qui ne le couvre pas (`getMonthUnfinished()`) ;
	 * - rien à valider : la date validée, et le chemin vers le prochain mois à valider (`getClosingNothing()`).
	 *
	 * `$closing` est l'état de la validation proposée (`getClosingState()`), NULL pour qui ne valide pas d'ici.
	 */
	public function getMonthAction(Register $eRegister, ?array $closing, string $selectedMonth): string {

		$retained = '';
		$buttons = '';

		$closeDate = ($closing === NULL) ? NULL : $closing['closeDate'];
		$closingCase = ($closeDate === NULL) ? NULL : HeaderUi::getClosingCase($eRegister, $closing);

		if(array_sum($eRegister['todoGestures']) > 0) {

			$primary = ($closingCase === NULL or $closingCase === HeaderUi::CLOSING_WAITING or $closingCase === HeaderUi::CLOSING_CASHFLOWS);

			// Trois gestes nommés passent la largeur d'un téléphone : le libellé revient à la ligne
			$buttons .= '<a href="'.HeaderUi::urlPanel($eRegister, 'todo', $selectedMonth, TRUE).'" class="btn btn-wrap '.($primary ? 'btn-primary' : 'btn-outline-primary').'">'.TodoUi::getGestures($eRegister['todoGestures']).'</a>';

			if($closingCase === HeaderUi::CLOSING_WAITING or $closingCase === HeaderUi::CLOSING_CASHFLOWS) {
				$retained = s("avant de valider {month}", ['month' => \util\DateUi::getMonthName((int)substr($closeDate, 5, 2))]);
			}

		}

		if($closingCase === NULL) {

			if(self::assertImport($eRegister) and $eRegister['suggestionsBound'] > 0) {
				$buttons .= $this->getMonthImport($eRegister, $selectedMonth, $eRegister['suggestionsBound']);
			}

			// Seul qui valide d'ici lit à partir de quand il pourra valider ; un mois pas fini sans opération à valider
			// garde la date validée, comme son panneau (`getClosingNothing()`)
			if($eRegister['monthClosableFrom'] !== NULL and $eRegister['monthDraft'] > 0) {
				if($closing !== NULL) {
					[$retained, $buttons] = $this->getMonthUnfinished($eRegister, $buttons);
				}
			} else if(
				$buttons === '' and
				$eRegister['closedAt'] !== NULL and
				($closing !== NULL or $eRegister['closingEmpty'])
			) {
				[$retained, $buttons] = $this->getMonthNothing($eRegister);
			}

		} else if($closingCase === HeaderUi::CLOSING_SUGGESTIONS) {

			if($eRegister['importAndCloseOffered']) {
				$buttons .= '<a href="'.HeaderUi::urlPanel($eRegister, 'validate', $selectedMonth).'" class="btn btn-primary">'.\Asset::icon('lock').' '.s("Importer et valider jusqu'au {date}", ['date' => \util\DateUi::textual($closeDate, \util\DateUi::DAY_MONTH)]).'</a>';
				$retained = $this->getScopeText($eRegister['closingScope']);
			} else if(self::assertImport($eRegister)) {
				$buttons .= $this->getMonthImport($eRegister, $selectedMonth, $closing['suggestions']);
			} else {
				$retained = p("après l'import de {value} opération", "après l'import de {value} opérations", $closing['suggestions']);
			}

		} else if($closingCase === HeaderUi::CLOSING_OPEN) {

			$buttons .= '<a href="'.HeaderUi::urlPanel($eRegister, 'validate', $selectedMonth).'" class="btn btn-primary">'.\Asset::icon('lock').' '.s("Valider jusqu'au {date}", ['date' => \util\DateUi::textual($closeDate, \util\DateUi::DAY_MONTH)]).'</a>';
			$retained = $this->getScopeText($eRegister['closingScope']);

		}

		if($buttons === '' and $retained === '') {
			return '';
		}

		return '<div class="cash-month-action">'.($buttons === '' ? '' : '<div>'.$buttons.'</div>').($retained === '' ? '' : '<span class="util-annotation">'.$retained.'</span>').'</div>';

	}

	private function getMonthImport(Register $eRegister, string $selectedMonth, int $count): string {

		return '<a href="'.HeaderUi::urlPanel($eRegister, 'import', $selectedMonth, TRUE).'" class="btn btn-primary">'.p("Importer {value} opération", "Importer {value} opérations", $count).'</a>';

	}

	/**
	 * Un mois pas encore fini ne se valide pas (`CashLib::isMonthClosable()`) : ses opérations à valider disent à partir
	 * de quand, sans la date validée, qui ne le couvre pas. Le chemin vers un mois d'avant qui attend reste, comme pour
	 * un mois sans rien à valider (`getMonthNothing()`), quand rien d'autre n'occupe la place des gestes.
	 *
	 * @return array [string $retained, string $buttons]
	 */
	private function getMonthUnfinished(Register $eRegister, string $buttons): array {

		$retained = self::getClosableFromText($eRegister['monthClosableFrom'], $eRegister['monthClosableMonth']);

		if($buttons === '' and $eRegister['monthNext'] !== NULL) {
			$buttons = self::getMonthNextButton($eRegister);
		}

		return [$retained, $buttons];

	}

	private static function getClosableFromText(string $closableFrom, string $month): string {

		return s("Vous pourrez valider {month} à partir du {date}.", ['month' => \util\DateUi::getMonthName((int)substr($month, 5, 2)), 'date' => \util\DateUi::textual($closableFrom, \util\DateUi::DATE)]);

	}

	/**
	 * Un mois sans rien à valider : la date validée, et le chemin vers le prochain mois qui attend, comme la carte du
	 * panneau (`getClosingNothing()`).
	 *
	 * @return array [string $retained, string $buttons]
	 */
	private function getMonthNothing(Register $eRegister): array {

		$retained = \Asset::icon('check-lg').' '.s("Tout est validé jusqu'au {date}", ['date' => \util\DateUi::textual($eRegister['closedAt'])]);

		if($eRegister['monthNext'] === NULL) {
			return [$retained, ''];
		}

		return [$retained, self::getMonthNextButton($eRegister)];

	}

	// Le chemin vers le prochain mois qui attend (`monthNext`), que le titre du mois et la carte du panneau posent
	private static function getMonthNextButton(Register $eRegister): string {

		return '<a href="'.\structure\StructureUi::urlCash($eRegister).'&month='.$eRegister['monthNext'].'" class="btn btn-outline-primary">'.s("Aller au prochain mois à valider").'</a>';

	}

	/**
	 * Ce que la validation emporte avec le mois choisi (`CashLib::getClosingScope()`) : « octobre compris », « septembre
	 * et octobre compris », « mai à septembre compris », l'année dite quand la plage en change, ou « fin de l'exercice »
	 * quand l'exercice l'arrête avant la fin du mois.
	 */
	private function getScopeText(?array $scope): string {

		if($scope === NULL) {
			return '';
		}

		if($scope['financialYear']) {
			return s("fin de l'exercice");
		}

		if($scope['from'] === NULL) {
			return '';
		}

		['from' => $from, 'to' => $to] = $scope;

		$sameYear = (substr($from, 0, 4) === substr($to, 0, 4));
		$name = fn(string $month) => $sameYear ?
			\util\DateUi::getMonthName((int)substr($month, 5, 2)) :
			\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR);

		if($from === $to) {
			return s("{month} compris", ['month' => $name($from)]);
		} else if(date('Y-m', strtotime($from.'-01 + 1 MONTH')) === $to) {
			return s("{from} et {to} compris", ['from' => $name($from), 'to' => $name($to)]);
		} else {
			return s("{from} à {to} compris", ['from' => $name($from), 'to' => $name($to)]);
		}

	}

	/**
	 * La ligne au 416 d'un litige, et celles d'un remboursement échoué, que l'import écrit seul : leur opération dit le
	 * mouvement Stripe, pas la saisie dont elles empruntent la source.
	 */
	private function isImportedOperation(Cash $eCash): bool {
		return (
			$this->isDisputeFunds($eCash) or
			($eCash['transaction']->notEmpty() and $eCash['transaction']['source'] === Transaction::REFUND_FAILURE)
		);
	}

	/**
	 * Un litige écrit deux lignes sur la même transaction : les fonds au 416, en opération libre, et ses frais en achat.
	 */
	private function isDisputeFunds(Cash $eCash): bool {
		return (
			$eCash['source'] === Cash::OTHER and
			$eCash['transaction']->notEmpty() and
			$eCash['transaction']['source'] === Transaction::DISPUTE
		);
	}

	private function getImportedOperationParts(Cash $eCash, bool $documentLink = TRUE): array {

		$eTransaction = $eCash['transaction'];

		[$icon, $text] = match($eTransaction['source']) {
			Transaction::DISPUTE => match($eTransaction['type']) {
				Transaction::DEBIT => ['shield-exclamation', s("Fonds retenus par un litige")],
				Transaction::CREDIT => ['shield-check', s("Fonds rendus par un litige gagné")],
			},
			Transaction::REFUND_FAILURE => ['arrow-counterclockwise', s("Remboursement échoué")],
		};

		$h = '';

		if($eCash['customer']->notEmpty()) {
			$h .= self::getPartyName($eCash['customer']->getName());
		} else if($eCash['thirdParty']->notEmpty()) {
			$h .= self::getPartyName($eCash['thirdParty']->getName());
		}

		if($eCash['sale']->notEmpty()) {
			$h .= $documentLink ? self::getSaleButton($eCash['sale']) : \selling\SaleUi::getName($eCash['sale']);
		} else if($eCash['invoice']->notEmpty()) {
			$h .= $documentLink ? self::getInvoiceButton($eCash['invoice']) : \selling\InvoiceUi::getName($eCash['invoice']);
		} else if($eCash['invoicing']->notEmpty()) {
			$h .= self::getInvoicingButton($eCash['invoicing']);
		}

		return [$icon, $text.' '.$h];

	}

	/**
	 * `$withAccount` à FALSE quand le compte a sa propre rangée, sur la page de l'opération.
	 */
	protected function getDetails(Cash $eCash, bool $withAccount = TRUE): string {

		$list = [];

		if($withAccount and $eCash['accountNumber'] !== NULL) {
			$list[] = $this->getAccount($eCash);
		}

		if(
			$eCash['description'] !== NULL and
			in_array($eCash['source'], [Cash::SELL_SALE, Cash::SELL_INVOICE]) === FALSE and
			$this->isDisputeFunds($eCash) === FALSE and
			($eCash['transaction']->empty() or $eCash['transaction']->isTransfer() === FALSE or $eCash['description'] !== TransactionUi::getText($eCash['transaction']))
		) {
			$list[] = encode($eCash['description']);
		}

		if($eCash['source'] === Cash::INITIAL_CORRECTION) {
			$list[] = s("Solde initial porté à {value}", \util\TextUi::money($eCash['initialCorrected']));
		}

		if($eCash['transaction']->notEmpty()) {

			$eTransaction = $eCash['transaction'];

			$partner = TransactionUi::getPartnerName($eTransaction['partner']);
			$time = \util\DateUi::numeric($eTransaction['date'], \util\DateUi::TIME_HOUR_MINUTE);

			// Le libellé de la ligne dit déjà que le Compte pro a payé (`getCashOperation()`), le détail dit quel remboursement
			if($eTransaction->isPaidByAccount()) {
				$text = s("Remboursement {partner} de {time}", ['partner' => $partner, 'time' => $time]);
			} else if($eTransaction->isPayout()) {
				$text = s("Versement {partner}", ['partner' => $partner]);
			} else if($eTransaction->isTransfer()) {
				$text = match($eTransaction['type']) {
					Transaction::DEBIT => s("Transfert {partner} de {time}", ['partner' => $partner, 'time' => $time]),
					Transaction::CREDIT => s("Reprise de transfert {partner} de {time}", ['partner' => $partner, 'time' => $time]),
				};
			} else if($eTransaction->isRefund()) {
				$text = s("Remboursement {partner} de {time}", ['partner' => $partner, 'time' => $time]);
			} else if(
				// La vente et son écart sont ceux du groupe, les frais ceux de la seule transaction qui les a payés
				$eTransaction['reconciliation'] === Transaction::GROUP and
				$eCash['source'] === Cash::SELL_SALE
			) {
				$text = s("Plusieurs paiements {partner} du {date}", ['partner' => $partner, 'date' => \util\DateUi::numeric(substr($eTransaction['date'], 0, 10))]);
			} else {
				$text = match($eTransaction['source']) {
					Transaction::FEE => s("Frais {partner} de {time}", ['partner' => $partner, 'time' => $time]),
					Transaction::DISPUTE => s("Litige {partner} de {time}", ['partner' => $partner, 'time' => $time]),
					Transaction::REFUND_FAILURE => s("Retour de remboursement {partner} de {time}", ['partner' => $partner, 'time' => $time]),
					Transaction::UNCLASSIFIED => s("Mouvement {partner} de {time}", ['partner' => $partner, 'time' => $time]),
					Transaction::INVOICING, Transaction::SELL_INVOICE, Transaction::SELL_SALE, Transaction::WALLET, NULL => s("Paiement {partner} de {time}", ['partner' => $partner, 'time' => $time]),
				};
			}

			$list[] = TransactionUi::getPartnerIcon($eTransaction['partner']).' '.$text;

		}

		return implode(' | ', $list);

	}

	protected function getAccount(Cash $eCash): string {

		// Le compte est cherché dans le plan de l'exercice courant : une opération d'un exercice
		// antérieur peut porter un numéro qui n'y existe plus, askByClass() rend alors un élément vide
		$eAccount = $eCash['account?']()->fetch(\structure\Structure::getConnected());

		return encode($eAccount->notEmpty() ? $eAccount['name'] : $eCash['accountNumber']);

	}

	public function start(Register $eRegister): string {

		// Sur un cahier Stripe, ou un cahier que rien n'empêche de lier à son partenaire, le solde d'ouverture vient
		// du compte et de nulle part ailleurs : le saisir à la main verrouillerait la reprise à cette date
		// et ferait perdre tout l'historique antérieur. La carte qui propose de connecter ou de lier le
		// compte tient lieu de consigne.
		if($eRegister->requireStripe() or $eRegister['partnerStart']) {
			return '';
		}

		$eCash = new Cash([
			'source' => Cash::INITIAL
		]);

		$content = '<p>'.s("Le solde initial marque le point de départ de votre caisse. Toutes les opérations de ce cahier viennent après l'enregistrement du solde initial.").'</p>';
		$content .= '<p>'.s("Votre cahier de caisse peut commencer au plus tôt le {value}.", \util\DateUi::numeric(CashUi::getFirstDate())).'</p>';

		// L'affiche ne porte pas de bouton : le geste est le formulaire posé dessous, comme à la création du
		// cahier.
		$h = \main\DesignUi::getStartPoster(
			title: s("Indiquez le solde initial de la caisse"),
			word: s("solde initial"),
			content: $content
		);

		$form = new \util\FormUi();

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/cash/cash:doCreate'));
			$h .= $form->hidden('source', Cash::INITIAL);
			$h .= $form->hidden('register', $eRegister['id']);
			$h .= $form->hidden('type', Cash::CREDIT);
			$h .= $form->group(
				s("Date du solde initial"),
				$form->dynamicField($eCash, 'date')
			);
			$h .= $form->group(
				s("Solde initial"),
				$form->dynamicField($eCash, 'amountIncludingVat')
			);
			$h .= $form->group(content: $form->submit(s("Valider le solde initial"), ['data-confirm' => s("Vous ne pourrez pas modifier votre choix. Valider ce solde initial ?")]));
		$h .= $form->close();

		return $h;

	}

	public function create(Cash $eCash): \Panel {

		$eCash->expects(['source', 'register']);

		$eRegister = $eCash['register'];

		$form = new \util\FormUi();

		$h = '';

		$eTransaction = $eCash['transaction'] ?? new Transaction();

		if($eTransaction->notEmpty()) {

			$content = '';

			if($eTransaction->isPaidByAccount()) {
				$content .= '<p class="mb-0">'.s("{partner} a payé ce remboursement depuis votre Compte pro, et non sur le solde de la caisse. Cette opération rend son montant au cahier, à la date du remboursement.", ['partner' => TransactionUi::getPartnerLabel($eTransaction['partner'])]).'</p>';
			} else {
				$content .= '<p class="mb-0">'.s("Cette opération solde une transaction {partner} qui n'a pu être rapprochée. Sa date et son montant sont ceux du mouvement enregistré sur votre compte.", ['partner' => TransactionUi::getPartnerLabel($eTransaction['partner'])]).'</p>';
			}

			$h .= \main\DesignUi::getCallout('info', $content);

		}

		$h .= ($eCash['date'] === NULL) ?
			$form->openAjax(\structure\StructureUi::urlConnected('/cash/cash:create'), ['method' => 'get']) :
			$form->openAjax(\structure\StructureUi::urlConnected('/cash/cash:doCreate'));

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('register', $eRegister);
			$h .= $form->hidden('source', $eCash['source']);
			$h .= $form->hidden('type', $eCash['type']);

			if($eTransaction->notEmpty()) {
				$h .= $form->hidden('transaction', $eTransaction);
			}

			$h .= $form->group(
				s("Opération"),
				self::getCashOperation($eCash, $eRegister['isCashReceipts'])
			);

			$dateLabel = self::p('date')->label.(self::p('date')->labelAfter)($eCash);

			if($eCash['date'] === NULL) {

				$dates = $form->inputGroup(
					$form->dynamicField($eCash, 'date').
					$form->submit(s("Valider"))
				);

				$dates .= '<fieldset class="mt-1">';
					$dates .= '<legend>'.s("Utiliser un raccourci").'</legend>';

					for($day = 0; $day < 7; $day++) {

						$time = \Clock::timestamp() - $day * 86400;
						$date = date('Y-m-d', $time);

						if($eRegister->isClosedByDate($date)) {
							continue;
						}

						$dayName = \util\DateUi::getDayName(date('N', strtotime($date)));

						$dates .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'date', $date).'" class="btn btn-sm btn-outline-primary">';

							$dates .= match($day) {
								0 => s("Aujourd'hui"),
								default => $dayName.' '.\util\DateUi::numeric($date, \util\DateUi::DAY_MONTH)
							};

						$dates .= '</a> ';

					}

				$dates .= '</fieldset>';

				$h .= $form->group(
					$dateLabel,
					$dates
				);

			} else {

				$h .= $form->hidden('date', $eCash['date']);

				$h .= $this->getFields($form, $eCash);

				$h .= $form->group(
					content: $form->submit(s("Ajouter l'opération"))
				);

			}

		$h .= $form->close();

		if($eTransaction->notEmpty() and $eTransaction->isPaidByAccount()) {
			$title = s("Saisir un remboursement payé par le Compte pro {value}", RegisterUi::getBadge($eRegister));
		} else {
			$title = match($eCash['type']) {
				Cash::CREDIT => $eRegister['isCashReceipts'] ? s("Entrée dans la caisse {value}", RegisterUi::getBadge($eRegister)) : s("Créditer le cahier de caisse {value}", RegisterUi::getBadge($eRegister)),
				Cash::DEBIT => $eRegister['isCashReceipts'] ? s("Sortie de la caisse {value}", RegisterUi::getBadge($eRegister)) : s("Débiter le cahier de caisse {value}", RegisterUi::getBadge($eRegister))
			};
		}

		return new \Panel(
			id: 'panel-cash-create',
			title: $title,
			body: $h
		);

	}

	public function getFields(\util\FormUi $form, Cash $eCash, ?array $proofWriting = NULL, \Collection $cProof = new \Collection()): string {

		$h = '';

		$h .= $form->dynamicGroup($eCash, 'date', $this->getLocked($eCash));
		$h .= $form->dynamicGroup($eCash, 'description');

		if($eCash->acceptThirdParty()) {
			$h .= $form->dynamicGroup($eCash, 'thirdParty');
		}

		if($proofWriting !== NULL) {
			$h .= new \proof\ProofUi()->getWritingField($form, $proofWriting, \structure\StructureUi::urlConnected('/cash/cash:update').'&id='.$eCash['id'], 'cash');
		} else if($cProof->notEmpty()) {
			$h .= new \proof\ProofUi()->getProofsField($form, $cProof);
		}

		$h .= $this->getTreatmentFields($form, $eCash);

		return $h;

	}

	/**
	 * Date et montant d'une écriture adossée à une transaction sont ceux du compte Stripe : le champ
	 * reste affiché, et alimente le calcul de TVA, mais n'est plus saisissable.
	 */
	protected function getLocked(Cash $eCash): ?\Closure {

		if(($eCash['transaction'] ?? new Transaction())->empty()) {
			return NULL;
		}

		return function(\PropertyDescriber $d) {

			$attributes = $d->attributes;

			// Le montant pose déjà ses attributs par closure, dont dépend le calcul de TVA
			$d->attributes = fn(...$arguments) => (is_closure($attributes) ? $attributes(...$arguments) : $attributes) + ['readonly' => TRUE, 'class' => 'disabled', 'disabled' => 'disabled'];

		};

	}

	/**
	 * Ce que le traitement d'une ligne marquée décide (R-63, R-87) : le choix, les comptes et les
	 * montants. Changer de traitement redessine ce conteneur seul, et laisse en place la date et le
	 * libellé tapés.
	 */
	public function getTreatmentFields(\util\FormUi $form, Cash $eCash): string {

		$locked = $this->getLocked($eCash);

		$withoutProof = $eCash['withoutProof'] ?? NULL;
		$treatment = $eCash['missingTreatment'] ?? NULL;

		// Seule une ligne enregistrée reçoit le choix du traitement, donc l'adresse qui le redessine
		$h = '<div id="cash-treatment" '.($eCash->exists() ? 'data-url="'.\structure\StructureUi::urlConnected('/cash/cash:withoutProofTreatment').'&id='.$eCash['id'].'"' : '').'>';

			if(
				$eCash->exists() and
				$eCash->assertWithoutProof()
			) {

				\Asset::js('proof', 'withoutProof.js');

				$h .= $this->getWithoutProofField($form, $eCash);

			}

			if($treatment === \proof\WithoutProofLib::NOT_CHARGE) {
				$h .= new \proof\ProofUi()->getWithoutProofAccountField($form, $withoutProof, TRUE, 'accountNumber', $eCash['accountNumber']);
			} else {
				$h .= $this->getAccountsFields($form, $eCash);
			}

			if($eCash['vatRequired']) {

				$h .= '<div class="util-block">';
					$h .= $form->group(content: '<h3>'.s("Montants").'</h3>');
					$h .= $form->dynamicGroup($eCash, 'amountIncludingVat', $locked);
					$h .= $form->dynamicGroup($eCash, 'vatRate');

					// Un usage rare, replié par défaut : une ligne cochée s'ouvre, et ne se replie pas tant qu'elle l'est (Cash.toggleOptions())
					if($eCash['vatAutoLiquidationAccepted']) {
						$h .= $form->group(
							content: \main\DesignUi::getFold(
								\main\DesignUi::getFoldHead(s("Plus d'options"), 'Cash.toggleOptions(this)'),
								$form->dynamicField($eCash, 'vatAutoLiquidation'),
								$eCash['vatAutoLiquidation']
							),
							attributes: ['data-wrapper' => 'vatAutoLiquidation']
						);
					}

					$h .= $form->group(content: '<p class="util-annotation mb-0">'.\Asset::icon('info-circle').' '.($locked === NULL ?
						s("Les montants de TVA et HT sont automatiquement calculés lorsque vous tapez le montant TTC et le taux de TVA.") :
						s("Les montants de TVA et HT sont automatiquement calculés lorsque vous indiquez le taux de TVA.")
					).'</p>');
					$h .= $form->dynamicGroups($eCash, ['vat', 'amountExcludingVat']);
				$h .= '</div>';

			} else {
				$h .= $form->group(
					s("Montant"),
					$form->dynamicField($eCash, 'amountIncludingVat', $locked)
				);
			}

		$h .= '</div>';

		return $h;

	}

	public function getAccountsFields(\util\FormUi $form, Cash $eCash): string {

		if($eCash->acceptAssociationFunds()) {
			return $this->getAssociationFundsField($form, $eCash);
		}

		$h = '';

		if(
			in_array($eCash['source'], CashSetting::SOURCE_PRIVATE_ACCOUNTS, TRUE) and
			$eCash['date'] !== NULL and
			$eCash->acceptAccountCompletion() === FALSE and
			$eCash->getPrivateAccountByDate() === NULL
		) {
			$h .= $form->group(content: '<p class="util-annotation mb-0">'.\Asset::icon('info-circle').' '.s("Vous choisirez le compte de cette opération une fois que vous l'aurez validée.").'</p>');
		}

		if($eCash->requireAssociateAccount()) {

			if(($eCash['accountNumber'] ?? NULL) !== NULL) {
				$defaultAccount = $eCash['accountNumber'];
			} else if($eCash['cAccount']->count() === 1) {
				$defaultAccount = $eCash['cAccount']->first()['class'];
			} else if($eCash['cAccount']->empty()) {
				$defaultAccount = '';
			} else {
				$defaultAccount = NULL;
			}

			$values = $eCash['cAccount']->makeArray(fn($e) => ['label' => encode($e['name']), 'value' => $e['class']]);
			$values[] = [
				'label' => $eCash['cAccount']->empty() ? s("Un associé") : s("Un autre associé"),
				'value' => '',
				'attributes' => ['checked' => ($defaultAccount === '')],
			];

			$h .= $form->group(
				s("Compte associé"),
				$form->radios('accountNumber', $values, $defaultAccount, attributes: [
					'required' => TRUE,
					'callbackRadioContent' => fn($option) => $option['label']
				]),
				['data-wrapper' => 'accountNumber']
			);

			$h .= new \proof\ProofUi()->getAssociateField($form, 'associate', $defaultAccount === '');

		}

		if($eCash->acceptCashReceiptsNature() and $eCash['type'] === Cash::DEBIT) {

			$h .= $this->getCashReceiptsExpenseFields($form, $eCash);

		} else if($eCash->acceptCashReceiptsNature()) {

			$h .= $form->group(
				s("Nature de l'opération").\util\FormUi::asterisk(),
				$form->radios('accountNumber', [
					CashSetting::CASH_RECEIPTS_ACTIVITY_CLASS => s("Une recette de l'activité"),
					CashSetting::CASH_RECEIPTS_ASSET_SALE_CLASS => s("La vente d'un matériel, d'un bâtiment, d'une plantation ou d'un animal reproducteur"),
				], $eCash['accountNumber'], attributes: [
					'required' => TRUE,
				]),
				['data-wrapper' => 'accountNumber']
			);

		} else if($eCash->acceptAccountCompletion() and $eCash->requireAssociateAccount() === FALSE) {
			// Le seul champ que rouvre la ligne validée, même sur un cahier qui ne tient pas ses numéros
			$h .= $form->dynamicGroup($eCash, 'accountNumber*');
		} else if($eCash->acceptAccount()) {
			$h .= $form->dynamicGroup($eCash, 'accountNumber'.($eCash->requireAccount() ? '*' : ''));
		}

		return $h;

	}

	/**
	 * Le compte de fonds propres d'un apport au plan des associations, dans la liste que la règle
	 * borne (`CashSetting::ASSOCIATION_PRIVATE_CLASSES`).
	 */
	private function getAssociationFundsField(\util\FormUi $form, Cash $eCash): string {

		$labels = [
			'102' => [s("Un apport définitif"), s("Fonds propres sans droit de reprise, 102")],
			'103' => [s("Un apport que le membre peut reprendre"), s("Fonds propres avec droit de reprise, 103")],
		];

		$values = [];

		foreach(CashSetting::ASSOCIATION_PRIVATE_CLASSES as $class) {
			$values[] = [
				'label' => $labels[$class][0].'<div class="util-annotation">'.$labels[$class][1].'</div>',
				'value' => $class,
			];
		}

		$accountNumber = $eCash->isAssociationFundsClass($eCash['accountNumber'] ?? NULL) ? $eCash['accountNumber'] : NULL;

		return $form->group(
			s("Compte de l'opération").\util\FormUi::asterisk(),
			$form->radios('accountNumber', $values, $accountNumber, attributes: [
				'required' => TRUE,
				'callbackRadioContent' => fn($option) => $option['label']
			]),
			['data-wrapper' => 'accountNumber']
		);

	}

	/**
	 * La sortie « Autre » au livre des recettes : sa nature, puis le compte de l'immobilisation achetée, que
	 * la liste borne aux comptes d'achat d'investissement (`ASSET_PURCHASE_CLASSES`).
	 */
	protected function getCashReceiptsExpenseFields(\util\FormUi $form, Cash $eCash): string {

		$nature = $eCash->getCashReceiptsExpenseNature();

		$h = $form->group(
			s("Nature de l'opération").\util\FormUi::asterisk(),
			$form->radios('cashReceiptsNature', [
				CashSetting::CASH_RECEIPTS_NATURE_EXPENSE => s("Une dépense de l'activité"),
				CashSetting::CASH_RECEIPTS_NATURE_ASSET => s("L'achat d'un matériel, d'un bâtiment, d'une plantation ou d'un animal reproducteur"),
			], $nature, attributes: [
				'required' => TRUE,
			]),
			['data-wrapper' => 'cashReceiptsNature']
		);

		// Le 60 d'une dépense n'est pas un compte d'investissement : le champ part vide quand on change de nature
		$eCashAsset = clone $eCash;

		if($nature !== CashSetting::CASH_RECEIPTS_NATURE_ASSET) {
			$eCashAsset['accountNumber'] = NULL;
		}

		$h .= $form->dynamicGroup($eCashAsset, 'accountNumber*', function(\PropertyDescriber $d) use($nature) {
			$d->label = s("Compte de l'investissement");
			// Caché pour une dépense, le champ ne bloquerait pas moins l'envoi : l'oubli se refuse au serveur
			// (`Cash::accountNumber.asset`)
			$d->required = FALSE;
			$d->group = ['class' => ($nature === CashSetting::CASH_RECEIPTS_NATURE_ASSET) ? '' : 'hide'];
		});

		return $h;

	}

	/**
	 * Le choix « Sans justificatif » d'une ligne marquée, dans un conteneur qui reste en place quand le
	 * compte choisi ne le reçoit pas : le choix d'un autre compte le redessine seul (R-100b).
	 */
	public function getWithoutProofField(\util\FormUi $form, Cash $eCash): string {

		$h = '<div id="cash-without-proof" data-url="'.\structure\StructureUi::urlConnected('/cash/cash:withoutProof').'&id='.$eCash['id'].'">';

			if($eCash['withoutProof'] !== NULL) {

				$h .= new \proof\ProofUi()->getWithoutProofTreatmentField($form, $eCash, $eCash['withoutProof'], $eCash['missingTreatment'], 'isWithoutProof');

			}

		$h .= '</div>';

		return $h;

	}

	public function update(Cash $eCash): \Panel {

		$form = new \util\FormUi();

		$h = '';

		// Le panneau se redessine à chaque date changée (`Cash.reloadDate()`) : l'année de la date décide de ce qu'il demande
		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/cash/cash:doUpdate'), [
			'data-date-url' => \structure\StructureUi::urlConnected('/cash/cash:update').'&id='.$eCash['id'],
			'data-waiting-block' => '',
		]);

				$h .= $form->hidden('id', $eCash['id']);

				$h .= $form->group(
					s("Opération"),
					self::getCashOperation($eCash, $eCash['register']['isCashReceipts'])
				);

				$cCashflowMatch = $eCash->offsetExists('cCashflowMatch') ? $eCash['cCashflowMatch'] : new \Collection();

				if($cCashflowMatch->notEmpty()) {

					$options = [];

					foreach($cCashflowMatch as $eMatch) {
						$options[$eMatch['reference']] = \util\DateUi::numeric($eMatch['date']).' — '.$eMatch['description'];
					}

					$h .= $form->group(
						s("Rapprocher avec une opération bancaire"),
						$form->select('cashflow', $options, attributes: ['placeholder' => s("Ne pas rapprocher")])
					);

				}

				switch($eCash['status']) {

					case Cash::DRAFT :
						$h .= $this->getFields($form, $eCash, $eCash['proofWriting'], $eCash['cProof']);
						break;

					case Cash::VALID :
						if($eCash->acceptAccountCompletion()) {
							$h .= $this->getAccountsFields($form, $eCash);
						}
						break;

				}

			// Une ligne validée n'ouvre que son compte manquant et son rapprochement
			if(
				$eCash['status'] === Cash::VALID and
				$eCash->acceptAccountCompletion() === FALSE and
				$cCashflowMatch->empty()
			) {
				$h .= $form->group(content: '<p class="util-empty mb-0">'.s("Aucune opération bancaire ne lui correspond pour l'instant.").'</p>');
			} else {
				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);
			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-cash-update',
			title: s("Modifier une opération"),
			body: $h
		);

	}

	public function updateBalance(Register $eRegister): \Panel {

		$form = new \util\FormUi();

		$eCash = new Cash([
			'source' => Cash::BALANCE
		]);

		$h = '';

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/cash/cash:doUpdateBalance'));

			$h .= $form->hidden('id', $eRegister['id']);

			$h .= \main\DesignUi::getCallout('info', s("Vous pouvez corriger le solde indiqué dans le cahier de caisse lorsque vous constatez un écart avec le solde réel de la caisse."));

			$h .= $form->group(
				s("Date de l'opération"),
				$form->date('date', ($eRegister['closedAt'] !== null) ? date('Y-m-d', strtotime($eRegister['closedAt'].' + 1 DAY')) : '', ['oninput' => 'Cash.updateBalance(this, '.\structure\Structure::getConnected()['id'].', '.$eRegister['id'].');'])
			);

			$h .= $form->group(
				s("Solde du cahier de caisse"),
				'<b><span id="current-balance">'.\util\TextUi::money($eRegister['balance']).'</span></b>'
			);

			$h .= $form->group(
				s("Solde constaté dans la caisse"),
				$form->inputGroup(
					$form->number('balance', attributes: ['min' => 0.0, 'step' => 0.01]).
					$form->unit(s("€"))
				)
			);

			$h .= $form->dynamicGroup($eCash, 'description');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-cash-update-balance',
			title: s("Constater un écart de caisse"),
			body: $h
		);

	}

	/**
	 * Le panneau de la correction du solde initial, ouvert depuis la roue crantée du cahier : le bloc qui pèse le geste,
	 * redessiné à la frappe du solde réel (`cash:computeInitial`), puis les champs qu'il envoie.
	 */
	public function updateInitial(Register $eRegister): \Panel {

		$form = new \util\FormUi();

		$dates = $eRegister['initialCorrectionDates'];

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/cash/cash:doUpdateInitial'));

			$h .= $form->hidden('id', $eRegister);

			$h .= $this->getInitialWeigh($eRegister);

			$h .= $form->group(
				s("Date de la correction"),
				$form->date('date', $dates['min'], ['min' => $dates['min'], 'max' => $dates['max'] ?? \Clock::date()])
			);

			$h .= $form->group(
				s("Solde initial saisi"),
				'<b>'.\util\TextUi::money($eRegister['initialAmount']).'</b>'
			);

			$h .= $form->group(
				s("Solde initial réel"),
				$form->inputGroup(
					$form->number('expected', $eRegister['initialExpected'], ['min' => 0.0, 'step' => 0.01, 'oninput' => 'Cash.updateInitial(this, '.\structure\Structure::getConnected()['id'].', '.$eRegister['id'].');']).
					$form->unit(s("€"))
				)
			);

			$h .= $form->group(
				s("Correction"),
				'<b id="cash-initial-correction">'.self::getInitialCorrection($eRegister).'</b>'
			);

			$h .= $form->group(
				s("Motif").' '.\util\FormUi::asterisk(),
				$form->text('description', NULL, ['placeholder' => self::getInitialTexts($eRegister)['example']])
			);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer la correction"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-cash-update-initial',
			title: s("Corriger le solde initial"),
			body: $h
		);

	}

	/** La correction, signée : ce qu'elle ajoute au solde initial ou ce qu'elle en retire. */
	public static function getInitialCorrection(Register $eRegister): string {

		$correction = $eRegister['initialCorrection'];

		if($correction > 0) {
			return '+'.\util\TextUi::money($correction);
		} else if($correction < 0) {
			return \util\TextUi::money($correction);
		} else {
			return \util\TextUi::money(0.0);
		}

	}

	/**
	 * Ce que la correction change et ce qu'elle laisse. Quand la comptabilité garde déjà le solde initial sur le compte du
	 * cahier (`RegisterLib::getInitialKept()`), la ligne d'alerte suit la conséquence comptable, et l'écriture ne se
	 * propose que sur des à-nouveaux que la structure a saisis, la contrepartie laissée à la structure.
	 */
	public function getInitialWeigh(Register $eRegister): string {

		$money = fn(float $value): string => \util\TextUi::money($value);

		$consequences = [
			['icon' => 'lock', 'text' => s("<b>La correction</b> sera validée dès son enregistrement, sans modification ni suppression possible.")],
			['icon' => 'journal-x', 'text' => s("<b>La correction</b> ne créera <b>aucune écriture</b> en comptabilité.")],
		];

		$kept = $eRegister['initialKept'];
		$correction = $eRegister['initialCorrection'];

		// Tant qu'aucun autre solde n'est saisi, la comptabilité ne garde rien de différent
		if($kept !== [] and $correction !== 0.0) {

			$values = [
				'account' => encode($kept['accountLabel']),
				'amount' => $money($kept['amount']),
				'expected' => $money($eRegister['initialExpected']),
				'year' => \financialYear\FinancialYearUi::getYear($kept['eFinancialYear']),
			];

			$text = match($kept['type']) {
				'opening' => s("<b>Le compte {account}</b> gardera en comptabilité {amount} au lieu de {expected} dans les à-nouveaux de l'exercice {year}.", $values),
				'closed' => s("<b>Le compte {account}</b> gardera {amount} au lieu de {expected} dans l'exercice {year}, clos.", $values),
			};

			// Le compte d'un cahier ne reçoit de la saisie qu'un report à nouveau, que le Lib ne propose qu'avec un journal de
			// bilan (`RegisterLib::getInitialKept()`)
			if($kept['eJournalCode']->notEmpty()) {

				// Le compte de caisse se débite de ce que la correction ajoute à la caisse, et se crédite de ce qu'elle en retire
				$url = \structure\StructureUi::urlConnected('/journal/operation:create').'&financialYear='.$kept['eFinancialYear']['id'].'&journalCode='.$kept['eJournalCode']['id'].'&date='.$kept['eFinancialYear']['startDate'].'&account='.urlencode($eRegister['accountNumber']).'&accountLabel='.urlencode($kept['accountLabel']).'&type='.(($correction > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT).'&amount='.abs($correction).'&amountIncludingVAT='.abs($correction).'&vatRate=0&description='.urlencode(s("Correction du solde initial du cahier de caisse"));

				$text .= '<br/><a href="'.$url.'">'.s("Passer une écriture de {correction} au compte {account}", ['correction' => $money(abs($correction)), 'account' => encode($kept['accountLabel'])]).'</a>';

			}

			$consequences[] = ['icon' => 'exclamation-triangle', 'alert' => TRUE, 'text' => $text];

		}

		$texts = self::getInitialTexts($eRegister);

		if($correction !== 0.0) {
			$consequences[] = ['icon' => 'cash-stack', 'text' => $texts['balance']];
		}

		$consequences[] = match($eRegister['initialCorrections']) {
			0 => ['icon' => '1-circle', 'text' => s("<b>Ce cahier</b> n'acceptera plus qu'une correction après celle-ci.")],
			1 => ['icon' => '2-circle', 'text' => s("<b>Ce cahier</b> n'acceptera plus aucune correction après celle-ci.")],
		};

		$rest = ($eRegister['initialOthers'] > 0) ?
			[p("L'autre opération validée reste telle quelle, la correction est ajoutée comme une opération de plus.", "Les {value} autres opérations validées restent telles quelles, la correction est ajoutée comme une opération de plus.", $eRegister['initialOthers'])] :
			[];

		$weigh = \main\DesignUi::getWeigh(
			'info',
			'bandaid',
			s("Enregistrer la correction du solde initial du {date}", ['date' => \util\DateUi::numeric($eRegister['eCashInitial']['date'])]),
			$texts['rule'],
			$consequences,
			$rest,
			FALSE
		);

		return '<div id="cash-initial-weigh">'.$weigh.'</div>';

	}

	/**
	 * Les mots du panneau et de ses refus (`AlertUi`) selon ce que le cahier détient. Seuls les moyens que
	 * `Register::acceptUpdateInitial()` laisse ouverts ont un bras : un autre n'atteint pas le panneau, et l'atteindre
	 * serait un défaut à voir.
	 */
	public static function getInitialTexts(Register $eRegister): array {

		$values = [
			'before' => \util\TextUi::money($eRegister['balance']),
			'after' => \util\TextUi::money($eRegister['initialBalanceAfter']),
		];

		return match($eRegister['paymentMethod']['fqn']) {
			\payment\MethodLib::CASH => [
				'rule' => s("Cette correction vaut seulement pour une erreur de comptage au départ du cahier ; pour un écart apparu depuis, <link>saisissez un écart de caisse</link>.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/cash/cash:updateBalance').'&id='.$eRegister['id'].'">']),
				'example' => s("Billets de 20 € comptés deux fois au départ"),
				'balance' => s("<b>Le solde de la caisse</b> passera de {before} à {after}.", $values),
				'missing' => s("Indiquez le solde initial réel de la caisse."),
				'negative' => s("Avec cette correction, le solde de la caisse deviendrait négatif."),
			],
			\payment\MethodLib::CHECK => [
				'rule' => s("Cette correction vaut seulement pour une erreur de comptage au départ du cahier."),
				'example' => s("Chèque de 50 € compté deux fois au départ"),
				'balance' => s("<b>Le solde du cahier</b> passera de {before} à {after}.", $values),
				'missing' => s("Indiquez le solde initial réel du cahier."),
				'negative' => s("Avec cette correction, le solde du cahier deviendrait négatif."),
			],
			\payment\MethodLib::CARD, \payment\MethodLib::SUMUP_CARD => [
				'rule' => s("Cette correction vaut seulement pour un solde de départ faux."),
				'example' => s("Paiement par carte oublié au départ"),
				'balance' => s("<b>Le solde du cahier</b> passera de {before} à {after}.", $values),
				'missing' => s("Indiquez le solde initial réel du cahier."),
				'negative' => s("Avec cette correction, le solde du cahier deviendrait négatif."),
			],
			NULL => [
				'rule' => s("Cette correction vaut seulement pour un solde de départ faux."),
				'example' => s("Montant de départ mal reporté"),
				'balance' => s("<b>Le solde du cahier</b> passera de {before} à {after}.", $values),
				'missing' => s("Indiquez le solde initial réel du cahier."),
				'negative' => s("Avec cette correction, le solde du cahier deviendrait négatif."),
			],
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Cash::model()->describer($property, [
			'date' => s("Date de l'opération"),
			'amountIncludingVat' => s("Montant TTC"),
			'amountExcludingVat' => s("Montant HT"),
			'vat' => s("Montant de TVA"),
			'vatRate' => s("Taux de TVA"),
			'vatAutoLiquidation' => s("TVA autoliquidée"),
			'description' => s("Libellé"),
			'thirdParty' => s("Tiers"),
			'accountNumber' => s("Numéro de compte de l'opération"),
			'proofStatus' => s("Justificatif"),
			'proofReason' => s("Motif"),
			'proofReasonText' => s("Raison"),
		]);

		switch($property) {

			case 'date' :
				$d->labelAfter = function(Cash $eCash) {

					$firstOpenDate = $eCash['register']->getFirstOpenDate();

					if($firstOpenDate === NULL) {
						return '';
					}

					return \util\FormUi::info(s("La date de l'opération doit être comprise entre le {value} et aujourd'hui.", \util\DateUi::numeric($firstOpenDate)));

				};
				break;

			case 'thirdParty' :
				new \thirdParty\ThirdPartyUi()->query($d, \structure\Structure::getConnected());
				$d->label = fn(Cash $e) => match($e['source']) {
					Cash::BUY_MANUAL => s("Fournisseur"),
					Cash::SELL_MANUAL => s("Client"),
					default => s("Tiers"),
				};
				break;

			case 'type' :
				$d->values = [
					Cash::DEBIT => s("Débit"),
					Cash::CREDIT => s("Crédit")
				];
				break;

			case 'proofStatus' :
				$d->values = [
					Cash::NOT_REQUIRED => s("Sans justificatif requis"),
					Cash::MISSING => s("Justificatif manquant"),
				];
				break;

			case 'proofReason' :
				$d->field = 'radio';
				$d->values = [
					Cash::LOST => s("Perdu"),
					Cash::NOT_RECEIVED => s("Pas reçu"),
					Cash::OTHER => s("Autre"),
				];
				$d->attributes['columns'] = 3;
				$d->attributes['required'] = TRUE;
				$d->attributes['data-reason-other'] = Cash::OTHER;
				$d->attributes['onchange'] = 'ProofMissing.changeReason(this)';
				break;

			case 'proofReasonText' :
				$d->group = fn(Cash $e) => ($e['proofReason'] === Cash::OTHER) ? [] : ['class' => 'hide'];
				break;

			case 'description' :
				$d->placeholder = fn(Cash $eCash) => $eCash->requireDescription() ? s("Saisissez le motif de l'opération") : '';
				break;

			case 'amountExcludingVat' :
			case 'vat' :
				$d->type = 'float';
				$d->unit = s("€");
				break;

			case 'amountIncludingVat' :
				$d->type = 'float';
				$d->unit = s("€");
				$d->attributes = fn(\util\FormUi $form, Cash $eCash) => ($eCash->isVatSource() and $eCash['vatRequired']) ? [
					'onchange' => 'Cash.recalculateAmount(this)'
				] : [];
				break;

			// Ni cochée d'avance ni contrôlée sur la pièce : seule la structure sait d'où vient le bien et ce que porte sa facture
			case 'vatAutoLiquidation' :
				$d->groupLabel = FALSE;
				$d->field = fn(\util\FormUi $form, Cash $e) => $form->checkbox('vatAutoLiquidation', '1', [
					'checked' => $e['vatAutoLiquidation'],
					'onchange' => 'Cash.recalculateAmount(this)',
					'callbackLabel' => fn($input) => $input.' '.s("TVA autoliquidée"),
				]);
				$d->after = \util\FormUi::info(s("Pour un bien acheté dans un autre pays de l'Union européenne et ramené en France, quand le vendeur a facturé sans TVA en vous indiquant que vous la déclarez. Dans Montant TTC, tapez le montant payé, puis le taux de TVA français du bien. Un bien ou un service consommé sur place garde la TVA du pays d'achat, et vous ne déduisez cette TVA qu'avec une facture qui porte votre numéro de TVA et celui du vendeur."));
				break;

			case 'vatRate' :
				$d->unit = s("%");
				$d->attributes = [
					'onchange' => 'Cash.recalculateAmount(this)'
				];
				break;

			case 'accountNumber':
				// Sans compte, FecCashLib ne produit aucune écriture importable : la garde existe
				// déjà dans Cash::build(), le formulaire l'annonce au lieu de la faire découvrir
				$d->required = fn(Cash $e) => $e->requireAccount();
				// Sur le numéro de l'élément rendu, et non sur la ligne en base : le compte d'investissement d'une
				// dépense part vide (`getCashReceiptsExpenseFields()`)
				$d->autocompleteDefault = fn(Cash $e) => ($e->exists() and $e['accountNumber'] !== NULL) ?
					$e['account?']()->fetch(\structure\Structure::getConnected()) :
					($e['eAccount'] ?? new \account\Account());
				$d->autocompleteBody = function(\util\FormUi $form, Cash $e) {

					$bankBody = [];

					foreach(CashSetting::BANK_CLASSES as $position => $class) {
						$bankBody['classPrefixes['.$position.']'] = $class;
					}

					$assetBody = [];

					foreach(\account\AccountSetting::ASSET_PURCHASE_CLASSES as $position => $class) {
						$assetBody['classPrefixes['.$position.']'] = $class;
					}

					return ['withVat' => TRUE] + match($e['source']) {
						Cash::BANK_MANUAL => $bankBody,
						Cash::OTHER => ($e['type'] === Cash::DEBIT and $e->acceptCashReceiptsNature()) ? $assetBody : [],
						Cash::BUY_MANUAL => ['classPrefixes[0]' => '2', 'classPrefixes[1]' => '6'],
						Cash::SELL_MANUAL => ['classPrefixes[0]' => '7'],
						default => []
					} + ($e['date'] ? ['date' => $e['date']] : [])
					+ ($e['register']['accountNumber'] !== NULL ? ['classExclude[0]' => $e['register']['accountNumber']] : []);

				};

				$d->wrapper = 'accountNumber';
				new \account\AccountUi()->query($d, \structure\Structure::getConnected());
				break;

		}

		return $d;

	}

}
?>
