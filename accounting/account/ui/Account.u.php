<?php
namespace account;

class AccountUi {

	public function __construct() {

		\Asset::css('company', 'company.css');
		\Asset::css('account', 'account.css');

		\Asset::js('account', 'account.js');
		\Asset::js('account', 'settings.js');

	}

	public function getManageTitle(\structure\Structure $eStructure, string $omnibox = ''): string {

		return \main\DesignUi::getPageHeader(
			s("Le plan comptable"),
			back: \structure\StructureUi::urlSettingsAccounting($eStructure),
			create: $eStructure['cFinancialYear']->notEmpty() ? \main\DesignUi::getCreateButton(\structure\StructureUi::urlConnected('/account/:create'), s("Créer un numéro de compte")) : '',
			search: $omnibox
		);

	}

	/**
	 * Le plan comptable tant que la structure n'a aucun exercice : le plan d'une structure se crée avec
	 * son premier exercice, et l'affiche porte le seul geste qui l'ouvre.
	 */
	public function getStart(\structure\Structure $eStructure): string {

		$content = '<p>'.s("Votre plan comptable sera créé avec votre premier exercice comptable. Vous pourrez ensuite y ajouter vos propres numéros de compte.").'</p>';

		return \main\DesignUi::getStartPoster(
			title: s("Créez votre premier exercice"),
			word: s("premier exercice"),
			content: $content,
			buttons: '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:create', $eStructure).'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Créer l'exercice comptable").'</a>'
		);

	}

	/**
	 * La recherche du plan comptable, tirée de l'adresse (`main\OmniboxUi::getFromSearch()`) : le numéro et le libellé se
	 * tapent, les filtres se posent en puces. L'exercice affiché voyage avec la recherche.
	 */
	public function getOmnibox(\Search $search, int $found): string {

		$url = \structure\StructureUi::urlConnected('/account/');
		$eFinancialYearSearch = $search->get('financialYear');

		if($eFinancialYearSearch !== NULL and $eFinancialYearSearch->notEmpty()) {
			$url .= '&financialYear='.$eFinancialYearSearch['id'];
		}

		return \main\OmniboxUi::getFromSearch(
			$search,
			self::getSearchFields(),
			$url,
			placeholder: s("Numéro, libellé..."),
			count: p("{value} compte", "{value} comptes", $found)
		);

	}

	public static function getSearchFields(): array {

		$fields = [
			[
				'name' => 'classPrefix',
				'group' => s("Numéro de compte"),
				'text' => s("Comptes {value}", '{value}'),
				'pattern' => '^[0-9A-Za-z]+$',
			],
			[
				'name' => 'description',
				'group' => s("Libellé"),
				'text' => s("Libellé contenant {value}", '{value}'),
			],
			[
				'name' => 'vatFilter',
				'group' => s("TVA"),
				'values' => ['1' => s("Avec compte de TVA")],
				'chips' => TRUE,
			],
			[
				'name' => 'customFilter',
				'group' => s("Personnalisation"),
				'values' => ['1' => s("Comptes personnalisés")],
				'chips' => TRUE,
			],
		];

		if(Account::isAncillaryWritable()) {
			$fields[] = [
				'name' => 'ancillaryFilter',
				'group' => s("Activité annexe"),
				'values' => ['1' => s("Comptes de l'activité annexe")],
				'chips' => TRUE,
			];
		}

		return $fields;

	}

	public function getTabs(\structure\Structure $eStructure, \Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYearSelected): string {

		$getArgs = $_GET;
		unset($getArgs['origin']);
		unset($getArgs['structure']);
		unset($getArgs['financialYear']);
		$h = '<div class="tabs tabs-h tabs-h-fold">';
			$h .= '<div class="tabs-item tabs-item-sticked">';

				foreach($cFinancialYear as $eFinancialYear) {

					$isSelected = $eFinancialYear->is($eFinancialYearSelected);

					$url = \structure\StructureUi::urlConnected('/account/', $eStructure).'&'.http_build_query(array_merge($getArgs, ['financialYear' => $eFinancialYear['id']]));

					$h .= '<a class="tab-item'.($isSelected ? ' selected' : '').'" data-tab="'.$eFinancialYear['id'].'" href="'.$url.'">';
						$label = '<div class="text-center">';
							$label .= s("Exercice {value}", \financialYear\FinancialYearUi::getYear($eFinancialYear));
						$label .= '</div>';
						$h .= $label;
					$h .= '</a>';

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;
	}

	public function list(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYearSelected, \Collection $cAccount, \Collection $cJournalCode): string {

		\Asset::css('company' , 'company.css');

		$displayProductsCount = $cAccount->match(fn($eAccount) => ($eAccount['nProductPro'] ?? 0) > 0 or ($eAccount['nProductPrivate'] ?? 0) > 0);
		$displayOperationsCount = $cAccount->match(fn($eAccount) => (array_sum($eAccount['operationByFinancialYear']) ?? 0) > 0);
		$displayThirdParty = $cAccount->match(fn($eAccount) => $eAccount['thirdParty']->notEmpty() > 0);
		$displayActive = $cAccount->match(fn($eAccount) => $eAccount['custom'] === TRUE) > 0;

		\Asset::css('util', 'batch.css');
		\Asset::js('util', 'batch.js');

		// Le plan d'un exercice clos se lit sans se modifier (`Account::acceptUpdate()`) : ni sélection ni fiche
		$writable = $eFinancialYearSelected->acceptAccountingWrite();

		$h = '';

		if($eStructure['eFinancialYear']->isCashReceipts()) {

			// Les comptes que reçoit le livre (`CashReceiptsBookLib::getClasses()`), dont les apports et retraits suivent la forme juridique
			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("Votre exercice {value} est tenu avec un livre des recettes, qui reçoit les comptes suivants :", \financialYear\FinancialYearUi::getYear($eStructure['eFinancialYear'])).'</p>';
				$h .= '<ul>';
					$h .= '<li>'.s("classe {value} pour les recettes", AccountSetting::PRODUCT_ACCOUNT_CLASS).'</li>';
					$h .= '<li>'.s("classe {value} pour les dépenses", AccountSetting::CHARGE_ACCOUNT_CLASS).'</li>';
					$h .= '<li>'.s("comptes 20 à 24 pour les achats d'immobilisations").'</li>';
					if($eStructure['eFinancialYear']->isIndividual()) {
						$h .= '<li>'.s("compte {value} pour vos apports et vos retraits", AccountSetting::OWNER_S_ACCOUNT_CLASS).'</li>';
					} else {
						$h .= '<li>'.s("comptes {capital} et {associate} pour les apports et les retraits des associés", ['capital' => AccountSetting::CAPITAL_CLASS, 'associate' => AccountSetting::ASSOCIATE_ACCOUNT_CLASS]).'</li>';
					}
					$h .= '<li>'.s("comptes {loans}, {financial} et {deposits} pour les emprunts, les prêts, les cautions et les sommes reçues pour un tiers", ['loans' => AccountSetting::LOANS_CLASS, 'financial' => implode(', ', AccountSetting::FINANCIAL_ASSETS_CLASSES), 'deposits' => AccountSetting::OTHER_DEBTORS_CREDITORS_ACCOUNT_SUBCLASS]).'</li>';
				$h .= '</ul>';
				$h .= '<p>'.s("Les dotations, les reprises et les variations de stock ne sont pas reçues, parce qu'elles ne sont ni encaissées ni payées.").'</p>';
			$h .= '</div>';

		}

		$h .= '<div class="util-overflow-frame" onrender="AccountSettings.keepScroll(this)">';

			$h .= '<table id="account-list" class="tr-even tr-hover" data-batch="#batch-journal">';

				$h .= '<thead class="thead-sticky">';
					$h .= '<tr>';
						if($writable) {
							$h .= '<th class="td-checkbox" rowspan="2">';
								$h .= '<input type="checkbox" name="batch[]" batch-type="item" value="" oninput="AccountSettings.toggleSelection(this)"/>';
							$h .= '</th>';
						}
						$h .= '<th rowspan="2">';
							$h .= s("Numéro de compte");
						$h .= '</th>';
						$h .= '<th rowspan="2">';
							$h .= s("Libellé");
						$h .= '</th>';
						$h .= '<th rowspan="2" class="text-center">';
							$h .= s("Journal");
						$h .= '</th>';
						if($displayThirdParty) {
							$h .= '<th rowspan="2" class="hide-xs-down">'.s("Tiers").'</th>';
						}
						$h .= '<th colspan="2" class="text-center hide-xs-down">';
							$h .= s("TVA");
						$h .= '</th>';

						if($displayOperationsCount) {
							if($eStructure['cFinancialYear']->count() >= 2) {
								$colspan = 2;
							} else {
								$colspan = 1;
							}
							$h .= '<th colspan="'.$colspan.'" class="text-center hide-xs-down">';
								$h .= s("Opérations");
							$h .= '</th>';
						}

						if($displayProductsCount) {
							$h .= '<th colspan="2" class="text-center hide-xs-down">';
								$h .= s("Produits");
							$h .= '</th>';
						}

						if($displayActive) {
							$h .= '<th rowspan="2" class="hide-xs-down">'.s("Activé").'</th>';
						}

					$h .= '</tr>';

					$h .= '<tr>';
						$h .= '<th class="hide-xs-down">';
							$h .= s("Compte");
						$h .= '</th>';
						$h .= '<th class="hide-xs-down">';
							$h .= s("Taux");
						$h .= '</th>';
						$financialYears = [];
						$nFinancialYear = 0;
						if($displayOperationsCount) {
							$nFinancialYear = 0;
							foreach($eStructure['cFinancialYear'] as $eFinancialYear) {
								if($nFinancialYear >= 2) {
									break;
								}
								$class = ($eStructure['cFinancialYear']->count() >= 2) ? 'text-end' : 'text-center';
								$class .= ' hide-xs-down';
								$nFinancialYear++;
								$financialYears[] = $eFinancialYear['id'];
								$h .= '<th class="'.$class.'">'.$eFinancialYear->getLabel().'</th>';
							}
						}
						if($displayProductsCount) {
							$h .= '<th class="text-center hide-xs-down">';
								$h .= s("Particulier");
							$h .= '</th>';
							$h .= '<th class="text-center hide-xs-down">';
								$h .= s("Pro");
							$h .= '</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

				foreach($cAccount as $eAccount) {

					$classNumber = strlen($eAccount['class']) - 2;

					$h .= '<tr id="'.self::getLineId($eAccount).'" name="account-'.$eAccount['class'].'" class="'.($eAccount['visible'] ? '' : 'account_not-visible').' '.($eAccount['status'] !== Account::ACTIVE ? 'tr-disabled' : '').'">';

						if($writable) {
							$h .= '<td class="td-checkbox">';
								$h .= '<label>';
									$h .= '<input type="checkbox" name="batch[]" value="'.$eAccount['id'].'"oninput="AccountSettings.changeSelection(this)"/>';
								$h .= '</label>';
							$h .= '</td>';
						}

						$number = $classNumber === 0 ? '<b>'.encode($eAccount['class']).'</b>' : encode($eAccount['class']);

						$h .= '<td>';
							if($writable) {
								$h .= '<a href="'.\structure\StructureUi::urlConnected('/account/:update').'&id='.$eAccount['id'].'" class="btn btn-outline-number account-list-number" style="--account-depth: '.$classNumber.'">'.$number.'</a>';
							} else {
								$h .= '<span class="account-list-number" style="--account-depth: '.$classNumber.'">'.$number.'</span>';
							}
						$h .= '</td>';


						$h .= '<td id="'.self::getCellId($eAccount, 'description').'">'.$this->getDescription($eStructure, $eAccount).'</td>';

						$h .= '<td id="'.self::getCellId($eAccount, 'journalCode').'" class="td-min-content text-center">'.$this->getJournalCode($eStructure, $eAccount).'</td>';

						if($displayThirdParty) {
							$h .= '<td class="text-center hide-xs-down">';
								if($eAccount['thirdParty']->notEmpty()) {
									$h .= '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.urlencode($eAccount['thirdParty']['id']).'">'.encode($eAccount['thirdParty']['name']).'</a>';
								}
							$h .= '</td>';
						}

						$h .= '<td id="'.self::getCellId($eAccount, 'vatClass').'" class="t-highlight hide-xs-down">'.$this->getVatClass($eAccount).'</td>';

						$h .= '<td id="'.self::getCellId($eAccount, 'vatRate').'" class="text-center td-min-content t-highlight hide-xs-down">'.$this->getVatRate($eStructure, $eAccount).'</td>';

						if($displayOperationsCount) {

							$nFinancialYearCurrent = 0;
							foreach($financialYears as $financialYear) {

								$eFinancialYear = $eStructure['cFinancialYear']->offsetGet($financialYear);

								if($nFinancialYear === 1) {
									$class = 't-highlight';
								} else if($nFinancialYearCurrent === 0) {
									$class = 't-highlight';
								} else {
									$class = 't-highlight';
								}
								$h .= '<td class="text-end hide-xs-down '.$class.'">';

									if(($eAccount['operationByFinancialYear'][$financialYear] ?? 0) > 0) {
										$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?accountLabel='.$eAccount['class'].'">'.($eAccount['operationByFinancialYear'][$financialYear] ?? 0).'</a>';
									}

								$h .= '</td>';

								$nFinancialYearCurrent++;
							}

						}

						if($displayProductsCount) {
							$h .= '<td class="text-center t-highlight hide-xs-down"><a href="'.new \structure\StructureUi()->urlSellingProductsAll($eStructure).'?privateAccountNumber='.$eAccount['class'].'">'.(($eAccount['nProductPrivate'] ?? 0) > 0 ? $eAccount['nProductPrivate'] : '').'</a></td>';
							$h .= '<td class="text-center t-highlight hide-xs-down"><a href="'.new \structure\StructureUi()->urlSellingProductsAll($eStructure).'?proAccountNumber='.$eAccount['class'].'">'.(($eAccount['nProductPro'] ?? 0) > 0 ? $eAccount['nProductPro'] : '').'</a></td>';
						}

						if($displayActive) {
							$h .= '<td id="'.self::getCellId($eAccount, 'status').'" class="hide-xs-down">'.$this->getStatus($eAccount).'</td>';
						}


					$h .= '</tr>';
				}

				$h .= '<tbody>';
			$h .= '</table>';

		$h .= '</div>';

		if($writable) {
			$h .= $this->getBatch($eStructure, $cJournalCode);
		}

		return $h;

	}

	public static function getCellId(Account $eAccount, string $property): string {

		return match($property) {
			'description' => 'account-description-',
			'journalCode' => 'account-journal-code-',
			'vatClass' => 'account-vat-class-',
			'vatRate' => 'account-vat-rate-',
			'status' => 'account-status-',
		}.$eAccount['id'];

	}

	public static function getLineId(Account $eAccount): string {
		return 'account-'.$eAccount['id'];
	}

	public static function getPropertiesRepainted(array $propertiesChanged): array {

		$propertiesRepainted = [];

		foreach($propertiesChanged as $property) {
			$propertiesRepainted = array_merge($propertiesRepainted, match($property) {
				'vatClass' => ['vatClass', 'vatRate'],
				'incomeCategory', 'sharedIncomeCategory', 'sharedPartPercent' => ['description'],
				'status' => ['status', 'description'],
				'description', 'journalCode', 'vatRate' => [$property],
			});
		}

		return array_values(array_unique($propertiesRepainted));

	}

	public function getCell(\structure\Structure $eStructure, Account $eAccount, string $property): string {

		return match($property) {
			'description' => $this->getDescription($eStructure, $eAccount),
			'journalCode' => $this->getJournalCode($eStructure, $eAccount),
			'vatClass' => $this->getVatClass($eAccount),
			'vatRate' => $this->getVatRate($eStructure, $eAccount),
			'status' => $this->getStatus($eAccount),
		};

	}

	public function getDescription(\structure\Structure $eStructure, Account $eAccount): string {

		$classNumber = strlen($eAccount['class']) - 2;

		$h = '<div class="ml-'.$classNumber.'">';
			$h .= $classNumber === 0 ? '<b>' : '';
				if($eAccount->acceptUpdateDescription()) {
					$eAccount->setQuickAttribute('structure', $eStructure['id']);
					$eAccount->setQuickAttribute('property', 'description');
					$h .= $eAccount->quick('description', encode($eAccount['description']));
				} else {
					$h .= encode($eAccount['description']);
				}
			$h .= $classNumber === 0 ? '</b>' : '';
			if($eAccount->isAncillary()) {
				$h .= '<div class="account-income-category">'.$this->getIncomeCategory($eAccount).'</div>';
			} else if($eAccount->isShared()) {
				$h .= '<div class="account-income-category">'.$this->getShared($eAccount).'</div>';
			}
			if($this->isDisableLocked($eAccount)) {
				$h .= '<div class="util-annotation">'.s("Employé en comptabilité").'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	public function getJournalCode(\structure\Structure $eStructure, Account $eAccount): string {

		if($eAccount['visible'] === FALSE or mb_strlen($eAccount['class']) <= 2) {
			return '';
		}

		// Le plan d'un exercice clos montre encore le journal de chaque compte, sans le bouton qui le change
		if($eAccount->acceptUpdateJournalCode() === FALSE) {
			return $eAccount['journalCode']->notEmpty() ? new \journal\JournalCodeUi()->getColoredName($eAccount['journalCode']) : '';
		}

		$eAccount->setQuickAttribute('structure', $eStructure['id']);
		$eAccount->setQuickAttribute('property', 'journalCode');

		return $eAccount->quick('journalCode', $eAccount['journalCode']->notEmpty() ? new \journal\JournalCodeUi()->getColoredName($eAccount['journalCode']) : \Asset::icon('plus-circle'));

	}

	public function getVatRate(\structure\Structure $eStructure, Account $eAccount): string {

		if(strlen($eAccount['class']) < 3) {
			return '';
		}

		if($eAccount['vatRate'] !== NULL) {
			$vatRate = \util\TextUi::pc($eAccount['vatRate'], 2);
		} else if($this->isVatRateInherited($eAccount)) {
			$vatRate = '<span class="color-muted">'.\Asset::icon('magic').' ';
				$vatRate .= \util\TextUi::pc($eAccount['vatAccount?']()->fetch()['vatRate'] ?? 0, 2);
			$vatRate .= '</span>';
		} else {
			return '<span class="color-muted">'.s("N/A").'</span>';
		}

		if($eAccount->acceptUpdateVatRate()) {
			$eAccount->setQuickAttribute('structure', $eStructure['id']);
			$eAccount->setQuickAttribute('property', 'vatRate');
			return $eAccount->quick('vatRate', $vatRate);
		}

		return $vatRate;

	}

	private function isVatRateInherited(Account $eAccount): bool {
		return (strlen($eAccount['class']) >= 3 and $eAccount['vatRate'] === NULL and $eAccount['vatClass'] !== NULL);
	}

	public function getVatClass(Account $eAccount): string {

		if($eAccount['vatClass'] === NULL) {
			return '';
		}

		return '<a '.attr('onclick', 'AccountSettings.scrollTo('.$eAccount['vatClass'].');').'>'.encode($eAccount['vatClass']).'</a>';

	}

	private function isDisableLocked(Account $eAccount): bool {
		return ($eAccount['status'] === Account::ACTIVE and $eAccount->acceptUpdateStatus() and $eAccount->acceptDisable() === FALSE);
	}

	public function getStatus(Account $eAccount): string {

		return \util\TextUi::switch([
			'disabled' => ($eAccount->acceptUpdateStatus() === FALSE or $this->isDisableLocked($eAccount)),
			'id' => 'product-switch-'.$eAccount['id'],
			'data-ajax' => $eAccount->canWrite() ? \structure\StructureUi::urlConnected('/account/:doUpdateStatus') : NULL,
			'post-id' => $eAccount['id'],
			'post-status' => ($eAccount['status'] === Account::ACTIVE) ? Account::INACTIVE : Account::ACTIVE
		], $eAccount['status'] === Account::ACTIVE, s("Activé"), s("Désactivé"));

	}

	public function getIncomeCategory(Account $eAccount): string {

		return '<span class="badge badge-outline">'.self::getIncomeCategoriesShort()[$eAccount['incomeCategory']].'</span>';

	}

	public function getBatch(\structure\Structure $eStructure, \Collection $cJournalCode): string {

		$menu = '<a data-dropdown="top-start" class="batch-journal-code batch-item">';
			$menu .= \Asset::icon('journal-bookmark');
			$menu .= '<span style="letter-spacing: -0.2px">'.s("Journal").'</span>';
		$menu .= '</a>';

		$menu .= '<div class="dropdown-list">';

			$menu .= '<div class="dropdown-title">'.s("Changer de journal").'</div>';
			foreach($cJournalCode as $eJournalCode) {
				$menu .= '<a style="margin: 0.25rem;" data-ajax-submit="'.\structure\StructureUi::urlConnected('/account/:doUpdateJournalCollection').'" data-ajax-target="#batch-journal-form" post-journal-code="'.$eJournalCode['id'].'" class="dropdown-item">'.new \journal\JournalCodeUi()->getColoredName($eJournalCode).'</a>';
			}
			$menu .= '<a data-ajax-submit="'.\structure\StructureUi::urlConnected('/account/:doUpdateJournalCollection').'" data-ajax-target="#batch-journal-form" post-journal-code="" class="dropdown-item"><i>'.s("Pas de journal").'</i></a>';
		$menu .= '</div>';

		return \util\BatchUi::group('batch-journal', $menu, '', title: s("Pour les numéros de compte sélectionnés"));

	}
	// Le numéro affiché, et au survol le compte entier dans l'infobulle du design system. Le numéro vit dans la colonne de droite d'un tableau, souvent sur sa première ligne : la bulle s'ouvre vers la gauche et dessous.
	public function getTooltip(string $number, Account $eAccount, string $more = ''): string {
		return '<span class="util-tooltip util-tooltip-end util-tooltip-below" data-tooltip="'.encode($eAccount['class'].' '.$eAccount['description'].$more).'">'.encode($number).'</span>';
	}

	public function getAssociateDescription(\thirdParty\ThirdParty $eThirdParty): string {
		return s("Compte courant {thirdParty}", ['thirdParty' => $eThirdParty['name']]);
	}

	public static function getAssociateMissing(string $text): string {

		$h = '<div class="util-block-info">';
			$h .= '<h3>'.s("Vous n'avez pas enregistré de compte associé").'</h3>';
			$h .= '<p>'.$text.'</p>';
			$h .= '<a href="'.\structure\StructureUi::urlConnected('/account/').'" class="btn btn-outline-primary">'.s("Paramétrer mes numéros de compte").'</a>';
		$h .= '</div>';

		return $h;

	}

	public static function getVatRuleByAccount(Account|\company\GenericAccount $eAccount, \financialYear\FinancialYear $eFinancialYear): ?string {

		if($eAccount['class'] !== NULL) {

			// La cession d'un bien immobilisé déjà utilisé est exonérée, sauf si le bien a ouvert droit à déduction à son
			// achat (article 261 du CGI, 3, 1° a). Seule la structure sait lequel des deux : aucune règle n'est proposée,
			// ni celle du 75 ou du 77, hors champ, ni une autre. Le 775 porte les cessions des exercices ouverts avant 2025.
			if(
				str_starts_with($eAccount['class'], AccountSetting::PRODUCT_ASSET_VALUE_CLASS) or
				str_starts_with($eAccount['class'], AccountSetting::PRODUCT_ASSET_VALUE_CLOSED_CLASS)
			) {
				return NULL;
			}

			foreach(AccountSetting::VAT_RULES_ACCOUNTS as $vatCode => $accounts) {

				foreach($accounts as $account) {

					if(str_starts_with($account, '!')) {
						$exclude = TRUE;
						$account = mb_substr($account, 1);
					} else {
						$exclude = FALSE;
					}

					if(AccountLabelLib::isFromClass($eAccount['class'], (string)$account)) {
						if($exclude) {
							break;
						}
						return $vatCode;
					}

				}
			}
		}

		if($eAccount['vatClass'] === NULL) {
			return \journal\Operation::VAT_HC;
		}

		return \journal\Operation::VAT_STD;

	}

	/**
	 * @param string|null $nature la catégorie d'achat qui a trouvé le compte, quand ni son numéro ni son nom ne portent le mot cherché
	 */
	public static function getAutocomplete(\structure\Structure $eStructure, Account|\company\GenericAccount $eAccount, \Search $search = new \Search(), ?string $nature = NULL): array {

		\Asset::css('media', 'media.css');

		$itemHtml = encode($eAccount['class'].' '.$eAccount['description']);
		if(
			$search->get('classPrefix')
			and $search->get('classPrefix') === (string)AccountSetting::VAT_CLASS
			and $eAccount['vatRate'] !== NULL
		) {
			$itemHtml .= ' ('.$eAccount['vatRate'].'%)';
		}
		// Un seul bloc, comme les autres listes : l'annotation se lit sous le compte et non à côté
		if($nature !== NULL) {
			$itemHtml = '<div>'.$itemHtml.'<div class="util-annotation">'.s("par la catégorie {value}", encode(\company\NatureUi::getName($nature))).'</div></div>';
		}

		$autocomplete = [
			'value' => $eAccount['class'],
			'itemHtml' => $itemHtml,
			'itemText' => $eAccount['class'].' '.$eAccount['description'],
		];

		if($search->get('withDetails')) {
			$autocomplete['class'] = encode($eAccount['class']);
			$autocomplete['description'] = encode($eAccount['description']);
			$autocomplete['structure'] = $eStructure['id'];
		}
		if($search->get('withJournal')) {
			$autocomplete['journalCode'] = ($eAccount['journalCode']['id'] ?? NULL);
		}
		if($search->get('withVat')) {

			$vatRate = 0.0;
			$vatClass = '';
			// Un compte qui ne propose aucune règle (getVatRuleByAccount()) laisse la structure choisir : ni son compte de
			// TVA rattaché ni un taux ne se proposent davantage.
			$proposesRule = (self::getVatRuleByAccount($eAccount, new \financialYear\FinancialYear()) !== NULL);

			if($proposesRule and $eAccount['vatClass'] !== NULL) {
				$vatClass = $eAccount['vatClass'];
				if($eAccount['vatRate'] !== NULL) {
					$vatRate = $eAccount['vatRate'];
				} else {
					$eAccountVat = $eAccount['vatAccount?']()->fetch();
					if($eAccountVat->notEmpty()) {
						$vatRate = $eAccountVat['vatRate'];
					} else {
						$vatRate = 0;
					}
				}
			} else if(
				$proposesRule and
				$eAccount['vatRate'] !== NULL and
				(
					str_starts_with($eAccount['class'], (string)AccountSetting::CHARGE_ACCOUNT_CLASS) or
					str_starts_with($eAccount['class'], (string)AccountSetting::PRODUCT_ACCOUNT_CLASS)
				)
			) {
				$vatRate = $eAccount['vatRate'];
			}

			$autocomplete['vatRule'] = $eAccount['vatRule'];
			// Ni une opération exonérée ni une opération hors champ ne portent de taux, même rattachées à un compte de TVA
			$autocomplete['vatRate'] = in_array($autocomplete['vatRule'], [\journal\Operation::VAT_0, \journal\Operation::VAT_HC], TRUE) ? 0 : $vatRate;
			$autocomplete['vatClass'] = $vatClass;
			// Le compte de TVA que seule la règle « Avec TVA », choisie, lirait (journal\PatternLine::acceptsVat())
			$autocomplete['vatClassStd'] = ($proposesRule or $eAccount['vatClass'] === NULL) ? '' : $eAccount['vatClass'];
		}

		return $autocomplete;

	}

	public static function getAutocompleteWithout(\structure\Structure $eStructure): array {

		$text = s("Produit sans compte");

		return [
			'value' => 0,
			'class' => '',
			'description' => $text,
			'vatRate' => 0,
			'vatClass' => '',
			'structure' => $eStructure['id'],
			'itemHtml' => $text,
			'itemText' => $text,
			'journalCode' => NULL,
		];

	}

	public static function getAutocompleteCreate(\structure\Structure $eStructure): array {

		$item = \Asset::icon('gear');
		$item .= '<div>'.s("Gérer les comptes").'</div>';

		return [
			'type' => 'link',
			'link' => \structure\StructureUi::urlConnected('/account/'),
			'itemHtml' => $item,
			'target' => '_blank',
		];

	}

	public function query(\PropertyDescriber $d, \structure\Structure $eStructure, bool $multiple = FALSE): void {

		$d->prepend = \Asset::icon('journal-text');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Commencez à saisir le numéro de compte...");
		$d->multiple = $multiple;

		$d->autocompleteUrl = \structure\StructureUi::urlConnected('/account/:query', $eStructure);

		$d->autocompleteResults = function(Account|\company\GenericAccount|string $eAccount, $e = NULL) use ($eStructure) {
			if($eStructure->empty() and $e !== NULL) {
				$eStructure = $e['structure'];
			}
			if(($eAccount['id'] ?? NULL) === 0) {
				return self::getAutocompleteWithout($eStructure);
			}

			if(is_string($eAccount)) {
				$eAccount = new \company\GenericAccount([
					'class' => $eAccount,
					'vatRate' => NULL,
					'description' => NULL,
				]);
			}

			return self::getAutocomplete($eStructure, $eAccount);
		};

	}

	public static function getAutocompleteLabel(string $query, \structure\Structure $eStructure, string $label): array {

		\Asset::css('media', 'media.css');

		return [
			'value' => $label,
			'structure' => $eStructure['id'],
			'itemHtml' => str_replace(encode($query), '<b>'.encode($query).'</b>', encode($label)),
			'itemText' => $label,
		];

	}

	public function queryLabel(\PropertyDescriber $d, \structure\Structure $eStructure, ?string $query, bool $multiple = FALSE): void {

		$d->prepend = \Asset::icon('123');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Commencez à saisir le numéro de compte...");
		$d->multiple = $multiple;

		$d->autocompleteUrl = \structure\StructureUi::urlConnected('/account/:queryLabel');
		$d->autocompleteResults = function(string $label) use ($eStructure, $query) {
			return self::getAutocompleteLabel($query, $eStructure, $label);
		};

		$d->autocompleteTextual = TRUE;
	}

	public function create(\structure\Structure $eStructure, Account $eAccount): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/account/:doCreate'), ['id' => 'account-account-create', 'autocomplete' => 'off']);

		$h .= $form->asteriskInfo();

		$isAncillaryWritable = Account::isAncillaryWritable();

		$h .= $form->dynamicGroups($eAccount, ['financialYear*', 'class*', 'description*'], [
			'financialYear*' => function(\PropertyDescriber $d) use($eStructure, $eAccount, $isAncillaryWritable) {
				$values = $eStructure['cFinancialYear']->makeArray(fn($e) => ['label' => s("Exercice {value}", \financialYear\FinancialYearUi::getYear($e)), 'value' => $e['id']]);
				$d->values = $values;
				$d->required = TRUE;
				$onchange = [];
				if($eAccount['breakdownFinancialYears'] !== []) {
					$onchange[] = 'Account.checkBreakdown(this.form.qs("[data-breakdown-class]"));';
				}
				if($isAncillaryWritable) {
					$onchange[] = 'Account.checkAncillary(this.form.qs("[data-ancillary-parents]"));';
				}
				if($onchange !== []) {
					$d->attributes['onchange'] = implode(' ', $onchange);
				}
			},
			'class*' => function(\PropertyDescriber $d) use($eAccount, $isAncillaryWritable) {
				if($eAccount['breakdownFinancialYears'] !== []) {
					$d->attributes['oninput'] .= ' Account.checkBreakdown(this);';
					$d->attributes['data-breakdown-class'] = AccountSetting::PRODUCT_FINISHED_ACCOUNT_CLASS;
					$d->attributes['data-breakdown-classes'] = implode(' ', AccountSetting::PRODUCT_FINISHED_BREAKDOWN_CLASSES);
					$d->attributes['data-breakdown-financial-years'] = implode(' ', $eAccount['breakdownFinancialYears']);
					$d->after = \util\FormUi::info('<div class="color-warning">'.s("La liasse fiscale ne prévoit que les comptes de 7011 à 7014. Utilisez l'une de ces subdivisions pour vos ventes.").'</div>', 'account-breakdown-hint hide');
				} else {
					$d->after = NULL;
				}
				if($isAncillaryWritable) {
					$d->attributes['oninput'] .= ' Account.checkAncillary(this);';
					$d->attributes['onrender'] = 'Account.checkAncillary(this);';
					$d->attributes['data-ancillary-parents'] = json_encode($eAccount['ancillaryParents'], JSON_FORCE_OBJECT);
					$d->attributes['data-ancillary-parent-text'] = s("Sous-compte du {value}", '{parent}');
					$d->after .= \util\FormUi::info('', 'account-ancillary-parent hide');
				}
			},
		]);

		if($isAncillaryWritable) {
			$eFinancialYear = $eAccount['financialYear']->notEmpty() ? $eAccount['financialYear'] : $eStructure['eFinancialYear'];
			$h .= $this->getAncillaryFields($form, $eAccount, $eFinancialYear);
		}

		$h .= $form->dynamicGroups($eAccount, ['thirdParty*', 'vatClass', 'vatRate']);

		$h .= $form->group(
			content: $form->submit(s("Créer le numéro de compte"))
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-account-create',
			title: s("Ajouter un numéro de compte personnalisé"),
			body: $h
		);

	}

	public function update(\structure\Structure $eStructure, Account $eAccount): \Panel {

		$form = new \util\FormUi();

		$h = '';

		if($eAccount['incomeCategoryChanged']) {
			$h .= new AncillaryUi()->getMoveNotice($eAccount, $eAccount['movable']);
		}

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/account/:doUpdate'), ['id' => 'account-account-update', 'autocomplete' => 'off']);

		$h .= $form->asteriskInfo();
		$h .= $form->hidden('id', $eAccount['id']);

		$h .= $form->dynamicGroups($eAccount, ['financialYear*', 'class*', 'description*'], [
			'financialYear*' => function(\PropertyDescriber $d) use($eStructure) {

				$values = $eStructure['cFinancialYear']->makeArray(fn($e) => ['label' => s("Exercice {value}", \financialYear\FinancialYearUi::getYear($e)), 'value' => $e['id']]);
				$d->values = $values;
				$d->attributes = ['class' => 'disabled', 'disabled' => 'disabled'];

			},
			'class*' => function(\PropertyDescriber $d) {

				$d->attributes = ['class' => 'disabled', 'disabled' => 'disabled'];

			},
			'description*' => function(\PropertyDescriber $d) use($eAccount) {

				if($eAccount->acceptUpdateDescription() === FALSE) {
					$d->attributes = ['class' => 'disabled', 'disabled' => 'disabled'];
				}
			},
		]);

		if(Account::isAncillaryWritable() and $eAccount->isIncomeClass()) {
			$h .= $this->getAncillaryFields($form, $eAccount, $eAccount['financialYear']);
		}

		if(Account::isAncillaryWritable() and $eAccount->isSharedClass()) {
			$h .= $this->getSharedFields($form, $eAccount);
		}

		$properties = ['journalCode', 'thirdParty', 'vatClass', 'vatRate'];
		if($eAccount->acceptUpdateStatus()) {
			$properties[] = 'status';
		}

		$h .= $form->dynamicGroups($eAccount, $properties, [
			'journalCode' => function(\PropertyDescriber $d) use($eAccount) {

				if($eAccount->acceptUpdateJournalCode() === FALSE) {

					$d->attributes = ['class' => 'disabled', 'disabled' => 'disabled'];
				}
			},
			'vatClass' => function(\PropertyDescriber $d) use($eAccount) {

				if($eAccount->acceptUpdateVatClass() === FALSE) {
					$d->attributes = ['class' => 'disabled', 'disabled' => 'disabled'];
				}

			},
			'vatRate' => function(\PropertyDescriber $d) use($eAccount) {

				if($eAccount->acceptUpdateVatRate() === FALSE) {
					$d->attributes = ['class' => 'disabled', 'disabled' => 'disabled'];
				}

			},
			'thirdParty' => function(\PropertyDescriber $d) use($eAccount) {

				$d->after = \util\FormUi::info(s("La modification du tiers <b>n'est pas</b> répercutée sur les écritures comptables déjà créées avec numéro de compte. Modifiez les écritures comptables manuellement."));

			},
			'status' => function(\PropertyDescriber $d) use($eAccount) {

				if($eAccount['status'] === Account::ACTIVE and $eAccount->acceptDisable() === FALSE) {
					$d->attributes['class'] = 'disabled';
					$d->after = \util\FormUi::info(\Asset::icon('exclamation-triangle').' '.s("Ce numéro ne peut plus être désactivé car il est déjà employé par une écriture, une trame de saisie, un produit, une vente, un client, une cagnotte, une caisse, un emprunt, une immobilisation ou un inventaire."));
				}

			},
		]);

		$submit = $form->submit(s("Modifier le numéro de compte"));

		$delete = '';
		if($eAccount->acceptDelete()) {
			$delete = $form->button(s("Supprimer ce numéro de compte"), [
				'class' => 'btn btn-outline-primary',
				'data-ajax' => \structure\StructureUi::urlConnected('/account/:doDelete', $eStructure),
				'data-confirm' => s("Confirmez-vous cette suppression définitive ?"),
				'post-id' => $eAccount['id']
			]);
		}

		$h .= $form->group(
			content: \main\DesignUi::getActionBar($submit, $delete)
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-account-create',
			title: s("Modifier un numéro de compte"),
			body: $h
		);

	}

	private function getAncillaryFields(\util\FormUi $form, Account $eAccount, \financialYear\FinancialYear $eFinancialYear): string {

		$main = self::getMainActivity($eFinancialYear);

		$reason = NULL;
		$action = NULL;

		if($eAccount->exists()) {

			if($eAccount['custom'] === FALSE) {
				// Un compte de la liste peut porter une part, que le panneau demande dessous : il ne reste donc pas
				// forcément dans l'activité agricole
				$reason = $eAccount->isSharedClass() ?
					s("Le {class} est un numéro proposé par Ouvretaferme. Pour activer l'activité annexe sur un compte entier, créez un sous-compte, par exemple le {class}1.", ['class' => encode($eAccount['class'])]) :
					s("Le {class} est un numéro proposé par Ouvretaferme, il reste dans l'{main}. Créez un sous-compte, par exemple le {class}1, pour votre activité annexe.", ['class' => encode($eAccount['class']), 'main' => $main]);
				$action = '<a href="'.\structure\StructureUi::urlConnected('/account/:create').'&class='.urlencode($eAccount['class']).'&financialYear='.$eFinancialYear['id'].'">'.s("Créer un sous-compte du {value}", encode($eAccount['class'])).'</a>';
			} else if($eAccount['nOperationClosed'] > 0) {
				$reason = p("{value} écriture de l'exercice {year}, qui est clos, est passée sur ce compte.", "{value} écritures de l'exercice {year}, qui est clos, sont passées sur ce compte.", $eAccount['nOperationClosed'], ['year' => \financialYear\FinancialYearUi::getYear($eAccount['eFinancialYearClosed'])]);
				$parentClass = $eAccount['eAccountParent']->notEmpty() ? $eAccount['eAccountParent']['class'] : $eAccount['class'];
				$action = '<a href="'.\structure\StructureUi::urlConnected('/account/:create').'&class='.urlencode($parentClass).'&financialYear='.$eFinancialYear['id'].'">'.s("Créer un autre sous-compte").'</a>';
			} else if($eFinancialYear->acceptAdd() === FALSE) {
				$reason = s("L'exercice {value} est clos.", \financialYear\FinancialYearUi::getYear($eFinancialYear));
			}

		}

		$isLocked = ($reason !== NULL);
		$closedValue = $eAccount->isAncillary() ? 0 : 1;

		$labels = [1 => s("oui"), 0 => s("non")];

		if($isLocked) {
			$labels[$closedValue] = \util\FormUi::radioOption($labels[$closedValue], $reason);
		}

		$field = $form->yesNo('ancillary', $eAccount->isAncillary() ? 1 : 0, [
			'yes' => $labels[1],
			'no' => $labels[0],
			'callbackRadioAttributes' => fn($option) => ($isLocked and $option['value'] === $closedValue) ? ['disabled' => 'disabled'] : [],
		]);

		if($action !== NULL) {
			$field .= \util\FormUi::getFieldAction($action);
		}

		if($eAccount->exists() and $eAccount['movable'] !== NULL and $eAccount['incomeCategoryChanged'] === FALSE) {
			$field .= \util\FormUi::getFieldAction('<a href="'.\structure\StructureUi::urlConnected('/account/ancillary:move').'&id='.$eAccount['id'].'">'.new AncillaryUi()->getMoveTitle($eAccount, $eAccount['movable']).'</a>');
		}

		$isHidden = ($eAccount->exists() === FALSE and ($eAccount['class'] === NULL or $eAccount->isIncomeClass() === FALSE));

		$h = '<div class="field-toggle-wrapper">';

			$h .= $form->group(
				s("Activité annexe").AncillaryUi::getBetaStamp().\util\FormUi::info(s("Une activité commerciale ou non commerciale exercée à côté de l'{value}, dont les recettes se suivent sur leurs propres numéros de compte", $main)),
				$field,
				['data-wrapper' => 'ancillary', 'class' => $isHidden ? 'hide' : '']
			);

			$h .= $form->dynamicGroup($eAccount, 'incomeCategory*', function(\PropertyDescriber $d) use($isLocked, $isHidden) {

				$d->group = ['class' => 'field-toggle'.($isHidden ? ' hide' : '')];

				if($isLocked) {
					$d->attributes['callbackRadioAttributes'] = fn() => ['disabled' => 'disabled'];
				}

			});

		$h .= '</div>';

		return $h;

	}

	/**
	 * La part d'une charge partagée, sous le champ du bout 1 qui la masque quand le compte est rangé en entier
	 * (scène e2 de la planche). Sur un exercice clos, la part se lit en texte, comme toute valeur figée.
	 */
	private function getSharedFields(\util\FormUi $form, Account $eAccount): string {

		if($eAccount->acceptUpdateSharedIncomeCategory() === FALSE) {

			if($eAccount->isShared() === FALSE) {
				return '';
			}

			return $form->group(
				s("Charge partagée avec l'activité annexe").AncillaryUi::getBetaStamp(),
				'<div>'.$this->getSharedLabel($eAccount).'</div>'.\util\FormUi::info(s("L'exercice {value} est clos.", \financialYear\FinancialYearUi::getYear($eAccount['financialYear']))),
				['data-wrapper' => 'sharedIncomeCategory']
			);

		}

		$h = $form->dynamicGroup($eAccount, 'sharedIncomeCategory');
		$h .= $form->dynamicGroup($eAccount, 'sharedPartPercent*');

		return $h;

	}

	private function getShared(Account $eAccount): string {

		return '<span class="badge badge-outline">'.$this->getSharedLabel($eAccount).'</span>';

	}

	private function getSharedLabel(Account $eAccount): string {

		return s("{category} à {value} %", [
			'category' => self::getIncomeCategoriesShort()[$eAccount['sharedIncomeCategory']],
			'value' => \util\TextUi::number($eAccount['sharedPartPercent'], NULL),
		]);

	}

	/** La règle du § 440 de BOI-BA-CHAMP-10-40, sous la part d'un compte comme sous celle d'une immobilisation. */
	public static function getPartRule(): string {

		return s("Se calcule au temps d'utilisation, ou à la surface pour un bâtiment utilisé en même temps par les deux activités. Un usage ponctuel reste agricole.");

	}

	public static function getMainActivity(\financialYear\FinancialYear $eFinancialYear): string {

		return $eFinancialYear->isAgriculturalPlan() ? s("activité agricole") : s("activité principale");

	}

	public static function getIncomeCategoriesShort(): array {

		return [
			Account::COMMERCIAL_SALES => s("Commerce"),
			Account::COMMERCIAL_FURNISHED => s("Meublé non classé"),
			Account::COMMERCIAL_FURNISHED_CLASSIFIED => s("Meublé classé, chambres d'hôtes"),
			Account::COMMERCIAL_SERVICES => s("Services"),
			Account::NON_COMMERCIAL => s("Non commerciale"),
		];

	}

	private static function getIncomeCategories(): array {

		return [
			Account::COMMERCIAL_SALES => s("Commerciale, ventes"),
			Account::COMMERCIAL_FURNISHED => s("Commerciale, meublé de tourisme non classé"),
			Account::COMMERCIAL_FURNISHED_CLASSIFIED => s("Commerciale, meublé classé, chambres d'hôtes"),
			Account::COMMERCIAL_SERVICES => s("Commerciale, services"),
			Account::NON_COMMERCIAL => s("Non commerciale"),
		];

	}

	public static function getSummaryBalanceCategories(): array {
		return [
			['min' => 10, 'max' => 12, 'name' => s("Capital, report, résultat")],
			['min' => 13, 'max' => 13, 'name' => s("Subventions d'investissement")],
			['min' => 14, 'max' => 15, 'name' => s("Provisions")],
			['min' => 16, 'max' => 16, 'name' => s("Emprunts")],
			['min' => 17, 'max' => 18, 'name' => s("Dettes rattachées, comptes de liaisons")],
			['min' => 20, 'max' => 20, 'name' => s("Immobilisations incorporelles")],
			['min' => 21, 'max' => 24, 'name' => s("Immobilisations corporelles et en cours")],
			['min' => 25, 'max' => 27, 'name' => s("Participations et autres immo. financières")],
			['min' => 28, 'max' => 28, 'name' => s("Amortissments")],
			['min' => 29, 'max' => 29, 'name' => s("Provisions pour dépréciations")],
			['min' => 30, 'max' => 30, 'name' => s("Approvisionnements et marchandises")],
			['min' => 31, 'max' => 32, 'name' => s("Animaux")],
			['min' => 33, 'max' => 34, 'name' => s("Végétaux en terre")],
			['min' => 35, 'max' => 36, 'name' => s("En cours de production")],
			['min' => 37, 'max' => 37, 'name' => s("Produits")],
			['min' => 38, 'max' => 38, 'name' => s("Inventaire permanent")],
			['min' => 40, 'max' => 40, 'name' => s("Fournisseurs")],
			['min' => 41, 'max' => 41, 'name' => s("Clients")],
			['min' => 42, 'max' => 42, 'name' => s("Personnels")],
			['min' => 43, 'max' => 43, 'name' => s("MSA et autres organismes sociaux")],
			['min' => 44, 'max' => 44, 'name' => s("État et autres collectivités publiques")],
			['min' => 45, 'max' => 45, 'name' => s("Groupe, communautés d'exploitation")],
			['min' => 46, 'max' => 46, 'name' => s("Débiteurs et créditeurs divers")],
			['min' => 47, 'max' => 47, 'name' => s("Comptes transitoires")],
			['min' => 48, 'max' => 48, 'name' => s("Comptes de régularisation")],
			['min' => 49, 'max' => 49, 'name' => s("Provisions pour dépréciation")],
			['min' => 50, 'max' => 50, 'name' => s("Valeurs mobilières de placement")],
			['min' => 51, 'max' => 51, 'name' => s("Banques")],
			['min' => 52, 'max' => 52, 'name' => s("Instruments de trésorerie")],
			['min' => 53, 'max' => 53, 'name' => s("Caisse")],
			['min' => 54, 'max' => 54, 'name' => s("Règles d'avance")],
			['min' => 58, 'max' => 58, 'name' => s("Virements internes")],
			['min' => 59, 'max' => 59, 'name' => s("Provisions pour dépréciation")],
			['min' => 603, 'max' => 603, 'name' => s("Variation des stocks")],
			['min' => 60, 'max' => 60, 'name' => s("Achats")],
			['min' => 61, 'max' => 62, 'name' => s("Charges externes")],
			['min' => 63, 'max' => 63, 'name' => s("Impôts et taxes")],
			['min' => 64, 'max' => 64, 'name' => s("Charges de personnels")],
			['min' => 65, 'max' => 65, 'name' => s("Autres charges de gestion")],
			['min' => 66, 'max' => 66, 'name' => s("Charges financières")],
			['min' => 67, 'max' => 67, 'name' => s("Charges exceptionnelles")],
			['min' => 68, 'max' => 68, 'name' => s("Dotations aux amortissements")],
			['min' => 69, 'max' => 69, 'name' => s("IS et participation des salariés")],
			['min' => 70, 'max' => 70, 'name' => s("Ventes")],
			['min' => 71, 'max' => 72, 'name' => s("Variation inventaire")],
			['min' => 73, 'max' => 73, 'name' => s("Production immobilisée")],
			['min' => 74, 'max' => 74, 'name' => s("Produits nets partiels")],
			['min' => 75, 'max' => 75, 'name' => s("Indemnités et subventions")],
			['min' => 76, 'max' => 76, 'name' => s("Produits financiers")],
			['min' => 77, 'max' => 77, 'name' => s("Produits exceptionnels")],
			['min' => 78, 'max' => 78, 'name' => s("Reprises sur amortissements")],
			['min' => 79, 'max' => 79, 'name' => s("Transferts de charges")],
		];
	}

	public static function getLabelByAccount(int $account): string {

		switch($account) {
			case 109:
				return s("Apporteurs, capital souscrit non appelé");
			case 201:
				return s("Frais d'établissement");
			case 205:
				return s("Cessions et droits");
			case 206:
				return s("Droit au bail");
			case 207:
				return s("Fonds commercial");
			case 208:
				return s("Autres immo incorporelles");
			case 237:
				return s("Avances et acomptes versés");
			case 211:
				return s("Terrains");
			case 212:
				return s("Agencements aménagements terrains");
			case 213:
				return s("Constructions");
			case 214:
				return s("Constructions sur sol d'autrui");
			case 215:
				return s("Installations techniques, matériel et outillage");
			case 218:
				return s("Autres");
			case 231:
				return s("Immobilisations corporelles en cours");
			case 238: // PAS SURE
				return s("Avances et acomptes");
			case 241:
				return s("Animaux reproducteurs (adultes)");
			case 242:
				return s("Animaux reproducteurs (jeunes de renouvel.)");
			case 243:
				return s("Animaux de service");
			case 246:
				return s("Plantations pérennes");
			case 31:
				return s("Animaux cycle long");
			case 341:
				return s("Avances aux cultures");
			case 332:
				return s("Pépinières (cycle long)");
			case 338:
				return s("Autres végétaux en terre (cycle long)");
			case 32:
				return s("Animaux cycle court");
			case 348:
				return s("Pépinières (cycle court)");
			case 30:
				return s("Stocks");
			case 371:
				return s("Stocks produits intermédiaires végétaux");
			case 374:
				return s("Stocks produits finis végétaux");
			case 375:
				return s("Stocks produits animaux");
			case 376:
				return s("Stocks produits finis transformés");
			case 411:
				return s("Créances (clients)");
			case 46:
				return s("Débiteurs créditeurs divers");
			case 445:
				return s("État (TVA et taxes assimilées)");
			case 455:
				return s("Associés - compte courant");
			case 50:
				return s("Placement");
			case 512:
				return s("Banque");
			case 53:
			case 531:
				return s("Caisse");
			case 486:
				return s("Charges constatées d'avance");
			case 1015:
				return s("Capital social");
			case 108:
				return s("Compte de l'exploitant");
			case 106:
				return s("Réserves");
			case 120:
				return s("Résultat d'exercice (bénéfice)");
			case 129:
				return s("Résultat d'exercice (perte)");
			case 131:
				return s("Subvention d'investissement");
			case 138:
				return s("Autres types de subventions");
			case 139:
				return s("Amortissement de subventions d'investissements et autres");
			case 145:
				return s("Amortissements dérogatoires");
			case 15:
				return s("Provisions");
			case 164:
				return s("Emprunts");
			case 419:
				return s("Acomptes perçus");
			case 401:
				return s("Dettes (fournisseurs)");
			case 408:
				return s("Fournisseurs");
			case 421:
				return s("Personnel (rémunérations dues)");
			case 487:
				return s("Produit constaté d'avance");

		}

		return '';
	}


	/**
	 * Le libellé seul d'une propriété. p() prépare aussi son champ de formulaire, jusqu'à l'URL
	 * d'autocomplétion du compte de TVA : une phrase qui nomme la propriété n'a pas à en passer par là.
	 */
	public static function getPropertyLabel(string $property): string {
		return (string)Account::model()->describer($property, self::getPropertyLabels());
	}

	private static function getPropertyLabels(): array {

		return [
			'class' => s("Numéro de compte"),
			'journalCode' => s("Code journal"),
			'description' => s("Libellé"),
			'custom' => s("Personnalisé"),
			'vatClass' => s("Compte de TVA"),
			'vatRate' => s("Taux de TVA"),
			'thirdParty' => s("Tiers"),
			'financialYear' => s("Exercice comptable"),
			'status' => s("Activé"),
			'incomeCategory' => s("Catégorie de revenu"),
			'sharedIncomeCategory' => s("Charge partagée avec l'activité annexe"),
			'sharedPartPercent' => s("Part de l'activité annexe"),
		];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Account::model()->describer($property, self::getPropertyLabels());

		switch($property) {

			case 'description':
				$d->quickTitle = s("Libellé du compte");
				$d->quickTitleIsLabel = TRUE;
				break;

			case 'vatClass':
				$d->autocompleteDefault = function(Account $e) use($property) {
					if($e->exists() and $e['vatClass'] !== NULL) {
						return $e['vatAccount?']()->fetch();
					}
					return NULL;
				};
				$d->wrapper = 'vatClass';
				$d->autocompleteBody = ['classPrefix' => AccountSetting::VAT_CLASS];
				new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));
				break;

			case 'journalCode':
				$d->values = fn(Account $e) => $e['cJournalCode'] ?? $e->expects(['cJournalCode']);
				// La feuille s'ouvre depuis une ligne du plan comptable, qu'elle couvre : sa tête dit de quel compte il s'agit
				$d->quickTitle = fn(Account $e) => s("{class} - {description}", ['class' => $e['class'], 'description' => $e['description']]);
				break;

			case 'vatRate':
				$d->field = 'select';
				$d->values = function(Account $e) {
					$filteredValues = array_filter(array_values(\product\ProductSetting::getVatRates($e['eStructure'])), fn($value) => $value !== NULL);
					return array_map(fn($val) => s("{value} %", $val), $filteredValues);
				};
				$d->default = function(Account $e) {

					if($e->exists() === FALSE or $e['vatRate'] === NULL) {
						return NULL;
					}

					return array_find_key((\product\ProductSetting::getVatRates($e['eStructure'])), function($vat) use($e) {
						return (float)$vat === (float)$e['vatRate'];
					});
				};
				// Comme le journal : la tête de la feuille dit de quel compte il s'agit
				$d->quickTitle = fn(Account $e) => s("{class} - {description}", ['class' => $e['class'], 'description' => $e['description']]);
				$d->after = function(\util\FormUi $form, Account $e) {

					if($e->exists() === FALSE or $e->acceptUpdateVatRate()) {
						return \util\FormUi::info((s("Taux de TVA en vigueur dans le pays configuré pour votre structure"))).'<p>'.\Asset::icon('info-circle').' '.s("Attention, la modification du taux de TVA pour ce numéro de compte n'est pas rétroactive et n'aura aucune incidence sur les écritures comptables précédemment créées.").'</p>';
					}

					return NULL;

				};
				break;

			case 'class':
				$d->attributes['minlength'] = 3;
				$d->attributes['maxlength'] = 8 ;
				$d->after = fn(\util\FormUi $form, Account $e) => $e->exists() ? \util\FormUi::info(s("Le numéro d'un compte ne se modifie pas. Pour en changer, créez un nouveau compte et utilisez-le à la place de celui-ci.")) : NULL;
				$d->attributes['oninput'] = 'Account.checkForThirdParty("'.AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'");';
				break;

			case 'thirdParty':
				$d->autocompleteBody = function(\util\FormUi $form, Account $e) {
					return [
					];
				};
				new \thirdParty\ThirdPartyUi()->query($d, GET('structure', 'structure\Structure'));
				break;

			case 'incomeCategory':
				$d->field = 'radio';
				$d->values = self::getIncomeCategories();
				$d->label = fn(Account $e) => $e->isQuick() ? s("Activité annexe").AncillaryUi::getBetaStamp() : s("Catégorie de revenu");
				$d->required = fn(Account $e) => $e->isQuick() === FALSE;
				$d->placeholder = fn(Account $e) => $e->isQuick() ? s("Non, {value}", self::getMainActivity($e['financialYear'])) : NULL;
				break;

			// Les catégories proposées sont préparées par la page (`sharedCategories`), celle déjà en place comprise
			// quand plus aucun compte n'y est rangé
			case 'sharedIncomeCategory':
				$d->label .= AncillaryUi::getBetaStamp();
				$d->field = 'radio';
				$d->values = function(Account $e) {
					$values = [];
					foreach($e['sharedCategories'] as $category => $isUndeclared) {
						$values[$category] = self::getIncomeCategories()[$category].($isUndeclared ? ' <small class="color-muted">'.s("plus déclarée").'</small>' : '');
					}
					return $values;
				};
				$d->placeholder = fn(Account $e) => s("Non, {value}", self::getMainActivity($e['financialYear']));
				$d->labelAfter = \util\FormUi::info(s("Un local ou un matériel utilisé par les deux activités"));
				break;

			case 'sharedPartPercent':
				[$min, $max] = Account::model()->getPropertyRange('sharedPartPercent');
				$d->attributes += ['min' => $min, 'max' => $max, 'step' => 0.01];
				$d->unit = s("%");
				$d->after = function(\util\FormUi $form, Account $e) {

					$rule = self::getPartRule();

					if($e->isInsuranceClass()) {
						$rule .= ' '.s("Seulement pour l'assurance d'un bien utilisé par les deux activités. Une assurance de toute l'exploitation, comme la responsabilité civile, reste agricole.");
					}

					return \util\FormUi::info($rule);

				};
				break;

			case 'status':
				$d->values = [
					true => s("Oui"),
					false => s("Non"),
				];
				$d->field = 'switch';
				$d->attributes = [
					'valueOn' => Account::ACTIVE,
					'valueOff' => Account::INACTIVE,
					'labelOn' => $d->values[TRUE],
					'labelOff' => $d->values[FALSE],
				];
				break;
		}
		return $d;

	}

}

?>
