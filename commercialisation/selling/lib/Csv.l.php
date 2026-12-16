<?php
namespace selling;

class CsvLib {

	const IMPORT_CUSTOMER_COLUMNS = [
		'type',
		'private_first_name',
		'private_last_name',
		'pro_commercial_name',
		'pro_legal_name',
		'email',
		'invite',
		'phone',
		'groups',
		'pro_contact_name',
		'pro_siret',
		'pro_vat_number',
		'delivery_street_1',
		'delivery_street_2',
		'delivery_postcode',
		'delivery_city',
		'delivery_country',
		'invoice_street_1',
		'invoice_street_2',
		'invoice_postcode',
		'invoice_city',
		'invoice_country',
	];

	/**
	 * Ce que la documentation et l'exemple CSV présentent à une AMAP, et rien de plus : l'import, lui,
	 * accepte de tout le monde les colonnes de `IMPORT_CUSTOMER_COLUMNS` et n'en refuse aucune ici.
	 */
	const IMPORT_CUSTOMER_COLUMNS_AMAP = [
		'private_first_name',
		'private_last_name',
		'email',
		'invite',
		'phone',
	];

	public static function getExportItemsBySales(\Collection $cSale, bool $hasVat, bool $hasStructure = FALSE): array {

		$export = [];

		foreach($cSale as $eSale) {

			if($eSale['ccItem']->empty()) {
				continue;
			}

			foreach($eSale['ccItem'][''] as $eItem) {

				$data = [
					$eSale['document']
				];

				if($hasStructure) {
					$data[] = $eSale['structure']['name'];
				}

				$data = array_merge($data, [
					($hasStructure and $eSale['customer']['user']->notEmpty()) ? $eSale['customer']['user']->getName() : $eSale['customer']->getName(),
					\util\DateUi::numeric($eItem['deliveredAt']),
					$eSale['shopPoint']->empty() ? '' : $eSale['shopPoint']['name'],
					$eItem['name'],
					$eItem['product']->empty() ? '' : $eItem['product']['reference'],
					\util\TextUi::csvNumber($eItem['number'] * ($eItem['packaging'] ?? 1), 4),
					\product\UnitUi::getSingular($eItem['unit'], noWrap: FALSE),
					($eItem['price'] === NULL) ? NULL : match($eItem['type']) {
						Item::PRO => \util\TextUi::csvNumber($eItem['price'], 2),
						Item::PRIVATE => \util\TextUi::csvNumber(\util\AmountUi::fromIncluding($eItem['price'], $eItem['vatRate'])),
					},
				]);

				if($hasVat) {
					$data[] = \util\TextUi::csvNumber($eItem['vatRate']);
					$data[] = ($eItem['price'] === NULL) ? NULL : match($eItem['type']) {
						Item::PRO => \util\TextUi::csvNumber(\util\AmountUi::fromExcluding($eItem['price'], $eItem['vatRate']), 2),
						Item::PRIVATE => \util\TextUi::csvNumber($eItem['price']),
					};
				}

				$export[] = $data;

			}

		}

		return $export;

	}

	/**
	 * `$aliases` renomme les en-têtes, libellé => code : l'export des adhérents d'une AMAP écrit des
	 * libellés, et son fichier se réimporte tel quel dans une autre AMAP. Seule une AMAP les lit, pour
	 * qu'un fichier client d'une structure productrice ne soit pas reconnu sur un « Nom » qu'elle
	 * n'attend pas.
	 */
	public static function uploadCustomers(\structure\Structure $eStructure, array $aliases = []): bool {

		return \main\CsvLib::upload('import-customers-'.$eStructure['id'], function($csv) use($eStructure, $aliases) {

			if($eStructure->isAmap()) {
				$csv[0] = array_map(fn(string $column) => $aliases[$column] ?? $column, $csv[0]);
			}

			// Le tableur d'un bureau d'AMAP n'a pas de colonne type (`getCustomers()` en fait des particuliers) :
			// il se reconnaît alors au nom de famille.
			if(
				count(array_intersect($csv[0], ['type'])) === 1 or
				($eStructure->isAmap() and in_array('private_last_name', $csv[0]))
			) {
				$csv = self::convertCustomers($csv);
				if($csv === NULL) {
					return NULL;
				}
			} else {
				\Fail::log('main\csvSource');
				return NULL;
			}

			return $csv;

		});

	}

