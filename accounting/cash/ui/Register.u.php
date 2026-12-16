<?php
namespace cash;

class RegisterUi {

	public function __construct() {

		\Asset::css('cash', 'cash.css');
		\Asset::js('cash', 'cash.js');

	}

	public static function getName(Register $eRegister): string {

		$eRegister->expects([
			'paymentMethod' => ['name']
		]);

		return s("Cahier n°{position} {method}", [
			'position' => $eRegister['id'],
			'method' => '<span style="margin-left: 0.25rem">'.self::getBadge($eRegister).'</span>'
		]);

	}

	/**
	 * La question posée avant de désactiver le cahier. Elle dit combien d'opérations validées restent hors de la
	 * comptabilité, et pour quel montant, puisqu'elles n'y entreront plus (`CashLib::whereForAccounting()`).
	 */
	public static function getDeactivateConfirm(Register $eRegister): string {

		$eRegister->expects(['notImported', 'isCashReceipts']);

		$notImported = $eRegister['notImported'];

		$h = s("Vous ne pourrez plus ajouter de nouvelles opérations dans ce cahier et les éventuelles opérations non validées seront supprimées.");

		if($notImported['nCash'] > 0) {

			$arguments = ['value' => \util\TextUi::number($notImported['nCash']), 'amounts' => self::getNotImportedAmounts($notImported)];

			$h .= ' '.($eRegister['isCashReceipts']
				? p("{value} opération validée, de {amounts}, n'est pas encore dans votre livre des recettes et n'y entrera plus.", "{value} opérations validées, de {amounts}, ne sont pas encore dans votre livre des recettes et n'y entreront plus.", $notImported['nCash'], $arguments)
				: p("{value} opération validée, de {amounts}, n'est pas encore en comptabilité et n'y entrera plus.", "{value} opérations validées, de {amounts}, ne sont pas encore en comptabilité et n'y entreront plus.", $notImported['nCash'], $arguments));

		}

		return $h.' '.s("Continuer ?");

	}

	/**
	 * Les montants des opérations validées hors comptabilité (`CashLib::getNotImportedTotals()`), sans le sens qui n'en
	 * a aucune, et chacun accordé au nombre d'opérations de son sens.
	 */
	public static function getNotImportedAmounts(array $notImported): string {

		$credit = p("{value} d'encaissement", "{value} d'encaissements", $notImported['nCredit'], ['value' => \util\TextUi::money($notImported['credit'])]);
		$debit = p("{value} de sortie", "{value} de sorties", $notImported['nDebit'], ['value' => \util\TextUi::money($notImported['debit'])]);

		if($notImported['nDebit'] === 0) {
			return $credit;
		} else if($notImported['nCredit'] === 0) {
			return $debit;
		} else {
			return s("{credit} et {debit}", ['credit' => $credit, 'debit' => $debit]);
		}

	}

	/**
	 * Le nom du cahier sans sa pastille, pour un lien posé dans une phrase : dans un message d'erreur, une
	 * pastille pleine pèserait plus que le refus et écarterait ses lignes.
	 */
	public static function getNameText(Register $eRegister): string {

		$eRegister->expects([
			'paymentMethod' => ['name']
		]);

		return s("Cahier n°{position} {method}", [
			'position' => $eRegister['id'],
			'method' => encode($eRegister['paymentMethod']['name'])
		]);

	}

	/** Les pastilles du cahier, son mode puis ceux qu'il reçoit, partout où le cahier se nomme. */
	public static function getBadge(Register $eRegister): string {

		return self::getMethodsBadges($eRegister, self::getMethodsReceived($eRegister));

	}

	/** Les mêmes modes en texte, pour une liste de choix : « Carte bancaire + Carte bancaire par Square ». */
	public static function getMethodsText(Register $eRegister): string {

		return implode(' + ', self::getMethodNames($eRegister, self::getMethodsReceived($eRegister)));

	}

	/**
	 * Les modes que reçoit le cahier, lus une fois par structure (`RegisterMethodLib::getByStructure()`) : le cahier
	 * se nomme sur des dizaines d'écrans, dont aucune page ne peut préparer les modes de chaque cahier qu'elle montre.
	 */
	private static function getMethodsReceived(Register $eRegister): \Collection {

		return RegisterMethodLib::getMethodsByRegister($eRegister);

	}

	/**
	 * Le mode du cahier, puis chacun de ceux qu'il reçoit (`RegisterMethodLib`), dans l'ordre où ils ont été cochés.
	 *
	 * @return list<string>
	 */
	public static function getMethodNames(Register $eRegister, \Collection $cMethodReceived): array {

		$eRegister->expects([
			'paymentMethod' => ['name']
		]);

		return [$eRegister['paymentMethod']['name'], ...$cMethodReceived->makeArray(fn(\payment\Method $eMethod) => $eMethod['name'])];

	}

	/** Une pastille par mode, reliées par « + » : « Carte bancaire + Carte bancaire par Square ». */
	public static function getMethodsBadges(Register $eRegister, \Collection $cMethodReceived): string {

		return implode(' + ', array_map(fn(string $name) => self::getMethodBadge($eRegister, $name), self::getMethodNames($eRegister, $cMethodReceived)));

	}

	/** La pastille d'un mode du cahier, à la couleur du cahier comme `getBadge()`. */
	public static function getMethodBadge(Register $eRegister, string $name): string {

		return '<span class="badge" style="'.\util\ColorUi::getBadgeStyle($eRegister['color']).'">'.encode($name).'</span>';

	}

