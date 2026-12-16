<?php
namespace cash;

/**
 * La tête de la page d'un cahier (planche validée le 2026-12-07) : le titre et sa flèche vers la liste des cahiers, la
 * fiche du cahier en bloc à boules et ses gestes en disques, les tuiles de ce qui bloque, puis la frise des mois.
 * Le geste du mois choisi se pose à droite de son titre (`CashUi::getMonthAction()`).
 */
Class HeaderUi {

	// Ce qui retient la validation proposée (`getClosingCase()`)
	const CLOSING_NEGATIVE = 'negative';
	const CLOSING_WAITING = 'waiting';
	const CLOSING_BLOCKED = 'blocked';
	const CLOSING_NEGATIVE_AFTER_IMPORT = 'negative-after-import';
	const CLOSING_SUGGESTIONS = 'suggestions';
	const CLOSING_CASHFLOWS = 'cashflows';
	const CLOSING_OPEN = 'open';

	public function __construct() {

		\Asset::css('cash', 'cash.css');

	}

	/**
	 * Le titre du cahier, sans menu ni roue : la flèche ramène à la liste des cahiers, d'où chacun s'ouvre et où vivent
	 * « Nouveau cahier » et l'archivage. `?liste` la garde ouverte à une structure qui n'a qu'un cahier. Ouvert depuis
	 * la fiche d'un justificatif, `$eProofOrigin`, elle ramène à cette fiche.
	 */
	public function getHeader(Register $eRegisterCurrent, string $search, \proof\Proof $eProofOrigin = new \proof\Proof()): string {

		return \main\DesignUi::getPageHeader(
			s("Cahier n°{value}", $eRegisterCurrent['id']),
			back: $eProofOrigin->notEmpty() ? \proof\ProofUi::urlOrigin($eProofOrigin) : \structure\StructureUi::urlCash().'?liste',
			search: $search
		);

	}

	/**
	 * La fiche du cahier en bloc à boules, ses gestes en disques à côté, comme la page d'une opération
	 * (`CashUi::view()`). `$month` est le mois que la page montre, NULL sur la liste continue : un panneau ouvert d'ici y
	 * ramène quand un geste le vide.
	 */
	public function getRecord(Register $eRegister, ?string $month): string {

		$items = '<ul class="util-record-list">';

			// Les modes reçus sont posés par la page (`RegisterMethodLib::getMethodsByRegister()`)
			$items .= \main\DesignUi::getRecordItem(s("Mode de règlement"), '<span class="cash-header-method">'.RegisterUi::getMethodsBadges($eRegister, $eRegister['cMethodReceived']).'</span>');

			// Un écart avec le compte prend la place du solde, que la rangée garde (`LedgerGapUi::getItem()`)
			if($eRegister['operations'] > 0 and $eRegister['ledgerGap'] !== NULL) {
				$items .= new LedgerGapUi()->getItem($eRegister, $eRegister['ledgerGap']);
			} else if($eRegister['operations'] > 0) {
				$items .= \main\DesignUi::getRecordItem(s("Solde"), '<span class="util-record-lead">'.\util\TextUi::money($eRegister['balance']).'</span>');
			}

			if(
				$eRegister['operations'] > 0 and
				$eRegister->isLinked()
			) {
				$items .= \main\DesignUi::getRecordItem(s("Dernière synchronisation"), self::getStateSync($eRegister));
			}

			// Au livre, valider n'importe pas : l'import au livre reste un geste à part, sur sa propre page
			if($eRegister['isCashReceipts'] and $eRegister['operationsToImport'] > 0) {
				$items .= \main\DesignUi::getRecordItem(
					s("À importer au livre"),
					'<a href="'.\structure\StructureUi::urlBase(new \structure\Structure()).'/import/ventes:synthese#'.new \preaccounting\PreaccountingUi()->getMonthAnchor($eRegister['monthToImport']).'">'.p("{value} opération", "{value} opérations", $eRegister['operationsToImport']).'</a>'
				);
			}

		$items .= '</ul>';

		return \main\DesignUi::getLayoutAside(\main\DesignUi::getRecord($items, fit: 'wide'), $this->getActions($eRegister, $month), 'md', attributes: ['class' => 'mb-2']);

	}

	/**
	 * Les gestes du cahier : la saisie à la main (`CashUi::getManualDiscs()`), la synchronisation quand elle est
	 * ancienne ou a échoué, puis les gestes rares dans « Plus d'actions ».
	 */
	protected function getActions(Register $eRegister, ?string $month): string {

		$actions = new CashUi()->getManualDiscs($eRegister);

		if($eRegister->canWrite()) {
			$actions .= self::getRefresh($eRegister);
		}

		$actions .= \main\DesignUi::getDiscMore($this->getMoreItems($eRegister, $month), $this->getMoreDanger($eRegister));

		if($actions === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$actions.'</div>';

	}

	/**
	 * Ce que la roue du titre portait, et les deux panneaux qu'une tuile ouvrait hors de tout mois : l'import entier d'un
	 * cahier non relié, la file entière d'un cahier relié, qui garde une vente écartée ou une reprise à lire.
	 */
	protected function getMoreItems(Register $eRegister, ?string $month): string {

		$items = '';

		if($eRegister->canWrite()) {

			$items .= '<a href="'.\structure\StructureUi::urlConnected('/cash/register:update').'&id='.$eRegister['id'].'" class="dropdown-item">'.s("Paramétrer le cahier").'</a>';

			if($eRegister['assertUpdateInitial']) {
				$items .= '<a href="'.\structure\StructureUi::urlConnected('/cash/cash:updateInitial').'&id='.$eRegister['id'].'" class="dropdown-item">'.s("Corriger le solde initial").'</a>';
			}

			if($eRegister['acceptLinkPartner']) {

				$partner = $eRegister->getPartnerByMethod();

				$items .= '<a href="'.PartnerUi::urlLink($eRegister, $partner).'" class="dropdown-item">'.s("Lier ce cahier à mon compte {icon} {partner}", ['icon' => PartnerUi::getLogo($partner), 'partner' => PartnerUi::getName($partner)]).'</a>';

			}

		}

		if($eRegister['operations'] > 0) {

			// Ce qui reste à importer ou à traiter a sa tuile (`getBlocking()`) ; le menu garde le panneau quand il n'a
			// rien à compter : les ventes d'un autre cahier qui attendent, la file d'un import jamais fait ou de ventes ignorées
			if(
				CashUi::assertImport($eRegister) and
				$eRegister['suggestions'] === 0 and
				$eRegister['cRegisterAwaiting']->notEmpty()
			) {
				$items .= '<a href="'.self::urlPanel($eRegister, 'import', $month).'" class="dropdown-item">'.s("Voir les opérations à importer").'</a>';
			}

			if(self::hasTodo($eRegister) and $eRegister['todo'] === 0) {
				$items .= '<a href="'.self::urlPanel($eRegister, 'todo', $month).'" class="dropdown-item">'.s("Voir la file à traiter").'</a>';
			}

		}

		return $items;

	}

	protected function getMoreDanger(Register $eRegister): string {

		if($eRegister->canWrite() === FALSE) {
			return '';
		}

		$items = '';

		if($eRegister->acceptDelete() and $eRegister->canDelete()) {
			$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/register:doDelete').'" post-id="'.$eRegister['id'].'" class="dropdown-item" data-confirm="'.s("Voulez-vous réellement supprimer de manière irréversible ce cahier de caisse ?").'">'.s("Supprimer le cahier").'</a>';
		}

		$items .= match($eRegister['status']) {
			Register::ACTIVE => '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/register:doUpdateStatus').'" post-id="'.$eRegister['id'].'" post-status="'.Register::INACTIVE.'" class="dropdown-item" data-confirm="'.RegisterUi::getDeactivateConfirm($eRegister).'">'.s("Désactiver le cahier").'</a>',
			Register::INACTIVE => $eRegister['acceptReactivate'] ? '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/register:doUpdateStatus').'" post-id="'.$eRegister['id'].'" post-status="'.Register::ACTIVE.'" class="dropdown-item">'.s("Réactiver le cahier").'</a>' : '',
		};

		return $items;

	}

	/**
	 * La file d'un cahier relié a-t-elle quelque chose à montrer ? Elle se montre même vide quand elle garde une vente
	 * écartée à reprendre, la reprise conseillée, ou un cahier jamais synchronisé, que le panneau invite à actualiser.
	 */
	protected static function hasTodo(Register $eRegister): bool {

		if($eRegister->isLinked() === FALSE) {
			return FALSE;
		}

		$neverImported = ($eRegister['eImportLast']->empty() or $eRegister['eImportLast']['processedAt'] === NULL);

		return (
			$eRegister['todo'] > 0 or
			$eRegister['salesIgnored'] > 0 or
			$eRegister['reprise'] !== NULL or
			$neverImported
		);

	}

	/**
	 * Les tuiles de ce qui bloque, une par blocage présent, nommée par le geste qui le lève ; aucune quand rien ne bloque.
	 * Un blocage retient la prochaine validation, ou empêche d'importer : ce qui attend sans rien retenir se lit dans la
	 * frise et dans le titre de son mois. Chaque tuile ouvre le panneau du geste, borné à la validation qu'elle retient.
	 *
	 * `$closing` est l'état de la validation proposée (`CashUi::getClosingState()`), NULL pour qui ne valide pas d'ici.
	 */
	public function getBlocking(Register $eRegister, ?array $closing, ?string $month, bool $hasVatGate): string {

		$tiles = self::getTileReconnect($eRegister);

		if($hasVatGate) {
			$tiles .= \main\DesignUi::getFigure(s("Régime de TVA"), s("À paramétrer"), self::urlPanel($eRegister, 'import', $month), 'order', s("avant d'importer une facture reçue"), labelTop: TRUE);
		}

		$closeDate = $eRegister['closeDate'];
		$closeMonth = ($closeDate === NULL) ? NULL : \util\DateUi::getMonthName((int)substr($closeDate, 5, 2));
		$before = ($closeMonth === NULL) ? '' : s("avant de valider {month}", ['month' => $closeMonth]);

		if($closing !== NULL and $closing['closeDate'] !== NULL) {

			$closingCase = self::getClosingCase($eRegister, $closing);

			// Le jour du premier passage sous zéro, quand le brouillard le porte ; un solde de départ négatif n'en a pas
			if($closingCase === self::CLOSING_NEGATIVE_AFTER_IMPORT) {
				$annotation = s("le {date} après l'import", ['date' => \util\DateUi::textual($eRegister['importDraft']['negative']['date'], \util\DateUi::DAY_MONTH)]);
			} else if($closingCase === self::CLOSING_NEGATIVE and $eRegister['closingNegative']['eCash']->notEmpty()) {
				$annotation = s("le {date}", ['date' => \util\DateUi::textual($eRegister['closingNegative']['eCash']['date'], \util\DateUi::DAY_MONTH)]);
			} else {
				$annotation = '';
			}

			if($closingCase === self::CLOSING_NEGATIVE or $closingCase === self::CLOSING_NEGATIVE_AFTER_IMPORT) {
				$tiles .= \main\DesignUi::getFigure(s("Solde négatif"), s("À régulariser"), self::urlPanel($eRegister, 'validate', $month, TRUE), 'danger', $annotation, labelTop: TRUE);
			}

		}

		// Un écart avec le compte Stripe refuse la validation (`RegisterLib::hasStripeGap()`), un écart avec SumUp non : il
		// reste dans la rangée de la synchronisation
		if($eRegister['stripeGap'] !== NULL and $eRegister['stripeGap']['isGap']) {
			$tiles .= \main\DesignUi::getFigure(s("Écart avec le compte"), s("À régulariser"), ($closing === NULL) ? NULL : self::urlPanel($eRegister, 'validate', $month, TRUE), 'danger', self::getGapText($eRegister), labelTop: TRUE);
		}

		// Une tuile par geste de la file, tous mois compris, chacune ouvrant son panneau sans borne. Seules les lignes jusqu'à
		// la date de validation retiennent la validation, une vente à vérifier jamais : l'annotation le dit sur la tuile
		if($eRegister['todo'] > 0) {

			foreach($eRegister['todoGesturesAll'] as $gesture => $count) {

				if($count === 0) {
					continue;
				}

				$holds = ($closeDate !== NULL and $gesture !== TodoLib::CHECK and $eRegister['todoGestures'][$gesture] > 0);

				$figure = ($gesture === TodoLib::WAIT) ? p("{value} versement", "{value} versements", $count) : p("{value} opération", "{value} opérations", $count);

				$tiles .= \main\DesignUi::getFigure($figure, TodoUi::getTileLabel($gesture), self::urlPanel($eRegister, 'todo', $month), 'order', $holds ? $before : '', labelTop: TRUE);

			}

		}

		// Tout ce qui reste à importer, tous mois compris, comme son panneau ouvert sans borne. « Importer et valider »
		// n'importe pas de facture électronique : celle d'avant la date de validation la retient, ce que dit l'annotation
		if($eRegister['suggestions'] > 0 and CashUi::assertImport($eRegister)) {

			$invoicing = $eRegister['invoicingUntilClose'];
			$annotation = ($invoicing > 0 and $before !== '') ?
				p("dont {value} facture électronique {before}", "dont {value} factures électroniques {before}", $invoicing, ['before' => $before]) :
				'';

			$tiles .= \main\DesignUi::getFigure(p("{value} opération", "{value} opérations", $eRegister['suggestions']), s("À importer"), self::urlPanel($eRegister, 'import', $month), 'order', $annotation, labelTop: TRUE);

		}

		if($tiles === '') {
			return '';
		}

		return \main\DesignUi::getFigures([$tiles], 'mb-2', 'overflow');

	}

	/**
	 * Un cahier relié dont le compte retire l'accès reste relié : chaque import échoue jusqu'à la reconnexion. La tuile
	 * mène où le prestataire se reconnecte ; un prestataire qui n'en donne pas l'adresse le dit ailleurs.
	 */
	public static function getTileReconnect(Register $eRegister): string {

		if(
			$eRegister->empty() or
			$eRegister->isLinked() === FALSE or
			$eRegister['partnerAccount']['state'] !== PartnerLib::ACCOUNT_REVOKED
		) {
			return '';
		}

		$url = PartnerUi::urlReconnect($eRegister, $eRegister->getPartner());

		if($url === NULL) {
			return '';
		}

		$revokedAt = $eRegister['partnerAccount']['revokedAt'];

		return \main\DesignUi::getFigure(
			PartnerUi::getName($eRegister->getPartner()),
			s("À reconnecter"),
			$url,
			'danger',
			($revokedAt === NULL) ? s("accès au compte retiré") : s("accès au compte retiré le {date}", ['date' => \util\DateUi::numeric($revokedAt, \util\DateUi::DATE)]),
			labelTop: TRUE
		);

	}

	/**
	 * La frise de l'année du mois choisi, ses flèches vers l'année d'avant et celle d'après. Chaque case ouvre son mois :
	 * un mois validé garde sa coche, un mois qui attend dit ce qui lui reste à faire en un chiffre (`remaining`,
	 * `CashLib::fillMonthsRemaining()`), un mois sans rien à faire ou hors de la vie du cahier son tiret.
	 */
	public function getTimeline(Register $eRegister, array $monthsByYear, string $selectedMonth, ?string $yearBefore, ?string $yearAfter): string {

		$year = (int)substr($selectedMonth, 0, 4);
		$months = $monthsByYear[$year];
		$url = fn(?string $month) => ($month === NULL) ? NULL : \structure\StructureUi::urlCash($eRegister).'&month='.$month;

		$h = '<div class="util-card mb-2">';

			$h .= '<div class="util-title-main mb-1">';
				$h .= '<h3 class="mb-0">'.$year.'</h3>';
				$h .= \main\DesignUi::getPeriodSteps($url($yearBefore), '', $url($yearAfter));
			$h .= '</div>';

			$h .= '<div class="util-timeline">';

				for($number = 1; $number <= 12; $number++) {

					$month = sprintf('%d-%02d', $year, $number);
					$name = '<small>'.mb_ucfirst(\util\DateUi::getMonthName($number, type: 'short')).'</small>';
					$selected = ($month === $selectedMonth) ? ' util-timeline-selected' : '';

					if(array_key_exists($month, $months) === FALSE) {
						$h .= '<span class="util-timeline-month util-timeline-none'.$selected.'">'.$name.'<b>–</b></span>';
						continue;
					}

					$monthData = $months[$month];

					if($monthData['closed'] and $monthData['count'] > 0) {
						[$state, $value] = ['util-timeline-done', \Asset::icon('check-lg')];
					} else if($monthData['closed'] === FALSE and $monthData['remaining'] > 0) {
						[$state, $value] = ['util-timeline-todo', $monthData['remaining']];
					} else {
						[$state, $value] = ['util-timeline-none', '–'];
					}

					$h .= '<a href="'.$url($month).'" class="util-timeline-month '.$state.$selected.'">'.$name.'<b>'.$value.'</b></a>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'adresse du panneau d'un geste. `$bound` le borne à la validation du mois (`?bound`, `index.p.php`) : ouvert
	 * depuis le titre du mois ou une tuile, il montre ce que leur nombre compte.
	 */
	public static function urlPanel(Register $eRegister, string $panel, ?string $month, bool $bound = FALSE): string {

		return \structure\StructureUi::urlBase(new \structure\Structure()).'/cahier-de-caisse/panneau?register='.$eRegister['id'].'&panel='.$panel.($month !== NULL ? '&month='.$month : '').($bound ? '&bound' : '');

	}

	/**
	 * Ce lecteur peut-il ouvrir ce panneau ? Chaque panneau répond par la condition du geste qui l'ouvre, au titre du mois,
	 * dans une tuile ou dans « Plus d'actions », que sa route repose : ouvert par son adresse à qui ne peut pas y agir, un
	 * panneau d'écriture se montrerait vide et dirait qu'il n'y a rien quand quelque chose attend.
	 */
	public static function assertPanel(Register $eRegister, string $panel, \Search $search): bool {

		return match($panel) {
			'import' => CashUi::assertImport($eRegister),
			'validate' => CashUi::assertClosing($eRegister, $search),
			'todo' => $eRegister->isLinked(),
		};

	}

	/**
	 * Rouvre le panneau d'où est parti un geste qui a rechargé la page, comme `getLinkOpen()` rouvre la liaison.
	 */
	public function getPanelOpen(Register $eRegister, string $panel, ?string $month, bool $bound): string {

		return '<div '.attr('onrender', 'history.removeArgument("panel"); history.removeArgument("bound"); new Ajax.Navigation(this).url("'.self::urlPanel($eRegister, $panel, $month, $bound).'").fetch()').'></div>';

	}

	public static function getPanelEmpty(string $panel): string {

		return '<div class="util-empty">'.match($panel) {
			'import' => s("Plus rien à importer."),
			'todo' => s("Plus rien à traiter."),
			'validate' => s("Rien à valider."),
		}.'</div>';

	}

	public function getPanel(Register $eRegister, string $panel, string $body): \Panel {

		if($body === '') {
			$body = self::getPanelEmpty($panel);
		}

		return new \Panel(
			id: 'panel-cash-register',
			title: match($panel) {
				'import' => ($eRegister['isCashReceipts'] and $eRegister['operationsToImport'] > 0) ? s("À importer au cahier") : s("À importer"),
				'todo' => s("À traiter"),
				'validate' => s("À valider"),
			},
			subTitle: RegisterUi::getName($eRegister),
			body: $body,
			close: 'reload'
		);

	}

	/**
	 * Ce qui retient la validation proposée, la première raison dans cet ordre : un solde négatif, une transaction à
	 * traiter, un écart avec le compte, un solde que l'import ferait passer sous zéro, des opérations à importer, des
	 * versements à rattacher. Le panneau n'offre pas « Importer et valider » à une caisse que l'import ferait passer sous
	 * zéro (`CashUi::getClosingImport()`) : le titre du mois dit alors ce qui retient la validation, pas ce qu'elle
	 * attend. Quand il l'offre, le solde négatif est celui d'après l'import (`CashLib::getClosingNegative()`) : le
	 * brouillard seul ne retient rien.
	 */
	public static function getClosingCase(Register $eRegister, array $closing): string {

		if($closing['negative']) {
			return self::CLOSING_NEGATIVE;
		} else if($closing['waiting']) {
			return self::CLOSING_WAITING;
		} else if($closing['blocked'] !== NULL) {
			return self::CLOSING_BLOCKED;
		} else if(
			$eRegister['importAndCloseOffered'] and
			$eRegister['importDraft']['negative'] !== NULL
		) {
			return self::CLOSING_NEGATIVE_AFTER_IMPORT;
		} else if($closing['suggestions'] > 0) {
			return self::CLOSING_SUGGESTIONS;
		} else if($closing['cashflows'] > 0) {
			return self::CLOSING_CASHFLOWS;
		} else {
			return self::CLOSING_OPEN;
		}

	}

	/**
	 * La synchronisation du compte relié, rangée du bloc à boules : quand une transaction manque, c'est la première chose
	 * à vérifier.
	 *
	 * Un import qui a échoué s'y affiche comme les autres, avec sa date et le nombre de mouvements
	 * qu'il n'a pas su écrire. Sans cela, un échec ne laisse aucune trace à l'écran une fois le
	 * message de l'actualisation passé, alors qu'il manque des transactions au cahier et que le
	 * solde va s'écarter de celui du compte.
	 */
	protected static function getStateSync(Register $eRegister): string {

		$eImportLast = $eRegister['eImportLast'];

		$failed = count($eImportLast['result']['failed'] ?? []);
		$error = ($eImportLast->notEmpty() and $eImportLast['status'] === Import::ERROR);

		if($eImportLast->empty() or $eImportLast['processedAt'] === NULL) {
			$value = '<span class="color-muted">'.s("Jamais").'</span>';
		} else {
			$value = \util\DateUi::numeric($eImportLast['processedAt'], \util\DateUi::DATE_HOUR_MINUTE);
		}

		$more = '';

		if($error) {

			$more .= '<div class="util-annotation color-danger">';
				$more .= \Asset::icon('exclamation-triangle-fill').' ';
				$more .= ($failed > 0) ?
					p("{value} mouvement non importé, à relancer", "{value} mouvements non importés, à relancer", $failed) :
					s("La dernière synchronisation a échoué");
			$more .= '</div>';

		}

		$more .= PartnerUi::getImportWarnings($eImportLast['result'] ?? [], $eRegister->getPartner());

		if($error === FALSE) {
			$more .= self::getStateGap($eRegister);
		}

		return ($more === '') ? $value : '<div>'.$value.$more.'</div>';

	}

	/**
	 * La synchronisation du compte relié, disque des gestes du cahier, quand la dernière est ancienne ou a échoué. Un
	 * import raté se rejoue sans attendre le délai, sa fenêtre étant reprise au passage suivant. Le disque n'est posé
	 * qu'avec le droit d'écrire, que la route exige aussi.
	 */
	protected static function getRefresh(Register $eRegister): string {

		if($eRegister->acceptPartnerImport() === FALSE) {
			return '';
		}

		$eImportLast = $eRegister['eImportLast'];

		$stale = (
			$eImportLast->empty() or
			$eImportLast['status'] === Import::ERROR or
			$eImportLast['processedAt'] === NULL or
			$eImportLast['processedAt'] < date('Y-m-d H:i:s', \Clock::shift('- '.CashSetting::STRIPE_REFRESH_DELAY))
		);

		if($stale === FALSE) {
			return '';
		}

		return \main\DesignUi::getDiscLink(s("Synchroniser"), 'arrow-repeat', [
			'data-ajax' => \structure\StructureUi::urlConnected('/cash/transaction:doRefresh'),
			'post-id' => $eRegister['id'],
			'data-waiter' => s("Actualisation en cours..."),
		]);

	}

	/**
	 * Ce que le cahier doit au compte et ne rend pas, sous la synchronisation qui aurait dû l'apporter. Rien à dire quand
	 * aucun solde n'a été relevé, ni quand la dernière synchronisation a échoué : elle porte alors sa propre alerte, et
	 * l'écart n'est que sa conséquence.
	 */
	protected static function getStateGap(Register $eRegister): string {

		$gap = $eRegister['stripeGap'] ?? $eRegister['sumupGap'];

		if($gap === NULL) {
			return '';
		}

		if($gap['isGap'] === FALSE) {
			return '<div class="util-annotation color-success">'.\Asset::icon('check-lg').' '.s("Conforme au compte").'</div>';
		}

		return '<div class="util-annotation color-danger">'.\Asset::icon('exclamation-triangle-fill').' '.self::getGapText($eRegister).'</div>';

	}

	/**
	 * L'écart avec le compte relié, dit par son montant et par son sens : la rangée de la synchronisation et la tuile
	 * « À régulariser » le disent de la même phrase. `gap` vaut le solde du compte moins le cahier et les transactions en
	 * attente (`RegisterLib::getPartnerGap()`) : positif, l'argent est au compte et manque au cahier ; négatif, le cahier
	 * compte de l'argent que le compte n'a pas.
	 */
	public static function getGapText(Register $eRegister): string {

		$gap = ($eRegister['stripeGap'] ?? $eRegister['sumupGap'])['gap'];
		$value = \util\TextUi::money(abs($gap));

		if($gap > 0) {
			return p("{value} manque dans le cahier", "{value} manquent dans le cahier", abs($gap), ['value' => $value]);
		} else {
			return p("{value} manque sur votre compte {partner}", "{value} manquent sur votre compte {partner}", abs($gap), ['value' => $value, 'partner' => PartnerUi::getName($eRegister->getPartner())]);
		}

	}

	/**
	 * Une pile du panneau d'import ou de la file, dépliée : le panneau est déjà le geste qui ouvre la liste,
	 * un repli de plus n'y ferait que cacher ce qu'on est venu voir.
	 */
	public static function getSummaryStack(string $argument, string $icon, string $label, int $count, string $body = '', ?string $info = NULL, ?string $anchor = NULL): string {

		// Une pile qui peut se répéter dans le panneau passe son ancre, sans quoi deux piles porteraient le même id
		$anchor ??= 'cash-stack-'.$argument;

		// L'épaisseur annonce ce qui est empilé dessous
		$layers = min($count, 3);

		$h = '<div id="'.$anchor.'" class="cash-stack util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').' util-deck-open mb-2">';

			$h .= \main\DesignUi::getDeckHead($icon, 'accounting', $label, $info ?? '');

			$h .= '<div class="util-deck-fold"><div class="util-deck-content">'.$body.'</div></div>';

		$h .= '</div>';

		return $h;

	}

	public function getPartnerStart(Register $eRegisterCurrent): string {

		if(
			$eRegisterCurrent->empty() or
			$eRegisterCurrent['partnerStart'] === FALSE
		) {
			return '';
		}

		return PartnerUi::getStart($eRegisterCurrent, $eRegisterCurrent->getPartnerByMethod());

	}

	/**
	 * La carte d'un cahier dont le mode lit un compte et qui n'y est pas relié : ce n'est pas un blocage, elle reste une
	 * carte, sous la frise.
	 */
	public function getPartnerUnlinked(Register $eRegisterCurrent): string {

		if($eRegisterCurrent->isLinked() or $eRegisterCurrent['partnerUnlinked'] === FALSE) {
			return '';
		}

		return PartnerUi::getUnlinked($eRegisterCurrent, $eRegisterCurrent->getPartnerByMethod());

	}

	public function getLinkOpen(Register $eRegisterCurrent): string {

		$url = PartnerUi::urlLink($eRegisterCurrent, $eRegisterCurrent->getPartnerByMethod());

		return '<div '.attr('onrender', 'history.removeArgument("link"); new Ajax.Navigation(this).url("'.$url.'").fetch()').'></div>';

	}

}
?>