	public static function convertCustomers(array $customers): ?array {

		$import = [];

		$head = array_shift($customers);

		foreach($customers as $customer) {

			if(count($customer) < count($head)) {
				$customer = array_merge($customer, array_fill(0, count($head) - count($customer), ''));
			} else if(count($head) < count($customer)) {
				$customer = array_slice($customer, 0, count($head));
			}

			$line = array_combine($head, $customer) + array_fill_keys(self::IMPORT_CUSTOMER_COLUMNS, '');

			$values = [];

			foreach(self::IMPORT_CUSTOMER_COLUMNS as $column) {
				$values[$column] = $line[$column] ?: NULL;
			}

			$values['invite'] = ($line['invite'] === 'yes');
			$values['groups'] = trim($line['groups']) ? preg_split('/\s*,\s*/', trim($line['groups'])) : [];

			$import[] = $values;

		}

		return $import;

	}

	public static function resetCustomers(\structure\Structure $eStructure): bool {

		return \Cache::redis()->delete('import-customers-'.$eStructure['id']);

	}

	public static function importCustomers(\structure\Structure $eStructure, array $customers): bool {

		$fw = new \FailWatch();

		$cCustomer = new \Collection();

		foreach($customers as $customer) {

			if($customer['eCustomer']->empty()) {
				continue;
			}

			$eCustomer = $customer['eCustomer']->merge([
				'invite' => $customer['invite']
			]);

			$cCustomer[] = $eCustomer;

		}

		if(self::resetCustomers($eStructure)) {

			if($cCustomer->empty()) {
				return TRUE;
			}

			Customer::model()->beginTransaction();

			foreach($cCustomer as $eCustomer) {

				CustomerLib::create($eCustomer);

				if($eCustomer['invite']) {

					\structure\InviteLib::create(new \structure\Invite([
						'structure' => $eStructure,
						'type' => \structure\Invite::CUSTOMER,
						'email' => $eCustomer['email'],
						'eCustomer' => $eCustomer
					]));

				}

			}

			if($fw->ko()) {
				Customer::model()->rollBack();
				return FALSE;
			}

			Customer::model()->commit();

		}

		return TRUE;

	}