	/** Une phrase par exercice qui reçoit une écriture, et une par somme que le changement de compte ne reporte pas. */
	private static function getCashAccountTransferInfo(Register $e): string {

		$transfers = array_filter($e['cashAccountTransfers'], fn($transfer) => $transfer['amount'] !== 0.0);
		$credited = array_filter($e['cashAccountTransfers'], fn($transfer) => $transfer['credited'] !== 0.0);
		$rests = array_merge(...array_column($e['cashAccountTransfers'], 'rests'));

		if($transfers === [] and $rests === []) {
			return '';
		}

		$account = encode($e['accountNumber']);

		if(count($transfers) === 1 and $credited === [] and $rests === []) {
			return '<p>'.s("La part de ce cahier sur le compte de caisse {account} est de {amount} au grand livre. En changeant de compte, vous passez l'écriture qui la reporte sur le nouveau compte.", [
				'account' => $account,
				'amount' => \util\TextUi::money(array_first($transfers)['amount']),
			]).'</p>';
		}

		$h = '';

		if($transfers === []) {
			$h .= '<p>'.s("En changeant de compte, vous ne passez aucune écriture de report.").'</p>';
		}

		foreach($transfers as $transfer) {
			$h .= '<p>'.s("En changeant de compte, vous passez dans l'exercice {year} l'écriture qui reporte {amount} du compte de caisse {account} sur le nouveau compte.", [
				'year' => \financialYear\FinancialYearUi::getYear($transfer['financialYear']),
				'amount' => \util\TextUi::money($transfer['amount']),
				'account' => $account,
			]).'</p>';
		}

		foreach($credited as $transfer) {
			$h .= '<p>'.s("Une fois les à-nouveaux de l'exercice {year} calculés, le compte de caisse {account} y aura un solde créditeur, dont {amount} provenant des écritures de report des exercices précédents. {siteName} ne solde pas ce compte.", [
				'year' => \financialYear\FinancialYearUi::getYear($transfer['financialYear']),
				'account' => $account,
				'amount' => \util\TextUi::money($transfer['credited']),
			]).'</p>';
		}

		foreach($rests as $rest) {

			$arguments = [
				'kept' => \util\TextUi::money($rest['amount']),
				'year' => \financialYear\FinancialYearUi::getYear($rest['financialYear']),
				'account' => $account,
			];

			if($rest['cause'] === 'opening') {
				$h .= '<p>'.s("Le changement de compte ne reporte pas {kept} des exercices précédents, car les à-nouveaux de l'exercice {year} sur le compte {account} sont de {opening}, alors que l'exercice {yearPrevious} laisse sur ce compte un solde de {balance} avant le changement.", $arguments + [
					'opening' => \util\TextUi::money($rest['opening']),
					'yearPrevious' => \financialYear\FinancialYearUi::getYear($rest['financialYearPrevious']),
					'balance' => \util\TextUi::money($rest['balance']),
				]).'</p>';
			} else {
				$h .= '<p>'.s("Le changement de compte ne reporte pas {kept} de la part de ce cahier dans l'exercice {year}, car le solde du compte {account} n'y est pas suffisant, avec les à-nouveaux actuels ou avec les à-nouveaux recalculés.", $arguments).'</p>';
			}

		}

		return $h;

	}

	/** Le libellé de l'OD qui reporte le solde du compte de caisse quitté par le cahier. Une donnée de l'écriture, pas du HTML. */
	public static function getCashAccountTransferDescription(Register $eRegister, string $accountLabelFrom, string $accountLabelTo): string {

		return s("Report du compte {from} sur le compte {to}, changement de compte du cahier n°{position}", [
			'from' => $accountLabelFrom,
			'to' => $accountLabelTo,
			'position' => $eRegister['id'],
		]);

	}

	/** Le libellé de l'OD qui reporte aussi son solde initial. Une donnée de l'écriture, pas du HTML. */
	public static function getInitialTransferDescription(Register $eRegister, string $accountLabelFrom, string $accountLabelTo): string {

		return s("Report du solde initial du compte {from} sur le compte {to}, changement de compte du cahier n°{position}", [
			'from' => $accountLabelFrom,
			'to' => $accountLabelTo,
			'position' => $eRegister['id'],
		]);

	}

