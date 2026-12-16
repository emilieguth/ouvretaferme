<?php
namespace account;

class ConfigurationUi {

	public function __construct() {

		\Asset::js('company', 'company.js');

	}

	public function updateProofThresholds(\structure\Structure $eStructure, Configuration $eConfiguration): \Panel {

		$form = new \util\FormUi();

		$h = '<div class="util-block-info">'.s("Ces seuils signalent les dépenses passées en charge sans justificatif. Ils n'empêchent ni la saisie ni la clôture. Laissez 0 pour ne rien signaler.").'</div>';

		$h .= $form->openAjax('/company/configuration:doUpdateProofThresholds', ['class' => 'form-columns form-columns-33 form-columns-xs']);

			$h .= $form->hidden('structure', $eStructure);

			$h .= '<h3 class="mt-2">'.s("Sur l'exercice").'</h3>';
			$h .= $form->dynamicGroup($eConfiguration, 'proofMissingThreshold');

			$h .= '<h3 class="mt-2">'.s("Par compte").'</h3>';
			$h .= '<div class="util-annotation mb-1">'.s("Un compte qui dépasse les deux seuils à la fois est signalé dans la balance.").'</div>';
			$h .= $form->dynamicGroups($eConfiguration, ['proofAccountShare', 'proofAccountAmount']);

			if($eConfiguration['proofThresholdsUpdatedAt'] !== NULL) {

				if($eConfiguration['proofThresholdsUpdatedBy']->empty()) {
					$annotation = s("Modifiés le {date}", ['date' => \util\DateUi::numeric($eConfiguration['proofThresholdsUpdatedAt'], \util\DateUi::DATE)]);
				} else {
					$annotation = s("Modifiés le {date} par {user}", ['date' => \util\DateUi::numeric($eConfiguration['proofThresholdsUpdatedAt'], \util\DateUi::DATE), 'user' => \user\UserUi::name($eConfiguration['proofThresholdsUpdatedBy'])]);
				}

				$h .= $form->group(content: '<div class="util-annotation">'.$annotation.'</div>');

			}

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-account-configuration-proof-thresholds',
			title: s("Les justificatifs"),
			body: $h
		);

	}

	public function updateVatRof(\structure\Structure $eStructure, Configuration $eConfiguration): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/company/configuration:doUpdateVatRof', ['class' => 'form-columns form-columns-33 form-columns-xs']);

			$h .= $form->hidden('structure', $eStructure);

			$h .= $form->dynamicGroup($eConfiguration, 'vatRof');
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-account-configuration-vat-rof',
			title: s("Référence de TVA"),
			body: $h
		);

	}

	/**
	 * La référence de TVA à l'étape Autoriser de l'envoi aux impôts, en une ligne de `util-presentation`.
	 */
	public function getVatRof(\structure\Structure $eStructure, Configuration $eConfiguration): string {

		$h = '<dt>'.self::p('vatRof')->label.'</dt>';
		$h .= '<dd>';
			$h .= encode($eConfiguration->getVatRof());
			if($eConfiguration->assertUpdateVatRof()) {
				$h .= ' <a href="/company/configuration:updateVatRof?id='.$eStructure['id'].'" class="btn btn-xs btn-outline-primary ml-1">'.s("Changer").'</a>';
			}
		$h .= '</dd>';

		return $h;

	}

	public static function urlUpdateTaxReturnRof(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return '/company/configuration:updateTaxReturnRof?structure='.$eStructure['id'].'&financialYear='.$eFinancialYear['id'];
	}

	/**
	 * La référence de la liasse, réglée depuis l'envoi d'un exercice, dont le formulaire donne le préfixe.
	 */
	public function updateTaxReturnRof(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Configuration $eConfiguration): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/company/configuration:doUpdateTaxReturnRof', ['class' => 'form-columns form-columns-33 form-columns-xs']);

			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->hidden('financialYear', $eFinancialYear);

			$h .= $form->dynamicGroup($eConfiguration, 'taxReturnRof');
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-account-configuration-tax-return-rof',
			title: s("Référence de la liasse"),
			body: $h
		);

	}

	/**
	 * La référence que portera la liasse, à l'étape Autoriser de son envoi, en une ligne de `util-presentation`.
	 */
	public function getTaxReturnRof(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Configuration $eConfiguration): string {

		$h = '<dt>'.self::p('taxReturnRof')->label.'</dt>';
		$h .= '<dd>';
			$h .= encode($eConfiguration['taxReturnRofSent']);
			if($eConfiguration->assertUpdateTaxReturnRof()) {
				$h .= ' <a href="'.self::urlUpdateTaxReturnRof($eStructure, $eFinancialYear).'" class="btn btn-xs btn-outline-primary ml-1">'.s("Changer").'</a>';
			}
		$h .= '</dd>';

		return $h;

	}

	/**
	 * Le paiement réglé, en lignes de `util-presentation` : le compte prélevé et sa confirmation (R-21), ou le paiement par la
	 * structure elle-même (R-93).
	 *
	 * @param ?string $url Le panneau qui change le paiement. Sans lui, le paiement se lit sans se changer : hors de
	 * l'offre qui porte la télétransmission, son panneau est fermé.
	 */
	public function getVatPayment(Configuration $eConfiguration, ?string $url): string {

		$change = ($url === NULL) ? '' : ' <a href="'.$url.'" class="btn btn-xs btn-outline-primary ml-1">'.s("Changer").'</a>';

		$h = '<dt>'.s("Paiement").'</dt>';

		if($eConfiguration['vatPaymentMethod'] === Configuration::SELF) {
			$h .= '<dd>'.s("Dans votre espace professionnel sur impots.gouv.fr").$change.'</dd>';
			return $h;
		}

		$eBankAccount = $eConfiguration['vatPaymentBankAccount'];

		$h .= '<dd>'.self::getVatPaymentBankAccount($eBankAccount).$change.'</dd>';
		$h .= '<dt>'.s("Déclaré aux impôts").'</dt>';
		$h .= '<dd>'.s("Confirmé le {date} par {user}", [
			'date' => \util\DateUi::numeric($eBankAccount['paymentConfirmedAt'], \util\DateUi::DATE),
			'user' => \user\UserUi::name($eBankAccount['paymentConfirmedBy']),
		]).'</dd>';

		return $h;

	}

	/**
	 * Le choix du paiement, puis ce qui manque au compte choisi : l'IBAN et le BIC que porte la ligne de paiement, et la
	 * case de R-21. Les champs du compte s'ouvrent selon le compte coché (`VatEdi`).
	 */
	public function getVatPaymentFields(\util\FormUi $form, Configuration $eConfiguration): string {

		\Asset::js('vat', 'edi.js');

		$eBankAccount = $eConfiguration['vatPaymentBankAccount']->empty() ? new \bank\BankAccount(['iban' => NULL, 'bic' => NULL, 'paymentConfirmedAt' => NULL]) : $eConfiguration['vatPaymentBankAccount'];

		$isBank = ($eConfiguration['vatPaymentMethod'] === Configuration::BANK);
		$isComplete = ($eBankAccount['iban'] !== NULL and $eBankAccount['bic'] !== NULL);

		$h = $form->dynamicGroup($eConfiguration, 'vatPaymentBankAccount');

		$h .= '<div data-vat-payment="iban" class="'.(($isBank and $isComplete === FALSE) ? '' : 'hide').'">';
			$h .= $form->dynamicGroups($eBankAccount, ['iban', 'bic']);
		$h .= '</div>';

		// La case ne paraît que là où `BankAccount::properties()` l'exige
		$h .= '<div data-vat-payment="confirm" class="'.(($isBank and ($isComplete === FALSE or $eBankAccount['paymentConfirmedAt'] === NULL)) ? '' : 'hide').'">';
			$h .= $form->dynamicGroup($eBankAccount, 'paymentConfirmed');
		$h .= '</div>';

		return $h;

	}

	public static function getVatPaymentBankAccount(\bank\BankAccount $eBankAccount): string {

		$label = encode($eBankAccount['description']);

		if($eBankAccount['iban'] !== NULL) {
			$label = s("{account} · {iban}", ['account' => $label, 'iban' => \bank\BankAccountUi::getIbanMasked($eBankAccount['iban'])]);
		}

		return $label;

	}

	public function updatePreaccounting(\structure\Structure $eStructure, Configuration $eConfiguration, \Collection $cAccount, \financialYear\FinancialYear $eFinancialYearCurrent): string {

		$profiles = \product\ProductUi::p('profile')->values;

		$form = new \util\FormUi();

		$h = $form->openAjax('/company/configuration:doUpdatePreaccounting', ['id' => 'company-update-preaccounting', 'autocomplete' => 'off']);

		$h .= $form->hidden('structure', $eStructure);
		$h .= $form->hidden('origin', GET('origin'));
		$h .= $form->hidden('originType', GET('originType'));
		$h .= $form->hidden('originFrom', GET('originFrom'));

		$isCashReceipts = ($eFinancialYearCurrent->notEmpty() and $eFinancialYearCurrent->isCashReceipts());

		if($isCashReceipts) {

			$h .= '<div class="util-block-info">';
				$h .= s("Au livre des recettes, toutes vos ventes vont au compte de ventes, vous n'avez donc pas de numéro de compte à choisir.");
			$h .= '</div>';

			// Les comptes déjà choisis repartent tels quels, pour qu'un passage en comptabilité les retrouve
			foreach($eConfiguration['profileAccountNumber'] ?? [] as $profile => $accounts) {
				foreach($accounts as $type => $accountNumber) {
					$h .= $form->hidden('profileAccountNumber['.$profile.']['.$type.']', $accountNumber);
				}
			}

		} else {

			$h .= '<div class="util-block-info">';
				$h .= s("Les numéros de compte choisis ici s'appliquent aux ventes de vos produits qui n'ont pas leur propre numéro de compte.");
			$h .= '</div>';

			$h .= $form->section('<h3>'.s("Numéros de compte par défaut").'</h3>');

			foreach($profiles as $key => $profile) {

				// Un panier prend le compte des produits composés (Product::getAccountingProfile())
				if(in_array($key, [\product\Product::SHIPPING, \product\Product::BASKET], TRUE)) {
					continue;
				}

				$h .= $this->getAccountInput($eStructure, $eConfiguration, $form, $key, $cAccount);

			}

			if(\pass\PassSetting::isActive($eStructure)) {

				$h .= $form->section('<h3>'.s("Numéros de compte pour les abonnements").'</h3>');

				$accountNumberDefault = $eFinancialYearCurrent->empty() ? NULL : AccountSetting::PRODUCT_PASS_CLASSES[$eFinancialYearCurrent['plan']];

				$h .= $this->getAccountInput($eStructure, $eConfiguration, $form, \product\Product::PASS, $cAccount, $accountNumberDefault);

			} else {

				// L'enregistrement réécrit tous les profils et effacerait le compte déjà choisi. Un compte que la
				// ventilation des ventes refuse ne repart pas : il bloquerait le formulaire, sans champ pour le corriger
				foreach($eConfiguration['profileAccountNumber'][\product\Product::PASS] ?? [] as $type => $accountNumber) {

					if(in_array(\product\Product::PASS.ucfirst($type), $eConfiguration['propertiesBreakdown'] ?? []) === FALSE) {
						$h .= $form->hidden('profileAccountNumber['.\product\Product::PASS.']['.$type.']', $accountNumber);
					}

				}

			}

			$h .= $form->section('<h3>'.s("Numéros de compte pour les frais de livraison").'</h3>');

			$h .= $this->getAccountInput($eStructure, $eConfiguration, $form, \product\Product::SHIPPING, $cAccount);

		}

		$h .= $form->section('<h3 id="reconciliation">'.s("Gestion des écarts lors des rapprochements bancaires").'</h3>');

		if($isCashReceipts) {

			$h .= $form->group(
				NULL,
				\main\DesignUi::getCallout('info', s("Le montant reçu sur votre compte bancaire peut différer un peu du montant facturé. Jusqu'au montant indiqué ici, l'écart est enregistré en recette s'il est en votre faveur, et en dépense sinon.")),
			);

			$h .= $form->dynamicGroup($eConfiguration, 'reconciliationDifferenceAmountMax', function(\PropertyDescriber $d) {
				$d->label = s("Écart maximum enregistré en recette ou en dépense");
			});

		} else {

			$h .= $form->group(
				NULL,
				\main\DesignUi::getCallout('info', s("Il peut y arriver qu'il y ait un écart entre le montant rapproché et le montant réellement facturé. Selon la situation, ces écarts seront traités comme <badge>{product} Indemnités et autres produits</badge> ou <badge>{charge} Pénalités et autres charges</badge> s'ils ne dépassent pas un certain montant.", ['product' => AccountSetting::PRODUCT_OTHER_CLASS, 'charge' => AccountSetting::CHARGES_OTHER_CLASS, 'badge' => '<span class="badge badge-accounting">'])),
			);

			$h .= $form->dynamicGroup($eConfiguration, 'reconciliationDifferenceAmountMax');

		}

		$h .= $form->group(
			content: $form->submit(s("Enregistrer"))
		);

		$h .= $form->close();

		return $h;
	}

	public function updateAncillaryActivity(\structure\Structure $eStructure, Configuration $eConfiguration, \Collection $cAccount): string {

		$main = $eConfiguration['isAgriculturalPlan'] ? s("activité agricole") : s("activité principale");

		$form = new \util\FormUi();

		$h = $form->openAjax('/company/configuration:doUpdateAncillaryActivity', ['id' => 'company-update-ancillary', 'autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure);

			$h .= $form->dynamicGroup($eConfiguration, 'hasAncillaryActivity', function(\PropertyDescriber $d) use($eConfiguration, $main) {

				$d->label .= \util\FormUi::info(s("Une activité commerciale ou non commerciale exercée à côté de l'{value}, dont les recettes se suivent sur leurs propres numéros de compte", $main));

				if($eConfiguration['isLocked']) {
					$d->attributes['no'] = \util\FormUi::radioOption(s("non"), p("Il y a {value} numéro de compte dans l'activité annexe.", "Il y a {value} numéros de compte dans l'activité annexe.", $eConfiguration['nAccountAncillary']));
					$d->attributes['callbackRadioAttributes'] = fn($option) => ($option['value'] === 0) ? ['disabled' => 'disabled'] : [];
				}

			});

			if($eConfiguration['isLocked'] === FALSE) {
				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);
			}

		$h .= $form->close();

		if($eConfiguration['hasAncillaryActivity']) {

			if($eConfiguration['isTaxOfficeConcerned']) {

				$h .= '<h3 class="mt-2">'.s("Le service des impôts").'</h3>';

				if($eConfiguration['ancillaryTaxOfficeInformedAt'] === NULL) {

					$h .= '<p>'.s("Vous pouvez déclarer la TVA de votre activité annexe avec celle de votre activité agricole, sur une seule déclaration, tant que ses recettes ne dépassent ni 100 000 € ni la moitié de vos recettes agricoles, en moyenne annuelle TTC sur les trois années précédentes.").'</p>';
					$h .= '<p>'.s("Ce choix fait renoncer à la franchise en base de TVA pour l'activité annexe. Il se signale à votre service des impôts par une simple lettre, qui ne s'envoie qu'une fois.").'</p>';

					$h .= '<div class="flex-buttons">';
						$h .= '<a data-ajax="/company/configuration:doInformTaxOffice" post-structure="'.$eStructure['id'].'" class="btn btn-outline-primary">'.\Asset::icon('envelope-check').' '.s("J'ai informé le service des impôts").'</a>';
					$h .= '</div>';

				} else {

					$h .= \main\DesignUi::getAccentCard('success', NULL, NULL, '<p>'.s("Vous avez indiqué avoir prévenu votre service des impôts de votre activité annexe le {value}.", \util\DateUi::numeric($eConfiguration['ancillaryTaxOfficeInformedAt'], \util\DateUi::DATE)).' <a data-ajax="/company/configuration:doResetTaxOffice" post-structure="'.$eStructure['id'].'">'.s("Je ne l'ai pas encore fait").'</a></p>');

				}

			}

			$url = \structure\StructureUi::urlConnected('/account/', $eStructure);

			$h .= \main\DesignUi::getTitle('h3', s("Les numéros de compte de l'activité annexe"), '<a href="'.$url.($cAccount->empty() ? '' : '&ancillaryFilter=1').'" class="btn btn-outline-primary">'.\Asset::icon('list-columns-reverse').' '.s("Voir dans le plan comptable").'</a>', 'mt-2');

			if($cAccount->empty()) {

				$h .= '<p class="util-empty">'.s("Aucun numéro de compte n'est encore dans l'activité annexe.").'</p>';

			} else {

				$h .= '<div class="stick-xs">';
					$h .= '<table class="tr-even">';
						$h .= '<thead>';
							$h .= '<tr>';
								$h .= '<th>'.s("Numéro de compte").'</th>';
								$h .= '<th>'.s("Libellé").'</th>';
								$h .= '<th class="hide-xs-down">'.s("Catégorie").'</th>';
							$h .= '</tr>';
						$h .= '</thead>';
						$h .= '<tbody>';
							foreach($cAccount as $eAccount) {
								$h .= '<tr>';
									$h .= '<td><a href="'.\structure\StructureUi::urlConnected('/account/:update', $eStructure).'&id='.$eAccount['id'].'" class="btn btn-outline-number">'.encode($eAccount['class']).'</a></td>';
									$h .= '<td>';
										$h .= encode($eAccount['description']);
										$h .= '<div class="hide-sm-up">'.new AccountUi()->getIncomeCategory($eAccount).'</div>';
									$h .= '</td>';
									$h .= '<td class="hide-xs-down">'.new AccountUi()->getIncomeCategory($eAccount).'</td>';
								$h .= '</tr>';
							}
						$h .= '</tbody>';
					$h .= '</table>';
				$h .= '</div>';

			}

		}

		return $h;

	}

	/**
	 * @param $accountNumberDefault le compte que l'export prend d'office quand le champ reste vide. Il s'annonce dans le
	 * champ sans le remplir : enregistré comme un choix, il vaudrait aussi pour un exercice d'un autre plan
	 */
	private function getAccountInput(\structure\Structure $eStructure, Configuration $eConfiguration, \util\FormUi $form, string $profile, \Collection $cAccount, ?string $accountNumberDefault = NULL): string {

		// Absent des profils proposés à un produit : seule une offre d'abonnement crée le sien
		$profileLabel = ($profile === \product\Product::PASS) ?
			s("Abonnement") :
			\product\ProductUi::p('profile')->values[$profile];

		$eProduct = new \product\Product(['structure' => $eStructure]);
		$eProduct['propertiesBreakdown'] = array_keys(array_filter([
			'privateAccountNumber' => in_array($profile.'PrivateAccountNumber', $eConfiguration['propertiesBreakdown'] ?? []),
			'proAccountNumber' => in_array($profile.'ProAccountNumber', $eConfiguration['propertiesBreakdown'] ?? []),
		]));

		if(isset($eConfiguration['profileAccountNumber'][$profile]['privateAccountNumber'])) {

			$eProduct['privateAccountNumber'] = $eConfiguration['profileAccountNumber'][$profile]['privateAccountNumber'];
			$eProduct['privateAccount'] = $cAccount[$eProduct['privateAccountNumber']] ?? new Account();

		} else if($profile === \product\Product::SHIPPING) {

			$eProduct['privateAccountNumber'] = AccountSetting::PRODUCT_SHIPPING_ACCOUNT_CLASS;
			$eProduct['privateAccount'] = $cAccount[AccountSetting::PRODUCT_SHIPPING_ACCOUNT_CLASS] ?? new Account();

		} else {

			$eProduct['privateAccountNumber'] = NULL;
			$eProduct['privateAccount'] = new Account();

		}

		if(isset($eConfiguration['profileAccountNumber'][$profile]['proAccountNumber'])) {

			$eProduct['proAccountNumber'] = $eConfiguration['profileAccountNumber'][$profile]['proAccountNumber'];
			$eProduct['proAccount'] = $cAccount[$eProduct['proAccountNumber']] ?? new Account();
			$hasProAccount = TRUE;

		} else {

			$eProduct['proAccountNumber'] = NULL;
			$eProduct['proAccount'] = new Account();
			$hasProAccount = FALSE;

		}

		$dissociation = '<div class="form-info">'.$form->checkbox('accountDissociation', '1', [
			'callbackLabel' => fn($input) => $input.' '.s("Dissocier le numéro de compte pour la vente aux particuliers et aux professionnels"),
			'onclick' => 'CompanyConfiguration.accountDissociation(this)',
			'checked' => $hasProAccount
		]).'</div>';

		$label = $profileLabel.\util\FormUi::info(s("Vente aux clients particuliers"), $hasProAccount ? '' : 'hide');

		$h = $form->group(
			$label,
			$form->dynamicField($eProduct, 'privateAccountNumber', function($d) use($profile, $accountNumberDefault) {

				$d->name = 'profileAccountNumber['.$profile.'][privateAccountNumber]';

				if($accountNumberDefault !== NULL) {
					$d->placeholder = s("{value} par défaut", $accountNumberDefault);
				}

			}).$dissociation,
			['data-wrapper' => $profile.'PrivateAccountNumber'],
		);

		$label = $profileLabel.\util\FormUi::info(s("Vente aux clients professionnels"));
		$h .= $form->group(
			$label,
			$form->dynamicField($eProduct, 'proAccountNumber', function($d) use($profile) {
				$d->name = 'profileAccountNumber['.$profile.'][proAccountNumber]';
			}),
			['data-wrapper' => $profile.'ProAccountNumber'] + ($hasProAccount ? [] : ['class' => 'hide'])
		);

		return $h;
	}

	public static function p(string $property): \PropertyDescriber {

		$d = Configuration::model()->describer($property, [
			'hasAncillaryActivity' => s("J'ai une activité annexe"),
			'proofMissingThreshold' => s("Seuil d'alerte"),
			'proofAccountShare' => s("Part des débits du compte sans justificatif"),
			'proofAccountAmount' => s("Montant des débits du compte sans justificatif"),
			'vatRof' => s("Référence de TVA"),
			'taxReturnRof' => s("Référence de la liasse"),
			'vatPaymentBankAccount' => s("Prélever sur"),
			'reconciliationDifferenceAmountMax' => s("Écart maximum autorisé pour une gestion en compte <badge>{productAccount}</badge> ou <badge>{chargeAccount}</badge>", ['productAccount' => AccountSetting::PRODUCT_OTHER_CLASS, 'chargeAccount' => AccountSetting::CHARGES_OTHER_CLASS, 'badge' => '<span class="badge badge-accounting">']),
		]);

		switch($property) {

			case 'hasAncillaryActivity' :
				$d->field = 'yesNo';
				break;

			case 'vatRof' :
				$d->default = fn(Configuration $e) => $e->getVatRof();
				$d->labelAfter = \util\FormUi::info(s("La référence de votre obligation de TVA auprès des impôts. Elle figure dans votre espace professionnel sur impots.gouv.fr, parmi vos obligations fiscales, et s'écrit TVA suivi d'un numéro."));
				$d->after = fn(\util\FormUi $form, Configuration $e) => ($e['vatRof'] === NULL) ? \util\FormUi::info(s("Valeur par défaut de {siteName}.")) : '';
				break;

			// La référence proposée est celle que l'envoi porterait
			case 'taxReturnRof' :
				$d->default = fn(Configuration $e) => $e['taxReturnRofSent'];
				$d->labelAfter = \util\FormUi::info(s("La référence de votre obligation d'impôt sur les bénéfices auprès des impôts. Elle figure dans votre espace professionnel sur impots.gouv.fr, parmi vos obligations fiscales, et s'écrit IS ou BA suivi d'un numéro."));
				$d->after = fn(\util\FormUi $form, Configuration $e) => ($e['taxReturnRof'] === NULL) ? \util\FormUi::info(s("Valeur par défaut de {siteName}.")) : '';
				break;

			// Les comptes prélevables et le paiement par la structure elle-même, en une liste : le mode se lit dans la
			// valeur choisie (`Configuration::properties()`). Chaque compte dit l'IBAN et le BIC qu'il porte déjà, que
			// le formulaire demande sinon
			case 'vatPaymentBankAccount' :
				$d->wrapper = 'vatPaymentMethod vatPaymentBankAccount';
				$d->field = function(\util\FormUi $form, Configuration $e): string {

					$values = [];

					foreach($e['cBankAccount'] as $eBankAccount) {
						$values[] = [
							'value' => $eBankAccount['id'],
							'label' => ConfigurationUi::getVatPaymentBankAccount($eBankAccount),
							'attributes' => [
								'data-iban' => $eBankAccount['iban'] ?? '',
								'data-bic' => $eBankAccount['bic'] ?? '',
								'data-confirmed' => ($eBankAccount['paymentConfirmedAt'] !== NULL) ? '1' : '',
							],
						];
					}

					$values[] = [
						'value' => Configuration::SELF,
						'label' => s("Je paie moi-même dans mon espace professionnel"),
						'attributes' => ['data-self' => '1'],
					];

					$selected = match($e['vatPaymentMethod']) {
						NULL => NULL,
						Configuration::SELF => Configuration::SELF,
						Configuration::BANK => $e['vatPaymentBankAccount']['id'],
					};

					return $form->radios('vatPaymentBankAccount', $values, $selected, [
						'required' => TRUE,
						'onchange' => 'VatEdi.selectPayment(this)',
					]);

				};
				break;

			case 'proofMissingThreshold' :
				$d->unit = s("€");
				$d->attributes['min'] = 0;
				break;

			case 'proofAccountShare' :
				$d->unit = s("%");
				$d->attributes['min'] = 0;
				$d->attributes['max'] = 100;
				break;

			case 'proofAccountAmount' :
				$d->unit = s("€");
				$d->attributes['min'] = 0;
				break;

			case 'reconciliationDifferenceAmountMax' :
				$d->unit = s("€");
				$d->attributes['min'] = 0;
				$d->attributes['max'] = \bank\BankSetting::MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC;
				break;

		}

		return $d;

	}

}
?>