	public static function getCustomers(\structure\Structure $eStructure): ?array {

		$import = \Cache::redis()->get('import-customers-'.$eStructure['id']);

		if($import === FALSE) {
			return NULL;
		}

		$countries = [];
		foreach(\user\CountryLib::getAll() as $eCountry) {
			$countries[mb_strtolower($eCountry['name'])] = $eCountry;
		}

		// Une AMAP n'a pas de groupes de clients : la colonne du fichier qu'un producteur exporte y est ignorée.
		$groups = [];
		$groupsIgnored = FALSE;

		if($eStructure->isAmap() === FALSE) {
			foreach(CustomerGroupLib::getByStructure($eStructure) as $eCustomerGroup) {
				$groups[mb_strtolower($eCustomerGroup['name'])] = $eCustomerGroup;
			}
		}

		// Sans adresse e-mail, un adhérent déjà là, ou une ligne retenue plus haut dans le tableur, se reconnaît
		// à son prénom et à son nom, comme dans « Ajouter depuis mes clients » : sans cela, réimporter le même
		// fichier créerait une seconde fois chaque ligne sans adresse.
		$names = [];

		if($eStructure->isAmap()) {

			foreach(\amap\CustomerLinkLib::getMembers($eStructure) as $eCustomerMember) {

				$name = \amap\CustomerLinkLib::getNameKey($eCustomerMember);

				if($name !== '') {
					$names[$name] = TRUE;
				}

			}

		}

		$errorsCount = 0;
		$errorsGlobal = [
			'countries' => [],
			'groups' => [],
		];
		$infoGlobal = [
			'emails' => [],
			'pros' => [],
			'names' => [],
		];
		// Les comptes de l'aperçu sont ceux de ce qu'`importCustomers()` écrit, qui saute la ligne écartée
		// (adresse déjà connue, et dans une AMAP professionnel ou nom d'un adhérent) : elle n'est ni un
		// client créé ni une invitation envoyée.
		$customersCount = 0;
		$withoutEmail = 0;
		$invites = 0;
		$emails = [];

		foreach($import as $key => $customer) {

			// Un adhérent est un particulier, comme à l'ajout un par un (`amap/page/customer.p.php`).
			if($eStructure->isAmap()) {
				$customer['type'] ??= CustomerUi::getCategories()[Customer::PRIVATE];
				$import[$key]['type'] = $customer['type'];
			}

			$eCustomer = new Customer([
				'structure' => $eStructure,
				'user' => new \user\User(),
				'type' => NULL,
				'destination' => Customer::INDIVIDUAL,
				'deliveryCountry' => new \user\Country(),
				'invoiceCountry' => new \user\Country()
			]);

			$errors = [];
			$warnings = [];
			$ignore = FALSE;

			if($customer['type'] === NULL) {
				$errors[] = 'typeMissing';
			} else if($customer['type'] === CustomerUi::getCategories()[Customer::PRIVATE]) {
				$eCustomer['type'] = Customer::PRIVATE;
			} else if($customer['type'] === CustomerUi::getCategories()[Customer::PRO]) {
				$eCustomer['type'] = Customer::PRO;
			} else {
				$errors[] = 'typeInvalid';
				$errorsGlobal['types'][] = $customer['type'];
			}

			// L'aperçu décide sur la constante : `type` reste le libellé écrit dans le fichier, qu'il reproduit tel quel, même non reconnu.
			$import[$key]['customerType'] = $eCustomer['type'];

			// Un adhérent est un particulier : la ligne d'un professionnel, que porte le fichier exporté par un
			// producteur, est écartée comme celle d'une adresse déjà connue, sans que ses colonnes soient vérifiées.
			if($eStructure->isAmap() and $eCustomer['type'] === Customer::PRO) {

				if($customer['pro_commercial_name'] !== NULL) {
					$infoGlobal['pros'][] = $customer['pro_commercial_name'];
				}

				$import[$key]['cCustomerGroup'] = new \Collection();
				$import[$key]['eCustomer'] = new Customer();
				$import[$key]['errors'] = [];
				$import[$key]['warnings'] = ['proExcluded'];
				$import[$key]['ignore'] = FALSE;

				continue;

			}

			switch($eCustomer['type']) {

				case Customer::PRIVATE :

					// Une ligne sans nom ni prénom est refusée par `build()`, dont le message dit déjà le geste : le
					// motif de l'import ne s'ajoute que là où `build()` accepte la ligne, sur un prénom seul.
					if($customer['private_last_name'] === NULL and $customer['private_first_name'] !== NULL) {
						$errors[] = 'lastNameMissing';
					}

					if($customer['pro_commercial_name'] !== NULL) {
						$errors[] = 'commercialNameIncompatible';
					}

					if($customer['pro_legal_name'] !== NULL) {
						$errors[] = 'legalNameIncompatible';
					}

					break;

				case Customer::PRO :

					if($customer['private_last_name'] !== NULL) {
						$errors[] = 'lastNameIncompatible';
					}

					if($customer['private_first_name'] !== NULL) {
						$errors[] = 'firstNameIncompatible';
					}

					// Le nom commercial manquant n'a pas de motif d'import : `build()` le refuse déjà (`commercialName.empty`).

					break;

			}

			if($customer['delivery_country'] !== NULL) {

				$lowerCountry = mb_strtolower($customer['delivery_country']);
				if(isset($countries[$lowerCountry])) {
					$eCustomer['deliveryCountry'] = $countries[$lowerCountry];
				} else {
					$errors[] = 'deliveryCountryError';
					$errorsGlobal['countries'][] = $customer['delivery_country'];
				}

			}

			if($customer['invoice_country'] !== NULL) {

				$lowerCountry = mb_strtolower($customer['invoice_country']);
				if(isset($countries[$lowerCountry])) {
					$eCustomer['invoiceCountry'] = $countries[$lowerCountry];
				} else {
					$errors[] = 'invoiceCountryError';
					$errorsGlobal['countries'][] = $customer['invoice_country'];
				}

			}


			$import[$key]['cCustomerGroup'] = new \Collection();
			$eCustomer['groups'] = [];

			if($customer['groups'] and $eStructure->isAmap()) {
				$groupsIgnored = TRUE;
			} else if($customer['groups']) {

				foreach($customer['groups'] as $group) {

					$lowerGroup = mb_strtolower($group);
					
					if(isset($groups[$lowerGroup])) {

						$eCustomerGroup = $groups[$lowerGroup];

						if($eCustomerGroup['type'] === $eCustomer['type']) {
							$import[$key]['cCustomerGroup'][] = $groups[$lowerGroup];
							$eCustomer['groups'][] = $groups[$lowerGroup]['id'];
						} else {
							$errors[] = 'groupConsistencyError';
						}

					} else {
						$errors[] = 'groupError';
						$errorsGlobal['groups'][] = $group;
					}

				}

			}

			// Le pays d'un adhérent est celui de l'AMAP, comme à l'ajout un par un.
			if(
				$eStructure->isAmap() and
				$customer['delivery_country'] === NULL and
				$customer['invoice_country'] === NULL
			) {
				$eCustomer['deliveryCountry'] = $eStructure['legalCountry'];
				$eCustomer['invoiceCountry'] = $eStructure['legalCountry'];
			}

			$hasCountry = ($eCustomer['deliveryCountry']->notEmpty() or $eCustomer['invoiceCountry']->notEmpty());

			// Les deux pays sont obligatoires en base : celui qui manque reprend l'autre
			if($hasCountry) {

				if($eCustomer['deliveryCountry']->empty()) {
					$eCustomer['deliveryCountry'] = $eCustomer['invoiceCountry'];
				} else if($eCustomer['invoiceCountry']->empty()) {
					$eCustomer['invoiceCountry'] = $eCustomer['deliveryCountry'];
				}

			} else {
				$errors[] = 'countryMissing';
			}

			$properties = [
				'email', 'phone',
				'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity',
				'invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity',
				'deliveryAddress', 'invoiceAddress',
			];

			$properties = array_merge($properties, match($eCustomer['type']) {
				Customer::PRIVATE => ['firstName', 'lastName'],
				Customer::PRO => array_merge(
					['commercialName', 'legalName', 'contactName'],
					$hasCountry ? ['siret', 'vatNumber'] : []
				),
				default => []
			});

			$emailExisting = (
				$customer['email'] !== NULL and
				(
					in_array(mb_strtolower($customer['email']), $emails) or
					Customer::model()
						->whereStructure($eStructure)
						->whereEmail($customer['email'])
						->exists()
				)
			);

			if($customer['email'] !== NULL) {
				$emails[] = mb_strtolower($customer['email']);
			}

			$name = $eStructure->isAmap() ? \amap\CustomerLinkLib::getNameKeyWithoutEmail(new Customer([
				'firstName' => $customer['private_first_name'],
				'lastName' => $customer['private_last_name'],
				'email' => $customer['email']
			])) : NULL;

			$nameExisting = ($name !== NULL and isset($names[$name]));

			// La ligne d'une adresse déjà connue, en base ou plus haut dans le tableur, n'est pas importée :
			// les étapes `duplicate` et `retired` de l'adresse, qui la refuseraient dans une AMAP, en feraient
			// une erreur qui bloque tout le tableur.
			if($emailExisting) {
				array_delete($properties, 'email');
			}

			$l = new \PropertyList();

			$eCustomer->build($properties, [
				'firstName' => $customer['private_first_name'],
				'lastName' => $customer['private_last_name'],
				'commercialName' => $customer['pro_commercial_name'],
				'legalName' => $customer['pro_legal_name'],
				'contactName' => $customer['pro_contact_name'],
				'phone' => $customer['phone'],
				'email' => $customer['email'],
				'siret' => $customer['pro_siret'],
				'vatNumber' => $customer['pro_vat_number'],
				'deliveryStreet1' => $customer['delivery_street_1'],
				'deliveryStreet2' => $customer['delivery_street_2'],
				'deliveryPostcode' => $customer['delivery_postcode'],
				'deliveryCity' => $customer['delivery_city'],
				'invoiceStreet1' => $customer['invoice_street_1'],
				'invoiceStreet2' => $customer['invoice_street_2'],
				'invoicePostcode' => $customer['invoice_postcode'],
				'invoiceCity' => $customer['invoice_city'],
			], $l);

			$errors = array_merge($errors, $l->getInvalidMessages());

			if($customer['email'] === NULL) {

				if($nameExisting === FALSE) {
					$withoutEmail++;
				}

				if($customer['invite']) {
					$errors[] = 'inviteNoEmail';
				}

			} else if($customer['invite'] and $emailExisting === FALSE) {
				$invites++;
			}

			if($emailExisting) {

				$warnings[] = 'emailExisting';
				$infoGlobal['emails'][] = $customer['email'];

				$import[$key]['eCustomer'] = new Customer();

			} else if($nameExisting) {

				$warnings[] = 'nameExisting';
				$infoGlobal['names'][] = implode(' ', array_filter([$customer['private_first_name'], $customer['private_last_name']]));

				$import[$key]['eCustomer'] = new Customer();

			} else {

				$import[$key]['eCustomer'] = $eCustomer;

				$customersCount++;

				// Une seconde ligne sans adresse au même nom serait le même adhérent une seconde fois.
				if($name !== NULL) {
					$names[$name] = TRUE;
				}

			}


			$errors = array_filter($errors);
			$errors = array_unique($errors);

			$errorsCount += count($errors);

			$import[$key]['errors'] = $errors;
			$import[$key]['warnings'] = $warnings;
			$import[$key]['ignore'] = $ignore;

		}

		$errorsGlobal['countries'] = array_unique($errorsGlobal['countries']);
		$errorsGlobal['groups'] = array_unique($errorsGlobal['groups']);

		return [
			'import' => $import,
			'errorsCount' => $errorsCount,
			'errorsGlobal' => $errorsGlobal,
			'infoGlobal' => $infoGlobal,
			'customersCount' => $customersCount,
			'withoutEmail' => $withoutEmail,
			'invites' => $invites,
			'groupsIgnored' => $groupsIgnored,
		];

	}