	/**
	 * Ce que cocher la case affirme, puis, case cochée, l'écriture qu'elle enregistre dans chaque exercice, et, case
	 * décochée, ce qui reste sur le compte quitté. Le compte choisi et la case décident de ce qui est visible
	 * (`CashRegister.applyInitialTransfer()`).
	 */
	private static function getInitialTransferInfo(Register $e): string {

		$account = encode($e['accountNumber']);
		$initials = array_filter($e['cashAccountTransfers'], fn($transfer) => $transfer['initial'] !== 0.0);
		$amount = \util\TextUi::money(array_first($initials)['initial']);

		$h = \util\FormUi::info('<p>'.s("En cochant cette case, vous confirmez que les {amount} du solde initial de ce cahier étaient sur votre compte Stripe, et non en espèces dans une caisse.", ['amount' => $amount]).'</p>');

		$h .= '<div class="cash-register-initial-checked form-info-ancestor hide">';

		foreach($initials as $transfer) {

			$h .= '<p class="mt-1">'.s("Cette écriture de {amount} sera automatiquement enregistrée dans votre journal des opérations diverses de l'exercice {year} :", [
				'amount' => \util\TextUi::money($transfer['initial']),
				'year' => \financialYear\FinancialYearUi::getYear($transfer['financialYear']),
			]).'</p>';

			$h .= '<table class="tr-even form-info-ancestor">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Compte").'</th>';
						$h .= '<th class="text-end">'.s("Débit (€)").'</th>';
						$h .= '<th class="text-end">'.s("Crédit (€)").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					$h .= '<tr>';
						$h .= '<td class="cash-register-initial-account">'.s("Nouveau compte").'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::number($transfer['initial'], 2).'</td>';
						$h .= '<td></td>';
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td>'.$account.'</td>';
						$h .= '<td></td>';
						$h .= '<td class="text-end">'.\util\TextUi::number($transfer['initial'], 2).'</td>';
					$h .= '</tr>';
				$h .= '</tbody>';
			$h .= '</table>';

		}

		$opening = '';
		$eFinancialYearPrevious = new \financialYear\FinancialYear();

		foreach($e['cashAccountTransfers'] as $transfer) {

			if(
				$transfer['provisional'] and
				$transfer['initial'] === 0.0 and
				$transfer['opening'] !== NULL and
				$transfer['opening'] !== 0.0
			) {
				$opening .= '<p>'.s("Les à-nouveaux que vous avez saisis sur le compte {account} dans l'exercice {yearNext} ne changent pas. Ce compte n'y sera juste qu'une fois l'exercice {year} clos, tous les à-nouveaux de l'exercice {yearNext} supprimés et son bilan d'ouverture réalisé.", [
					'yearNext' => \financialYear\FinancialYearUi::getYear($transfer['financialYear']),
					'year' => \financialYear\FinancialYearUi::getYear($eFinancialYearPrevious),
					'account' => $account,
				]).'</p>';
			}

			$eFinancialYearPrevious = $transfer['financialYear'];

		}

		if($opening !== '') {
			$h .= \util\FormUi::info($opening);
		}

		$h .= '</div>';

		$h .= '<div class="form-info cash-register-initial-unchecked">';
			$h .= '<p>'.s("{siteName} ne propose ce report qu'au moment où ce cahier quitte le compte {account}. Si vous ne cochez pas la case, {amount} restent sur ce compte et {siteName} ne vous proposera plus de les reporter.", [
				'account' => $account,
				'amount' => $amount,
			]).'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le libellé d'un compte du cahier que le plan générique ne porte pas, recréé au premier exercice
	 * (`RegisterLib::getAccountsRecreated()`). C'est une donnée enregistrée dans le plan, pas du HTML.
	 * Le compte propre du cahier se nomme d'après le cahier. La banque et les frais se nomment d'après
	 * leur compte parent du générique, pour que trois comptes d'un même cahier ne se confondent pas.
	 */
	public static function getAccountDescription(Register $eRegister, string $property, \company\GenericAccount $eGenericAccountParent): string {

		$eRegister->expects([
			'paymentMethod' => ['name']
		]);

		return match($property) {
			'accountNumber' => s("Cahier de caisse {paymentMethod}", [
				'paymentMethod' => $eRegister['paymentMethod']['name']
			]),
			'bankAccountNumber', 'feeAccountNumber' => s("{account} {paymentMethod}", [
				'account' => $eGenericAccountParent['description'],
				'paymentMethod' => $eRegister['paymentMethod']['name']
			]),
		};

	}

	public function getList(\Collection $ccRegister): string {

		$h = '';

		foreach($ccRegister as $status => $cRegister) {

			if($status === Register::INACTIVE) {
				$h .= '<h2>'.s("Anciens cahiers").'</h2>';
			}

			$h .= '<div class="util-cards util-cards-2 mb-2">';

				foreach($cRegister as $eRegister) {

					// Un brouillard n'est ni une faute ni un risque, c'est un geste qui attend : la validation.
					$accent = $eRegister['operationsDraft'] ? 'util-deck-accent-todo' : 'util-deck-accent-success';

					$h .= '<a href="'.\structure\StructureUi::urlCash($eRegister).'" class="util-deck '.$accent.'">';

						$figures = '<div class="util-deck-figures">';
							$figures .= \main\DesignUi::getDeckFigure(s("Solde"), \util\TextUi::money($eRegister['balance']));
							$figures .= \main\DesignUi::getDeckFigure(s("Opérations"), (string)$eRegister['operations']);
						$figures .= '</div>';

						// Le nom garde sa mise en forme inline : posé nu dans un util-deck-title,
						// qui est un flex, son libellé et sa pastille deviendraient deux éléments
						// et l'espacement se cumulerait avec celui du composant.
						$h .= \main\DesignUi::getDeckHeadVisual('', '<span>'.self::getName($eRegister).'</span>', arrow: 'chevron-right', more: $figures);

						$h .= '<div class="util-deck-band util-deck-band-state">';

							// Un cahier dont l'import reste à faire n'est pas à jour : la mention d'import prend alors la place de la coche
							if($eRegister['operationsDraft']) {
								$h .= '<span>'.\Asset::icon('arrow-down-circle-fill').' '.p("{value} opération à valider", "{value} opérations à valider", $eRegister['operationsDraft']).'</span>';
							} else if($eRegister['operationsToImport'] === 0) {
								$h .= '<span>'.\Asset::icon('check-circle-fill').' '.s("À jour").'</span>';
							}

							if($eRegister['closedAt'] !== NULL) {
								$h .= '<span class="cash-list-item-closed">'.s("Validé jusqu'au {value}", \util\DateUi::textual($eRegister['closedAt'])).'</span>';
							}

							if($eRegister['operationsToImport'] > 0) {
								$h .= '<span class="cash-list-item-import">'.\Asset::icon('magic').' '.s("{value} à importer au livre", $eRegister['operationsToImport']).'</span>';
							}

						$h .= '</div>';

					$h .= '</a>';

				}
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La page des cahiers de caisse tant qu'aucun cahier n'existe. Le geste est le formulaire affiché
	 * sous l'affiche, celui des informations légales tant qu'elles manquent, qui dit lui-même pourquoi il
	 * les demande, puis celui du premier cahier. Sans mode de règlement actif, il n'y a pas de formulaire
	 * possible : l'affiche porte l'activation d'un mode, ou dit qui peut le faire à qui ne le peut pas.
	 */
	public function getStart(bool $isWithoutMethod, bool $canActivateMethod): string {

		$content = '<p>'.s("Le cahier de caisse enregistre jour après jour vos recettes et vos dépenses dont la transaction n'est pas tracée. Vous tenez autant de cahiers que vous voulez, un par mode de règlement.").'</p>';

		if($isWithoutMethod and $canActivateMethod === FALSE) {
			$content .= '<p>'.s("Seuls les administrateurs de la structure peuvent activer un mode de règlement dans les réglages.").'</p>';
		}

		return \main\DesignUi::getStartPoster(
			title: s("Tenez vos cahiers de caisse"),
			word: s("cahiers de caisse"),
			content: $content,
			buttons: $canActivateMethod ? '<a href="'.\structure\StructureUi::urlConnected('/payment/method:manage').'" class="btn btn-primary">'.s("Activer un mode de règlement").'</a>' : '',
			tools: [
				['shield-check', s("Conforme à la réglementation"), s("Si vous collectez la TVA et enregistrez des ventes sans facture dans un logiciel de caisse, celui-ci doit être inaltérable, sécurisé et archivé. Les cahiers de caisse de {siteName} le sont, attestation à l'appui."), 'accounting'],
			],
			toolsLayout: 'cards'
		);

	}

	public function create(\cash\Register $eRegister, bool $start = FALSE): \Panel {

		$eRegister->expects(['cPaymentMethod']);

		if($eRegister['cPaymentMethod']->empty()) {

			return new \Panel(
				id: 'panel-register-create',
				title: s("Ajouter un cahier de caisse"),
				body: $this->getCreateWithoutMethod()
			);

		}

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/cash/register:doCreate'), [
			'class' => 'register-form-unknown',
			// Le compte suit le mode de règlement choisi
			'data-accounts-proposed' => $eRegister['acceptAccounts'] ? json_encode(array_map(fn(\account\Account $eAccount) => self::getAccountProposed($eAccount), $eRegister['accountsProposed']), JSON_FORCE_OBJECT) : NULL,
			// L'appel à importer la banque aussi
			'data-register-bank' => ($eRegister['partnersWithoutBank'] === []) ? NULL : 'true',
			// Et l'aide du compte d'un cahier Stripe
			'data-register-stripe-methods' => json_encode($eRegister['stripeMethodIds']),
			// Et l'avertissement d'un cahier déjà tenu sur le mode
			'data-register-existing-form' => $eRegister['ccRegisterExisting']->empty() ? NULL : 'true',
		]);

			$h .= $form->asteriskInfo();

			$h .= $form->dynamicGroups($eRegister, ['color', 'paymentMethod*']);

			foreach($eRegister['ccRegisterExisting'] as $method => $cRegister) {
				$h .= \main\DesignUi::getCallout('warning', $this->getCreateExisting($cRegister), $eRegister['paymentMethod']['id'] === $method ? '' : 'hide', ['data-register-existing' => $method]);
			}

			foreach($eRegister['partnersWithoutBank'] as $method => $partner) {

				$h .= '<div data-register-bank-required="'.$method.'" '.($eRegister['paymentMethod']['id'] === $method ? '' : 'class="hide"').'>';
					$h .= $this->getBankRequired($partner, $eRegister['cBankAccount']);
				$h .= '</div>';

			}

			$h .= '<div data-register-fields '.($eRegister['partnerWithoutBank'] === NULL ? '' : 'class="hide"').'>';

				$h .= $this->getAccountingFields($form, $eRegister, ['hasAccounts', 'accountNumber', 'bankAccountNumber']);

				$h .= $form->group(
					content: $form->submit(
						$start ?
							s("Configurer le cahier de caisse") :
							s("Ajouter le cahier de caisse")
					)
				);

			$h .= '</div>';

		$h .= $form->close();

		return new \Panel(
			id: 'panel-register-create',
			title: s("Ajouter un cahier de caisse"),
			body: $h
		);

	}

	private function getCreateWithoutMethod(): string {

		return \main\DesignUi::getBlockEmpty(
			s("Activez un mode de règlement pour ouvrir un cahier de caisse"),
			s("Pour utiliser un cahier de caisse, activez le mode de règlement correspondant : espèces, chèque, carte."),
			'<a href="'.\structure\StructureUi::urlConnected('/payment/method:manage').'" class="btn btn-primary">'.s("Activer un mode de règlement").'</a>',
			cta: TRUE
		);

	}

	private function getBankRequired(string $partner, \Collection $cBankAccount): string {

		$name = TransactionUi::getPartnerName($partner);

		if($cBankAccount->empty()) {
			$title = s("Ajoutez votre compte bancaire pour ouvrir un cahier {partner}", ['partner' => $name]);
			$text = s("Ajoutez votre compte bancaire, puis importez ses opérations.");
		} else {
			$title = s("Importez vos opérations bancaires pour ouvrir un cahier {partner}", ['partner' => $name]);
			$text = s("Importez vos opérations bancaires.");
		}

		return \main\DesignUi::getBlockEmpty(
			$title,
			self::getBankRequiredReason($partner).' '.$text,
			'<a href="'.self::getBankRequiredUrl($cBankAccount).'" class="btn btn-primary">'.self::getBankRequiredGesture($cBankAccount).'</a>',
			cta: TRUE
		);

	}

	public static function getBankRequiredReason(string $partner): string {
		return s("Les versements {partner} sont rapprochés de vos opérations bancaires automatiquement.", ['partner' => TransactionUi::getPartnerName($partner)]);
	}

	/**
	 * Sans compte bancaire, le geste en ajoute un, dont le formulaire accepte déjà un relevé. Avec plusieurs
	 * comptes, la page des opérations laisse choisir celui qu'on importe. Les trois ramènent ici
	 * (`ImportUi::getOriginUrl()`).
	 */
	public static function getBankRequiredUrl(\Collection $cBankAccount): string {

		$eStructure = \structure\Structure::getConnected();

		return match($cBankAccount->count()) {
			0 => \structure\StructureUi::urlConnected('/bank/account:create', $eStructure).'&origin=register',
			1 => new \bank\ImportUi()->getDepositUrl($eStructure, $cBankAccount->first(), 'register'),
			default => \structure\StructureUi::urlBankOperations($eStructure).'?importOrigin=register'
		};

	}

	public static function getBankRequiredGesture(\Collection $cBankAccount): string {

		return $cBankAccount->empty() ?
			\Asset::icon('plus-circle').' '.s("Ajouter un compte bancaire") :
			\Asset::icon('file-earmark-plus').' '.s("Importer un relevé bancaire");

	}

	protected function getCreateExisting(\Collection $cRegister): string {

		if($cRegister->count() > 1) {
			return s("Vous tenez déjà {value} cahiers actifs sur ce moyen de règlement. Un cahier continue d'un mois et d'une année sur l'autre, un cahier de plus ne sert qu'à suivre une caisse de plus.", $cRegister->count());
		}

		$eRegister = $cRegister->first();
		$name = s("cahier n°{id}", ['id' => $eRegister['id']]);

		$h = s("Vous tenez déjà le <b>{register}</b> sur ce moyen de règlement. Il continue d'un mois et d'une année sur l'autre, un second cahier ne sert qu'à suivre une seconde caisse.", ['register' => $name]);
		$h .= ' <a href="'.\structure\StructureUi::urlCash($eRegister).'">'.s("Voir le {register}", ['register' => $name]).'</a>';

		return $h;

	}

	public function getLinkLater(\cash\Register $eRegister, string $dateMinimum, ?string $dateLastValid): string {

		if($dateLastValid !== NULL) {
			return s("Ce cahier porte des opérations validées jusqu'au {last} et pourra être relié à partir du {value}.", [
				'last' => \util\DateUi::numeric($dateLastValid),
				'value' => \util\DateUi::numeric($dateMinimum),
			]);
		} else {
			return s("Ce cahier est validé jusqu'au {closed} et pourra être relié à partir du {value}.", [
				'closed' => \util\DateUi::numeric($eRegister['closedAt']),
				'value' => \util\DateUi::numeric($dateMinimum),
			]);
		}

	}

	public function getLinkStart(\cash\Register $eRegister, string $dateMinimum, ?string $dateLastValid, bool $isOpen, string $startNeverUsed): string {

		if($dateLastValid !== NULL) {
			return s("Ce cahier porte des opérations validées jusqu'au {last} et ne peut recevoir aucune transaction antérieure au {value}.", [
				'last' => \util\DateUi::numeric($dateLastValid),
				'value' => \util\DateUi::numeric($dateMinimum),
			]);
		} else if($eRegister['closedAt'] !== NULL) {
			return s("Ce cahier est validé jusqu'au {closed} et ne peut recevoir aucune transaction antérieure au {value}.", [
				'closed' => \util\DateUi::numeric($eRegister['closedAt']),
				'value' => \util\DateUi::numeric($dateMinimum),
			]);
		} else if($isOpen) {
			return s("Ce cahier a été ouvert le {value} et ne peut recevoir aucune transaction antérieure à cette date.", \util\DateUi::numeric($dateMinimum));
		} else {
			return $startNeverUsed;
		}

	}

	public function linkStripeCash(\cash\Register $eRegister): \Panel {

		return new \Panel(
			id: 'panel-register-link-stripe',
			title: s("Lier ce cahier de caisse à votre compte {icon} Stripe", ['icon' => \Asset::icon('stripe')]),
			body: \main\DesignUi::getCallout('warning', self::getLinkStripeCash($eRegister))
		);

	}

	/**
	 * Le cahier ne peut pas être relié : son solde et celui du compte divergent à la date de reprise.
	 *
	 * L'import n'apporte que les mouvements postérieurs, l'écart resterait donc là indéfiniment. Le
	 * seul geste juste est de refermer ce cahier et d'en ouvrir un neuf, qui prendra pour solde
	 * d'ouverture celui du compte à la date choisie.
	 */
	public function getBalanceMismatch(string $partner, \cash\Register $eRegister, string $fromDate, ?float $balance, float $balanceRegister): string {

		$date = \util\DateUi::numeric($fromDate);

		[$title, $label, $explanation] = match($partner) {
			Import::STRIPE => [
				s("Le solde de votre compte {icon} Stripe ne correspond pas à celui de votre cahier de caisse", ['icon' => \Asset::icon('stripe')]),
				s("Solde de votre compte {icon} Stripe au {date}", ['icon' => \Asset::icon('stripe'), 'date' => $date]),
				s("Il est uniquement possible de désactiver ce cahier de caisse. Ensuite recréez-en un nouveau. Celui-ci s'ouvrira sur le solde de votre compte {icon} Stripe à la date de reprise que vous choisirez. Les opérations déjà validées ici restent consultables.", ['icon' => \Asset::icon('stripe')]),
			],
			Import::SUMUP => [
				s("Le solde à recevoir de votre compte {icon} SumUp ne correspond pas à celui de votre cahier de caisse", ['icon' => PartnerUi::getLogo(Import::SUMUP)]),
				s("Solde à recevoir de votre compte {icon} SumUp au {date}", ['icon' => PartnerUi::getLogo(Import::SUMUP), 'date' => $date]),
				s("Il est uniquement possible de désactiver ce cahier de caisse. Ensuite recréez-en un nouveau. Celui-ci s'ouvrira sur le solde à recevoir de votre compte {icon} SumUp à la date de reprise que vous choisirez. Les opérations déjà validées ici restent consultables.", ['icon' => PartnerUi::getLogo(Import::SUMUP)]),
			],
		};

		$content = '<dl class="util-presentation util-presentation-auto util-presentation-1" style="width: fit-content">';
			$content .= '<dt>'.$label.'</dt>';
			$content .= '<dd class="text-end" style="white-space: nowrap">'.\util\TextUi::money($balance).'</dd>';
			$content .= '<dt>'.s("Solde de votre cahier de caisse").'</dt>';
			$content .= '<dd class="text-end" style="white-space: nowrap">'.\util\TextUi::money($balanceRegister).'</dd>';
		$content .= '</dl>';

		$content .= '<p class="mt-1">'.$explanation.'</p>';
		$content .= '<p>'.s("En désactivant votre cahier de caisse, toutes les opérations non validées seront supprimées.").'</p>';
		// Une opération validée d'un cahier désactivé n'entre plus en comptabilité (`CashLib::whereForAccounting()`)
		$content .= '<p>'.($eRegister['isCashReceipts'] ? s("Importez d'abord dans votre livre des recettes les opérations validées de ce cahier : une fois le cahier désactivé, celles qui n'y sont pas n'y entreront plus.") : s("Importez d'abord en comptabilité les opérations validées de ce cahier : une fois le cahier désactivé, celles qui n'y sont pas n'y entreront plus.")).'</p>';

		$content .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/register:doUpdateStatus').'" post-id="'.$eRegister['id'].'" post-status="'.Register::INACTIVE.'" class="btn btn-outline-danger" data-confirm="'.self::getDeactivateConfirm($eRegister).'" data-waiter="'.s("Désactivation en cours...").'">';
			$content .= s("Désactiver ce cahier de caisse");
		$content .= '</a>';

		return \main\DesignUi::getAccentCard('danger', NULL, $title, $content);

	}

	public function link(Register $eRegister, string $partner, array $link): \Panel {

		return PartnerUi::link($eRegister, $link, $partner);

	}

	public function update(\cash\Register $eRegister): \Panel {

		$form = new \util\FormUi();

		$h = '';

		if($eRegister->isStripeLinked()) {

			$h .= \main\DesignUi::getCallout('success', s("Votre compte {icon} Stripe est bien connecté à ce cahier de caisse. Les transactions y sont importées automatiquement.", ['icon' => \Asset::icon('stripe')]), 'mb-2');
		}

		if($eRegister->isSumupLinked()) {
			$h .= \main\DesignUi::getCallout('success', s("Votre compte {icon} SumUp est bien connecté à ce cahier de caisse. Les transactions y sont importées automatiquement.", ['icon' => PartnerUi::getLogo(Import::SUMUP)]), 'mb-2');
		}

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/cash/register:doUpdate'));

			$h .= $form->hidden('id', $eRegister['id']);
			$h .= $form->hidden('origin', GET('origin'));

			$h .= $form->dynamicGroup($eRegister, 'color');

			// Les champs de RegisterLib::getPropertiesUpdate()
			$fields = [];

			if($eRegister['isCashReceipts'] === FALSE) {
				$fields[] = 'hasAccounts';
			}

			$fields[] = 'accountNumber';

			if($eRegister->hasInitialTransfer()) {
				$fields[] = 'transferInitial';
			}

			$fields[] = 'bankAccountNumber';

			if(
				$eRegister['isCashReceipts'] === FALSE and
				($eRegister->isStripeLinked() or $eRegister->acceptCardFee())
			) {
				$fields[] = 'feeAccountNumber';
			}

			$h .= $this->getAccountingFields($form, $eRegister, $fields);

			// Les champs de RegisterLib::getPropertiesReceived()
			if($eRegister['cMethodReceivable']->notEmpty()) {
				$h .= $form->dynamicGroup($eRegister, 'paymentMethodsReceived');
			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-register-update',
			title: s("Modifier le {value}", self::getName($eRegister)),
			body: $h
		);

	}

	/**
	 * La phrase qui ouvre le refus d'une écriture sur le compte d'un cahier, à la saisie comme au rattachement.
	 */
	public static function getAccountHeld(Register $eRegister, string $accountLabel): string {

		return s("Le compte {account} est celui du <link>{register}</link>.", [
			'account' => encode($accountLabel),
			'link' => '<a href="'.\structure\StructureUi::urlCash($eRegister).'">',
			'register' => self::getNameText($eRegister)
		]);

	}

	/**
	 * Ce que le champ du compte reçoit quand le cahier prend le compte proposé. Un compte que le plan ne
	 * porte pas encore s'affiche par son seul numéro, comme le champ l'affiche à l'ouverture du formulaire.
	 */
	public static function getAccountProposed(\account\Account $eAccount): array {

		return [
			'value' => $eAccount['class'],
			'itemText' => $eAccount->exists() ? $eAccount['class'].' '.$eAccount['description'] : $eAccount['class'],
			'created' => $eAccount->exists() === FALSE
		];

	}

	/**
	 * Le lien qui suit le refus d'un compte et met à sa place le compte proposé, sans enregistrer.
	 */
	public static function getAccountProposedLink(\account\Account $eAccount): string {

		if($eAccount->empty()) {
			return '';
		}

		$arguments = [
			'value' => encode($eAccount['class']),
			'link' => '<a '.attr('data-register-account-proposed', json_encode(self::getAccountProposed($eAccount))).'>'
		];

		return '<br />'.($eAccount->exists() ?
			s("Vous pouvez aussi <link>utiliser le compte {value}</link>.", $arguments) :
			s("Vous pouvez aussi <link>créer et utiliser le compte {value}</link>.", $arguments));

	}

	/**
	 * Le message qui suit la validation du cahier : la période validée, puis, quand la saisie reste
	 * ouverte sur le cahier, la suite à y enregistrer. Un cahier alimenté par son compte, ou dont le
	 * brouillard reste plein, refuse la saisie : lui dire d'enregistrer la suite serait faux.
	 *
	 * Le mois est nommé quand la date validée est le dernier jour de son mois, la date sinon. La fin d'un
	 * mois dit aussi combien d'opérations le geste a validées : il emporte le brouillard des mois d'avant,
	 * que l'écran du mois ne montrait pas.
	 */
	public static function getClosedSuccess(string $date, bool $receipts, bool $entryOpen, int $validated): string {

		$next = date('Y-m-d', strtotime($date.' + 1 DAY'));
		$isMonth = (mb_substr($next, 0, 7) !== mb_substr($date, 0, 7));

		if($isMonth) {

			$month = mb_ucfirst(\util\DateUi::getMonthName((int)mb_substr($date, 5, 2)));

			if($validated === 0) {
				$h = $receipts ?
					s("{month} est validé, ses opérations sont à importer dans le livre des recettes.", ['month' => $month]) :
					s("{month} est validé.", ['month' => $month]);
			} else {
				$h = $receipts ?
					p("{month} est validé, l'opération validée est à importer dans le livre des recettes.", "{month} est validé, les {value} opérations validées sont à importer dans le livre des recettes.", $validated, ['month' => $month]) :
					p("{month} est validé, 1 opération en attente est validée.", "{month} est validé, {value} opérations en attente sont validées.", $validated, ['month' => $month]);
			}

			if($entryOpen) {
				$h .= ' '.s("Vous pouvez maintenant commencer à enregistrer les opérations {month}.", ['month' => \preaccounting\SaleUi::getMonthOf($next)]);
			}

		} else {

			$validated = \util\DateUi::textual($date, \util\DateUi::DAY_MONTH);

			$h = $receipts ?
				s("Les opérations jusqu'au {date} sont validées, elles sont à importer dans le livre des recettes.", ['date' => $validated]) :
				s("Les opérations jusqu'au {date} sont validées.", ['date' => $validated]);

			if($entryOpen) {
				$h .= ' '.s("Vous pouvez maintenant commencer à enregistrer les opérations à partir du {date}.", ['date' => \util\DateUi::textual($next, \util\DateUi::DAY_MONTH)]);
			}

		}

		return $h;

	}

	/**
	 * Pourquoi un cahier relié à Stripe et tenu sur un compte de caisse n'est pas validé sous zéro, et
	 * le lien qui le fait passer en 517 tant qu'aucune de ses opérations n'est écrite en comptabilité, ou
	 * celui qui crée l'exercice suivant quand aucun exercice ouvert n'est en comptabilité complète.
	 * Le refus ne joue que si la période est en comptabilité complète (`Register::isCashAccountRefused()`).
	 */
	public static function getCashAccountNegative(Register $eRegister): string {

		$arguments = [
			'icon' => \Asset::icon('stripe'),
			'account' => encode($eRegister['accountNumber']),
		];

		if($eRegister['accountChangeable']) {
			return s("Ce cahier relié à {icon} Stripe enregistre ses écritures sur le compte de caisse {account}, dont le solde ne peut pas être négatif. Enregistrez-le sur un compte {class} pour valider avec le solde de votre compte Stripe.", $arguments + ['class' => \account\AccountSetting::PAYMENT_INSTITUTION_ACCOUNT_CLASS]).' '.self::getAccountChangeLink($eRegister);
		}

		// Sans exercice ouvert en comptabilité complète, le compte ne peut pas changer (`Register::isCashAccountToChange()`)
		if($eRegister['hasOpenFullAccounting'] === FALSE) {
			return s("Aucun exercice comptable ouvert ne couvre cette période. Ce cahier relié à {icon} Stripe ne peut pas quitter le compte de caisse {account}, dont le solde ne peut pas être négatif, avant que vous <link>créiez l'exercice suivant</link>.", $arguments + ['link' => '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:create').'">']);
		}

		// Compte du cahier fermé à la modification (`RegisterLib::acceptAccounts()`)
		return s("Ce cahier relié à {icon} Stripe enregistre ses écritures sur le compte de caisse {account}, dont le solde ne peut pas être négatif. La période ne peut donc être validée qu'avec un solde positif ou nul.", $arguments);

	}

	/** Le refus de relier un cahier tenu sur un compte de caisse, avec le lien qui change son compte quand il le peut. */
	public static function getLinkStripeCash(Register $eRegister): string {

		$h = s("Un cahier relié à {icon} Stripe ne peut pas enregistrer ses écritures sur un compte de caisse comme le {account}, dont le solde ne doit jamais être négatif. Choisissez un compte {class} avant de relier ce cahier.", [
			'icon' => \Asset::icon('stripe'),
			'account' => encode($eRegister['accountNumber']),
			'class' => \account\AccountSetting::PAYMENT_INSTITUTION_ACCOUNT_CLASS,
		]);

		if($eRegister['acceptAccounts']) {
			$h .= ' '.self::getAccountChangeLink($eRegister);
		}

		return $h;

	}

	private static function getAccountChangeLink(Register $eRegister): string {
		return '<a href="'.\structure\StructureUi::urlConnected('/cash/register:update').'&id='.$eRegister['id'].'">'.s("Changer le compte du cahier").'</a>';
	}

	protected function getAccountingFields(\util\FormUi $form, Register $eRegister, array $fields): string {

		if($eRegister['acceptAccounts'] === FALSE) {
			return '';
		}

		$h = '<div class="util-block cash-register-accounting">';
			$h .= $form->group(content: '<h3>'.s("Comptabilité selon le plan comptable agricole").'</h3>');
			$h .= $form->dynamicGroups($eRegister, $fields);
		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = \cash\Register::model()->describer($property, [
			'paymentMethod' => s("Mode de règlement"),
			'paymentMethodsReceived' => s("Importer également dans ce cahier les règlements de"),
			'hasAccounts' => s("Enregistrer des numéros de compte pour les opérations de caisse"),
			'accountNumber' => s("Numéro de compte lié à la caisse"),
			'bankAccountNumber' => s("Numéro de compte par défaut pour les dépôts et retraits bancaires"),
			'feeAccountNumber' => s("Numéro de compte pour les frais"),
			'color' => s("Couleur du cahier"),
		]);

		switch($property) {

			case 'paymentMethod' :
				$d->values = fn(\cash\Register $e) => $e['cPaymentMethod'] ?? $e->expects(['cPaymentMethod']);
				$d->labelAfter = \util\FormUi::info(s("Un cahier de caisse est toujours lié à un mode de règlement, qui ne pourra pas être modifié par la suite."));
				$d->required = TRUE;
				break;

			// Tout décocher doit pouvoir s'enregistrer : le champ caché de `postEmpty` poste la clé quand aucune case ne le fait
			case 'paymentMethodsReceived' :
				$d->field = fn(\util\FormUi $form, Register $e) => $form->checkboxes(
					'paymentMethodsReceived[]',
					$e['cMethodReceivable']->makeArray(fn(\payment\Method $eMethod) => encode($eMethod['name']), preserveKeys: TRUE),
					$e['paymentMethodsReceived'],
					['all' => FALSE, 'postEmpty' => TRUE]
				);
				break;

			case 'accountNumber':

				$d->after = function(\util\FormUi $form, Register $e) {

					$h = '';

					// Ce que le changement de compte reporte (`RegisterLib::update()`), préparé par la page
					if($e->exists()) {
						$h .= self::getCashAccountTransferInfo($e);
					}

					// Dans le même bloc d'aide que le report : le cadriciel ne rattache au champ que le premier bloc qui le suit
					if($e->exists() === FALSE) {

						$eAccount = $e['eAccountProposed'];

						$h .= '<p class="cash-register-account-created'.(($eAccount->empty() or $eAccount->exists()) ? ' hide' : '').'">';
							$h .= s("Le compte {value} sera créé dans votre plan comptable à l'enregistrement du cahier.", '<span class="cash-register-account-class">'.($eAccount->empty() ? '' : encode($eAccount['class'])).'</span>');
						$h .= '</p>';

					}

					return ($h === '') ? '' : \util\FormUi::info($h);

				};

				// Un cahier Stripe se crée hors du 53 : l'aide suit le mode choisi (`CashRegister.applyStripe()`)
				$d->labelAfter = function(Register $e) {

					if($e->exists()) {
						return '';
					}

					$isStripe = ($e['paymentMethod']->notEmpty() and in_array($e['paymentMethod']['id'], $e['stripeMethodIds'], TRUE));

					return '<div class="cash-register-account-stripe'.($isStripe ? '' : ' hide').'">'.\util\FormUi::info(s("Les comptes 511 ou 517 sont recommandés pour un cahier de caisse Stripe.")).'</div>';

				};
				$d->wrapper = 'accountNumber';
				$d->autocompleteDefault = function(Register $e) {

					if($e->exists()) {
						return $e['account?']()->fetch(\structure\Structure::getConnected());
					}

					// Le champ n'affiche un élément que s'il existe en base : un compte à créer passe par son numéro
					$eAccount = $e['eAccountProposed'];

					return ($eAccount->empty() or $eAccount->exists()) ? $eAccount : $eAccount['class'];

				};
				$d->autocompleteBody = function() {

					$body = [];

					foreach(CashSetting::CLASSES as $position => $account) {
						$body['classPrefixes['.$position.']'] = $account;
					}

					return $body;

				};

				new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));