	public static function uploadPrices(\structure\Structure $eStructure): bool {

		return \main\CsvLib::upload('import-prices-'.$eStructure['id'], function($csv) {

			if(
				count(array_intersect($csv[0], ['reference', 'type', 'target', 'price'])) === 4
			) {
				$csv = self::convertPrices($csv);
				if($csv === NULL) {
					return NULL;
				}
			} else {
				\Fail::log('main\csvSource');
				return NULL;
			}

			return $csv;

		});

	}

	public static function convertPrices(array $prices): ?array {

		$import = [];

		$head = array_shift($prices);

		foreach($prices as $price) {

			if(count($price) < count($head)) {
				$price = array_merge($price, array_fill(0, count($head) - count($price), ''));
			} else if(count($head) < count($price)) {
				$price = array_slice($price, 0, count($head));
			}

			$line = array_combine($head, $price) + [
				'reference' => '',
				'type' => '',
				'target' => '',
				'price' => '',
				'price_discount' => '',
			];

			$import[] = [
				'reference' => $line['reference'] ?: NULL,
				'type' => $line['type'] ?: NULL,
				'target' => trim($line['target']) ? preg_split('/\s*,\s*/', trim($line['target'])) : [],
				'price' => ($line['price'] !== '') ? \main\CsvLib::formatFloat($line['price'], 4) : NULL,
				'price_discount' => ($line['price_discount'] !== '') ? \main\CsvLib::formatFloat($line['price_discount'], 4) : NULL,
			];

		}

		return $import;

	}