				break;

			// Jamais cochée d'avance : elle affirme ce que sont les fonds (décision du 24/11)
			case 'transferInitial':
				$d->groupLabel = FALSE;
				$d->wrapper = 'transferInitial';
				// Affichée quand le compte choisi n'est plus celui du cahier (`CashRegister.applyInitialTransfer()`)
				$d->group = fn(Register $e) => ['class' => 'hide', 'data-register-account' => $e['accountNumber']];
				// L'écran d'import de la précomptabilité rend ce champ sans `RegisterUi`, qui charge le script
				$d->load = fn() => \Asset::js('cash', 'cash.js');
				$d->field = fn(\util\FormUi $form, Register $e) => $form->checkbox('transferInitial', '1', [
					'callbackLabel' => fn($input) => $input.' '.s("Reporter aussi le solde initial"),
					'callbackFieldAttributes' => ['class' => 'form-info-ancestor'],
				]);
				$d->after = fn(\util\FormUi $form, Register $e) => self::getInitialTransferInfo($e);
				break;

			case 'hasAccounts':
				$d->field = 'yesNo';
				$d->after = \util\FormUi::info(s("En enregistrant directement des numéros de compte dans les opérations de caisse, vous pourrez importer votre cahier de caisse très facilement dans votre comptabilité."));
				break;

			case 'bankAccountNumber':

				$d->wrapper = 'bankAccountNumber';
				$d->autocompleteDefault = fn(Register $e) => $e->exists() ? $e['bankAccount?']()->fetch(\structure\Structure::getConnected()) : new \account\Account();
				$d->autocompleteBody = function() {

					$body = [];

					foreach(CashSetting::BANK_CLASSES as $position => $class) {
						$body['classPrefixes['.$position.']'] = $class;
					}

					return $body;

				};

				new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));

				break;

			case 'feeAccountNumber':

				$d->after = fn(\util\FormUi $form, Register $e) => $e->acceptCardFee() ?
					\util\FormUi::info(s("La commission retenue par la banque sur une remise carte est comptabilisée sur ce compte de charge, quand le libellé de la remise donne le montant brut et la commission.")) :
					\util\FormUi::info(s("Les frais prélevés par Stripe sur chaque transaction seront comptabilisés sur ce compte de charge."));

				$d->wrapper = 'feeAccountNumber';
				$d->autocompleteDefault = function(Register $e) {

					$eAccount = $e['feeAccount?']()->fetch(\structure\Structure::getConnected());
					if($eAccount->empty()) {
						return \account\AccountLib::askByClass(CashSetting::getFeeAccountClass($e['isCashReceipts']));
					}
					return $eAccount;
				};

				$d->autocompleteBody = fn(\util\FormUi $form, Register $e) => ['classPrefix' => CashSetting::getFeeAccountClass($e['isCashReceipts'])];

				new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));

				break;

		}

		return $d;

	}

}
?>