	public static function resetPrices(\structure\Structure $eStructure): bool {

		return \Cache::redis()->delete('import-prices-'.$eStructure['id']);

	}

	public static function importPrices(\structure\Structure $eStructure, array $prices): bool {

		$cGrid = new \Collection();

		if(self::resetPrices($eStructure)) {

			foreach($prices as $price) {

				if($price['price_discount'] !== NULL) {
					$amount = $price['price_discount'];
					$amountInitial = $price['price'];
				} else {
					$amount = $price['price'];
					$amountInitial = NULL;
				}

				$formatted = $price['formatted'];
				$eProduct = $formatted['product'];

				switch($price['type']) {

					case 'product' :

						$property = match($formatted['type']) {
							'private' => 'privatePrice',
							'pro' => 'proPrice'
						};

						$isIncluding = ($formatted['type'] === 'pro' and $eProduct->isProPriceIncluding());

						$eProduct[$property] = self::getAmountExcluding($isIncluding, $eProduct, $amount);
						$eProduct[$property.'Initial'] = self::getAmountExcluding($isIncluding, $eProduct, $amountInitial);
						\product\ProductLib::update($eProduct, [$property, $property.'Initial']);

						break;

					case 'catalog' :

						foreach($formatted['cOffer'] as $eOffer) {

							$eOffer['product'] = $eProduct;
							$eOffer['oldPriceSource'] = $eOffer['priceSource'];
							$eOffer['priceSource'] = \catalog\Offer::OFFER;
							$eOffer['price'] = self::getAmountExcluding($eOffer->isPriceIncluding(), $eProduct, $amount);
							$eOffer['priceInitial'] = self::getAmountExcluding($eOffer->isPriceIncluding(), $eProduct, $amountInitial);

							\catalog\OfferLib::update($eOffer, ['priceSource', 'price', 'priceInitial']);

						}


						break;

					case 'customer' :

						foreach($formatted['cCustomer'] as $eCustomer) {
							$cGrid[] = self::getGrid($eProduct, $eCustomer, new CustomerGroup(), $amount, $amountInitial);
						}

						break;

					case 'group' :

						foreach($formatted['cCustomerGroup'] as $eCustomerGroup) {
							$cGrid[] = self::getGrid($eProduct, new Customer(), $eCustomerGroup, $amount, $amountInitial);
						}

						break;

				}

			}

			if($cGrid->notEmpty()) {
				GridLib::updateGrid($cGrid);
			}

		}

		return TRUE;

	}

	private static function getGrid(\product\Product $eProduct, Customer $eCustomer, CustomerGroup $eCustomerGroup, float $amount, ?float $amountInitial): Grid {

		$eGrid = new Grid([
			'structure' => $eProduct['structure'],
			'product' => $eProduct,
			'customer' => $eCustomer,
			'group' => $eCustomerGroup,
		]);

		$eGrid['price'] = self::getAmountExcluding($eGrid->isPriceIncluding(), $eProduct, $amount);
		$eGrid['priceInitial'] = self::getAmountExcluding($eGrid->isPriceIncluding(), $eProduct, $amountInitial);

		return $eGrid;

	}

	/**
	 * Un prix du fichier, écrit dans la base où la structure saisit le prix de sa cible, rendu hors taxes
	 * comme la base l'enregistre. Il ne se convertit qu'ici, à l'écriture : l'aperçu garde le prix lu.
	 */
	private static function getAmountExcluding(bool $isIncluding, \product\Product $eProduct, ?float $amount): ?float {
		return $isIncluding ? $eProduct->calcPriceExcludingVat($amount) : $amount;
	}

	public static function getPrices(\structure\Structure $eStructure): ?array {

		$import = \Cache::redis()->get('import-prices-'.$eStructure['id']);

		if($import === FALSE) {
			return NULL;
		}

		$cProduct = \product\ProductLib::getWithReferenceByStructure($eStructure);

		$products = [];
		foreach($cProduct as $eProduct) {
			$products[mb_strtolower($eProduct['reference'])] = $eProduct;
		}

		$cCustomerGroup = CustomerGroupLib::getByStructure($eStructure);

		$groups = [];
		foreach($cCustomerGroup as $eCustomerGroup) {
			$groups[mb_strtolower($eCustomerGroup['name'])] = $eCustomerGroup;
		}

		$cCatalog = \catalog\CatalogLib::getByStructure($eStructure);

		$catalogs = [];
		foreach($cCatalog as $eCatalog) {
			$catalogs[mb_strtolower($eCatalog['name'])] = $eCatalog;
		}

		$customers = [];

		$errorsCount = 0;
		$errorsGlobal = [
			'products' => [],
			'catalogs' => [],
			'customers' => [],
			'groups' => [],
		];
		$infoGlobal = [];

		foreach($import as $key => $price) {

			$formatted = [
				'product' => new \product\Product()
			];

			$errors = [];
			$warnings = [];
			$ignore = FALSE;

			if($price['reference'] === NULL) {
				$errors[] = 'referenceMissing';
			} else {

				$lowerReference = mb_strtolower($price['reference']);
				if(isset($products[$lowerReference])) {
					$formatted['product'] = $products[$lowerReference];
				} else {
					$errors[] = 'referenceError';
					$errorsGlobal['products'][] = $price['reference'];
				}
				
			}

			switch($price['type']) {

				case 'product' :
					if($price['target'] === ['private']) {
						$formatted['type'] = 'private';
						if($formatted['product']->notEmpty() and $formatted['product']['private'] === FALSE) {
							$errors[] = 'productPrivateIncompatible';
						}
					} else if($price['target'] === ['pro']) {
						$formatted['type'] = 'pro';
						if($formatted['product']->notEmpty() and $formatted['product']['pro'] === FALSE) {
							$errors[] = 'productProIncompatible';
						}
					} else {
						$errors[] = 'privateProError';
					}
					break;

				case 'group' :
					$formatted['cCustomerGroup'] = [];
					$formatted['groupError'] = [];
					if($price['target'] === []) {
						$errors[] = 'groupMissing';
					} else {
						foreach($price['target'] as $group) {
							$lowerGroup = mb_strtolower($group);
							if(isset($groups[$lowerGroup])) {
								$formatted['cCustomerGroup'][] = $groups[$lowerGroup];
							} else {
								$errors[] = 'groupError';
								$formatted['groupError'][] = $group;
								$errorsGlobal['groups'][] = $group;
							}
						}
					}
					break;

				case 'customer' :
					$formatted['cCustomer'] = [];
					$formatted['customerError'] = [];
					if($price['target'] === []) {
						$errors[] = 'customerMissing';
					} else {
						foreach($price['target'] as $customer) {
							$upperCustomer = mb_strtoupper($customer);
							$customers[$upperCustomer] = Customer::model()
								->select('id', 'number', 'name', 'type')
								->whereStructure($eStructure)
								->whereNumber($upperCustomer)
								->get();
							if($customers[$upperCustomer]->notEmpty()) {
								$formatted['cCustomer'][] = $customers[$upperCustomer];
							} else {
								$errors[] = 'customerError';
								$formatted['customerError'][] = $customer;
								$errorsGlobal['customers'][] = $customer;
							}
						}
					}
					break;

				case 'catalog' :
					$formatted['cCatalog'] = [];
					$formatted['cOffer'] = [];
					$formatted['catalogError'] = [];
					if($price['target'] === []) {
						$errors[] = 'catalogMissing';
					} else {
						foreach($price['target'] as $catalog) {

							$lowerCatalog = mb_strtolower($catalog);

							if(isset($catalogs[$lowerCatalog])) {

								$eCatalog = $catalogs[$lowerCatalog];
								$formatted['cCatalog'][] = $eCatalog;

								if($formatted['product']->notEmpty()) {

									$eOffer = \catalog\Offer::model()
										->select(\catalog\Offer::getSelection())
										->whereProduct($formatted['product'])
										->whereCatalog($eCatalog)
										->get();

									if($eOffer->notEmpty()) {
										$formatted['cOffer'][] = $eOffer;
									} else {
										$warnings[] = 'catalogNotFound';
									}

								}

							} else {
								$errors[] = 'catalogError';
								$formatted['catalogError'][] = $catalog;
								$errorsGlobal['catalogs'][] = $catalog;
							}

						}

					}
					break;

				default :
					$errors[] = 'typeError';
					break;

			}

			if($price['price'] === NULL) {
				$errors[] = 'priceMissing';
			}

			if(
				$price['price'] !== NULL and
				$price['price_discount'] !== NULL and
				$price['price_discount'] > $price['price']
			) {
				$errors[] = 'priceDiscountConsistency';
			}

			$import[$key]['formatted'] = $formatted;

			$errors = array_filter($errors);
			$errors = array_unique($errors);

			$errorsCount += count($errors);

			$import[$key]['errors'] = $errors;
			$import[$key]['warnings'] = $warnings;
			$import[$key]['ignore'] = $ignore;

		}

		$errorsGlobal['catalogs'] = array_unique($errorsGlobal['catalogs']);
		$errorsGlobal['customers'] = array_unique($errorsGlobal['customers']);
		$errorsGlobal['groups'] = array_unique($errorsGlobal['groups']);

		return [
			'import' => $import,
			'errorsCount' => $errorsCount,
			'errorsGlobal' => $errorsGlobal,
			'infoGlobal' => $infoGlobal,
		];

	}

}
?>
