<?php
namespace selling;

class CsvUi {

	public function __construct() {

		\Asset::css('main', 'csv.css');

	}

	// L'aide est sur www : l'import d'une AMAP, sous circuitscourts.fr, y mène avec le compte connecté.
	public static function getCustomersDocUrl(\structure\Structure $eStructure): string {
		return \user\PassageUi::urlRelative($eStructure->isAmap() ? \learning\HelpUi::url('ie-adherents-importer') : \learning\HelpUi::url('ie-clients'));
	}

	public function getExportItemsBySalesHeader(bool $hasVat, bool $hasStructure = FALSE): array {

		$header = [
			'sale_id'
		];

		if($hasStructure) {
			$header[] = 'sale_structure';
		}

		$header = array_merge($header, [
			'customer_name',
			'delivery_date',
			'delivery_point',
			'product',
			'product_reference',
			'quantity',
			'unit'
		]);

		if($hasVat) {
			$header[] = 'amount_excluding_vat';
			$header[] = 'vat';
			$header[] = 'amount_including_vat';
		} else {
			$header[] = 'amount';
		}

		return $header;

	}

	public function getAlerts(\structure\Structure $eStructure, array $data): string {

		$h = '';

		foreach($data['errorsGlobal'] as $type => $values) {

			if(empty($values)) {
				continue;
			}

			switch($type) {

				case 'countries' :
					array_walk($values, 'encode');
					$h .= '<div class="util-block">';
						$h .= '<h4 class="color-danger">'.s("Pays non reconnus").'</h4>';
						$h .= '<p>'.s("Les pays suivants ne peuvent pas être importés, corrigez votre fichier CSV pour les faire correspondre à un pays reconnu.").'</p>';
						$h .= '<p style="font-style: italic">'.encode(implode(', ', $values)).'</p>';
					$h .= '</div>';
					break;

				case 'groups' :
					array_walk($values, 'encode');
					$h .= '<div class="util-block">';
						$h .= '<h4 class="color-danger">'.s("Groupes de clients non reconnus").'</h4>';
						$h .= '<p>'.s("Les groupes de clients suivants ne peuvent pas être importés, corrigez votre fichier CSV pour les faire correspondre à un groupe existant ou ajoutez-les d'abord.").'</p>';
						$h .= '<p style="font-style: italic">'.encode(implode(', ', $values)).'</p>';
						$h .= '<a href="/selling/customerGroup:manage?structure='.$eStructure['id'].'" target="_blank" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter des groupes de clients").'</a>';
					$h .= '</div>';
					break;

				case 'customers' :
					array_walk($values, 'encode');
					$h .= '<div class="util-block">';
						$h .= '<h4 class="color-danger">'.s("Clients non reconnus").'</h4>';
						$h .= '<p>'.s("Les clients suivants ne peuvent pas être importés, corrigez votre fichier CSV pour les faire correspondre à un client existant ou ajoutez-les d'abord à votre ferme.").'</p>';
						$h .= '<p style="font-style: italic">'.encode(implode(', ', $values)).'</p>';
						$h .= '<a href="'.\structure\StructureUi::urlSellingCustomers($eStructure).'" target="_blank" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter des clients").'</a>';
					$h .= '</div>';
					break;

				case 'catalogs' :
					array_walk($values, 'encode');
					$h .= '<div class="util-block">';
						$h .= '<h4 class="color-danger">'.s("Catalogues non reconnus").'</h4>';
						$h .= '<p>'.s("Les catalogues suivants ne peuvent pas être importés, corrigez votre fichier CSV pour les faire correspondre à un catalogues existant ou ajoutez-les d'abord à votre ferme.").'</p>';
						$h .= '<p style="font-style: italic">'.encode(implode(', ', $values)).'</p>';
						$h .= '<a href="'.\structure\StructureUi::urlSellingCatalog($eStructure).'" target="_blank" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter des catalogues").'</a>';
					$h .= '</div>';
					break;

			}

		}

		foreach($data['infoGlobal'] as $type => $values) {

			if(empty($values)) {
				continue;
			}

			switch($type) {

				case 'emails' :
					$h .= '<div class="util-block">';
					$h .= '<h4>'.s("E-mails déjà connus").'</h4>';
					$h .= '<p>'.($eStructure->isAmap() ?
						s("Ces adresses e-mail sont déjà celles d'un adhérent, ou figurent plus haut dans le tableur. Les lignes en question ne seront pas importées.") :
						s("Ces adresses e-mail sont déjà celles d'un client, ou figurent plus haut dans le tableur. Les lignes en question ne seront pas importées.")
					).'</p>';
					$h .= '<p style="font-style: italic">'.encode(implode(', ', $values)).'</p>';
					$h .= '</div>';
					break;

				case 'pros' :
					$h .= '<div class="util-block">';
					$h .= '<h4>'.s("Professionnels écartés").'</h4>';
					$h .= '<p>'.s("Un adhérent est un particulier. Les lignes en question ne seront pas importées.").'</p>';
					$h .= '<p style="font-style: italic">'.encode(implode(', ', $values)).'</p>';
					$h .= '</div>';
					break;

				case 'names' :
					$h .= '<div class="util-block">';
					$h .= '<h4>'.s("Noms déjà connus").'</h4>';
					$h .= '<p>'.s("Ces lignes sans adresse e-mail ont le nom d'un adhérent de l'AMAP ou d'une ligne sans adresse plus haut. Elles ne seront pas importées.").'</p>';
					$h .= '<p style="font-style: italic">'.encode(implode(', ', $values)).'</p>';
					$h .= '</div>';
					break;

			}

		}

		return $h;

	}

	public function getCustomers(\structure\Structure $eStructure, array $data): string {

		['import' => $import, 'errorsCount' => $errorsCount, 'customersCount' => $customersCount, 'withoutEmail' => $withoutEmail, 'invites' => $invites] = $data;

		$isAmap = $eStructure->isAmap();

		$h = '';

		if($errorsCount > 0) {
			$h .= \main\CsvUi::getGlobalErrors($errorsCount, self::getCustomersDocUrl($eStructure), $eStructure['hasCustomersDoc']);
		} else if($customersCount === 0) {
			$h .= '<div class="util-block-info">';
				$h .= '<p>'.($isAmap ? s("Aucun adhérent de ce fichier n'est à importer.") : s("Aucun client de ce fichier n'est à importer.")).'</p>';
			$h .= '</div>';
		} else {
			if($isAmap) {
				$title = p("Importer l'adhérent", "Importer les {value} adhérents", $customersCount);
				$consequences = [
					['icon' => 'person-plus', 'text' => p("<b>L'adhérent du tableau</b> sera créé comme adhérent de l'AMAP.", "<b>Les {value} adhérents du tableau</b> seront créés comme adhérents de l'AMAP.", $customersCount)]
				];
				if($withoutEmail > 0) {
					$consequences[] = ['icon' => 'envelope-x', 'text' => p("<b>{value} adhérent sans adresse e-mail</b> existera sans compte, et un producteur ou le bureau saisira ses souscriptions jusqu'à ce que son adresse soit complétée.", "<b>{value} adhérents sans adresse e-mail</b> existeront sans compte, et un producteur ou le bureau saisira leurs souscriptions jusqu'à ce que leur adresse soit complétée.", $withoutEmail)];
				}
				$rest = [s("Les clients et les groupes de clients de chaque producteur ne changent pas.")];
				if($data['groupsIgnored']) {
					$rest[] = s("La colonne des groupes est ignorée.");
				}
			} else {
				$title = p("Importer le client", "Importer les {value} clients", $customersCount);
				$consequences = [
					['icon' => 'person-plus', 'text' => p("<b>Le client du tableau ci-dessous</b> sera créé dans votre structure.", "<b>Les {value} clients du tableau ci-dessous</b> seront créés dans votre structure.", $customersCount)]
				];
				$rest = [];
			}

			if($invites > 0) {
				$consequences[] = ['icon' => 'envelope', 'text' => $isAmap ?
					p("<b>{value} adhérent</b> recevra par e-mail une invitation à créer son compte.", "<b>{value} adhérents</b> recevront par e-mail une invitation à créer leur compte.", $invites) :
					p("<b>{value} client</b> recevra par e-mail une invitation à créer son compte.", "<b>{value} clients</b> recevront par e-mail une invitation à créer leur compte.", $invites)];
			}

			$h .= \main\DesignUi::getWeigh(
				'info',
				'upload',
				$title,
				NULL,
				$consequences,
				$rest,
				($invites === 0),
				'<a data-ajax="/selling/csv:doCreateCustomers" post-id="'.$eStructure['id'].'" class="btn btn-secondary" data-ajax-waiter="'.s("Importation en cours, merci de patienter...").'">'.$title.'</a>'
			);
		}

		$h .= $this->getAlerts($eStructure, $data);

		$h .= '<div class="'.($isAmap ? 'util-overflow' : 'util-overflow-lg').'">';

			$h .= '<table class="tr-even util-table-stack util-list-cards">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.($isAmap ? s("Adhérent") : s("Client")).'</th>';
						$h .= '<th>'.s("Contact").'</th>';
						if($isAmap) {
							$h .= '<th>'.s("Adresse").'</th>';
						} else {
							$h .= '<th>'.s("Livraison").'</th>';
							$h .= '<th>'.s("Facturation").'</th>';
						}
						$h .= '<th>'.s("Autres données").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody class="td-vertical-align-top">';

				foreach($import as $customer) {

					// Au téléphone, chaque cellule qui suit le sujet prend sa rangée dans la carte, pour que le motif d'une
					// ligne, écrit au bas de la dernière, se lise sous tout ce que la carte porte et non à côté d'une
					// adresse qu'on croirait en cause.
					$h .= '<tr>';

						$h .= '<td class="td-min-content util-list-subject">';
							$h .= '<div class="csv-customers-subject text-break">';

								$h .= $this->getCustomerName($customer);

								if($customer['type'] !== NULL) {
									$h .= '<div class="util-annotation">'.encode($customer['type']).'</div>';
								}

							$h .= '</div>';
						$h .= '</td>';
						$h .= '<td class="util-table-stack-block">';

							if($customer['customerType'] === Customer::PRO and $customer['pro_contact_name']) {
								$h .= '<div class="util-with-icon">';
									$h .= \Asset::icon('person-vcard').'<span>'.encode($customer['pro_contact_name']).'</span>';
								$h .= '</div>';
							}
							if($customer['email']) {
								$h .= '<div class="util-with-icon">';
									$h .= \Asset::icon('at').'<span>'.encode($customer['email']).'</span>';
								$h .= '</div>';
							} else if($isAmap) {
								$h .= '<div>';
									$h .= '<span class="util-empty">'.s("Sans adresse e-mail").'</span>';
								$h .= '</div>';
							}
							if($customer['phone']) {
								$h .= '<div class="util-with-icon">';
									$h .= \Asset::icon('telephone').'<span>'.encode($customer['phone']).'</span>';
								$h .= '</div>';
							}

						$h .= '</td>';

						if($isAmap) {
							$modes = ($customer['invoice_city'] !== NULL) ? ['invoice'] : ['delivery'];
						} else {
							$modes = ['delivery', 'invoice'];
						}

						foreach($modes as $mode) {

							$h .= '<td class="util-table-stack-block">';

								if($customer[$mode.'_street_1']) {
									$h .= '<div>';
										$h .= encode($customer[$mode.'_street_1']);
									$h .= '</div>';
								}
								if($customer[$mode.'_street_2']) {
									$h .= '<div>';
										$h .= encode($customer[$mode.'_street_2']);
									$h .= '</div>';
								}
								if($customer[$mode.'_postcode'] or $customer[$mode.'_city']) {
									$h .= '<div>';
										if($customer[$mode.'_postcode']) {
											$h .= encode($customer[$mode.'_postcode']);
										}
										$h .= ' ';
										if($customer[$mode.'_city']) {
											$h .= encode($customer[$mode.'_city']);
										}
									$h .= '</div>';
								}
								if($customer[$mode.'_country']) {
									$h .= '<div>';
										$h .= encode($customer[$mode.'_country']);
									$h .= '</div>';
								}

							$h .= '</td>';

						}

						$h .= '<td class="util-table-stack-block">';
							$presentation = '';

							// Aucune invitation ne part pour une ligne écartée, qui n'est pas importée.
							if($customer['invite'] and $customer['eCustomer']->notEmpty()) {
								$presentation .= '<dt>'.s("Invitation").'</dt>';
								$presentation .= '<dd>'.s("oui").'</dd>';
							}

							if($customer['customerType'] === Customer::PRO) {

								if($customer['pro_legal_name']) {
									$presentation .= '<dt>'.s("Raison sociale").'</dt>';
									$presentation .= '<dd>'.encode($customer['pro_legal_name']).'</dd>';
								}

								if($customer['pro_siret']) {
									$presentation .= '<dt>'.s("SIRET").'</dt>';
									$presentation .= '<dd>'.encode($customer['pro_siret']).'</dd>';
								}

								if($customer['pro_vat_number']) {
									$presentation .= '<dt>'.s("Numéro de TVA").'</dt>';
									$presentation .= '<dd>'.encode($customer['pro_vat_number']).'</dd>';
								}

							}

							// Une AMAP ignore la colonne des groupes, que la ligne ne présente donc pas.
							if($customer['groups'] and $isAmap === FALSE) {
								$presentation .= '<dt>'.s("Groupe").'</dt>';
								$presentation .= '<dd>';
									$presentation .= encode(implode(', ', $customer['groups']));
								$presentation .= '</dd>';
							}

							// Une cellule sans rien à présenter reste vide, pour que la carte du téléphone la retire.
							if($presentation !== '') {
								$h .= '<dl class="util-presentation util-presentation-1" style="grid-row-gap: 0.125rem">'.$presentation.'</dl>';
							}

							// Le motif s'écrit dans la cellule qui vient en dernier : au bureau sous les autres données, au
							// téléphone en bas de la carte de l'adhérent. Un rang à lui ferait une seconde carte.
							$h .= $this->getCustomerMessages($eStructure, $customer);

						$h .= '</td>';
					$h .= '</tr>';

				}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	// Le sujet de la ligne reste la personne, même en erreur : le défaut se dit une fois, par le message
	// de la ligne. Un type absent ou non reconnu ne dit pas quel nom vaut, et la ligne prend celui
	// qu'elle porte, celui d'un particulier d'abord.
	protected function getCustomerName(array $customer): string {

		$isPrivate = match($customer['customerType']) {
			Customer::PRIVATE => TRUE,
			Customer::PRO => FALSE,
			NULL => ($customer['private_last_name'] !== NULL or $customer['private_first_name'] !== NULL)
		};

		if($isPrivate) {

			if($customer['private_last_name'] === NULL and $customer['private_first_name'] === NULL) {
				return '<span class="util-empty">'.s("Sans nom").'</span>';
			}

			$h = '';

			if($customer['private_first_name'] !== NULL) {
				$h .= encode($customer['private_first_name']).' ';
			}

			if($customer['private_last_name'] !== NULL) {
				$h .= '<b>'.encode($customer['private_last_name']).'</b>';
			}

			return $h;

		} else {

			if($customer['pro_commercial_name'] === NULL) {
				return '<span class="util-empty">'.s("Sans nom").'</span>';
			}

			return '<b>'.encode($customer['pro_commercial_name']).'</b>';

		}

	}

	protected function getCustomerMessages(\structure\Structure $eStructure, array $customer): string {

		if($customer['errors'] === [] and $customer['warnings'] === []) {
			return '';
		}

		$h = '';

		foreach($this->getCustomerErrors($eStructure, $customer) as $text) {
			$h .= '<div class="color-danger">'.$text.'</div>';
		}

		$messages = $this->getCustomerTexts($customer, $eStructure->isAmap());

		foreach($customer['warnings'] as $warning) {
			$h .= '<div class="color-warning">'.$messages[$warning].'</div>';
		}

		return $h;

	}

	/**
	 * Un texte par erreur comptée de la ligne, dans l'ordre des erreurs.
	 */
	public function getCustomerErrors(\structure\Structure $eStructure, array $customer): array {

		$messages = $this->getCustomerTexts($customer, $eStructure->isAmap());

		// Un refus de `build()` porte le nom de son package et se dit par son Alert.u.php, sauf là où
		// l'import d'une AMAP le reformule pour l'adhérent. `getInvalidMessages()` ne rend que les clés : le
		// client que certains textes lisent leur est redonné ici.
		return array_map(
			fn(string $error) => $messages[$error] ?? \util\TextUi::error($error, [new Customer(['structure' => $eStructure])]),
			array_values($customer['errors'])
		);

	}

	protected function getCustomerTexts(array $customer, bool $isAmap): array {

		$categories = CustomerUi::getCategories();
		$types = [
			'private' => '<b>'.$categories[Customer::PRIVATE].'</b>',
			'pro' => '<b>'.$categories[Customer::PRO].'</b>'
		];

		$messages = [
			'typeMissing' => s("Il manque le type de client."),
			'typeInvalid' => s("Ce type de client n'est pas reconnu. Le fichier doit indiquer {private} ou {pro}.", $types),
			'lastNameMissing' => s("Il manque le nom de famille du client."),
			'lastNameIncompatible' => s("Le nom de famille sera ignoré car c'est un client professionnel."),
			'firstNameIncompatible' => s("Le prénom sera ignoré car c'est un client professionnel."),
			'commercialNameIncompatible' => s("Le nom commercial sera ignoré car c'est un client particulier."),
			'legalNameIncompatible' => s("La raison sociale sera ignorée car c'est un client particulier."),
			'countryMissing' => s("Vous devez indiquer au moins un pays (livraison ou facturation) pour le client."),
			'deliveryCountryError' => s("Le pays de livraison n'est pas reconnu."),
			'invoiceCountryError' => s("Le pays de facturation n'est pas reconnu."),
			'groupConsistencyError' => s("Un ou plusieurs groupes ne sont pas utilisables pour un client {value}.", '<b>'.encode($customer['type']).'</b>'),
			'groupError' => s("Un ou plusieurs groupes ne sont pas reconnus."),
			'emailExisting' => s("Cette adresse e-mail est déjà celle d'un client ou d'une ligne plus haut. Cette ligne ne sera pas importée."),
			'inviteNoEmail' => s("Vous ne pouvez pas inviter ce client à créer un compte client si vous ne fournissez pas d'adresse e-mail."),
			// `User::buildAddress()` lève aussi ces clés pour une partie manquante, que le formulaire du client dit déjà
			// par `xxxAddress.empty` : un texte dans Alert.u.php la dirait deux fois. L'import ne compte que les refus
			// de la PropertyList, où `buildAddress()` n'écrit pas (il passe par `Fail::log()`) : ici, la clé ne vient
			// que de la borne du schéma.
			'selling\\Customer::invoiceStreet1.check' => s("Écrivez la première ligne de l'adresse de facturation en {value} caractères au plus.", Customer::model()->getPropertyRange('invoiceStreet1')[1]),
			'selling\\Customer::invoiceStreet2.check' => s("Écrivez la deuxième ligne de l'adresse de facturation en {value} caractères au plus.", Customer::model()->getPropertyRange('invoiceStreet2')[1]),
			'selling\\Customer::invoicePostcode.check' => s("Écrivez le code postal de facturation en {value} caractères au plus.", Customer::model()->getPropertyRange('invoicePostcode')[1]),
			'selling\\Customer::invoiceCity.check' => s("Écrivez la ville de facturation en {value} caractères au plus.", Customer::model()->getPropertyRange('invoiceCity')[1]),
			'selling\\Customer::deliveryStreet1.check' => s("Écrivez la première ligne de l'adresse de livraison en {value} caractères au plus.", Customer::model()->getPropertyRange('deliveryStreet1')[1]),
			'selling\\Customer::deliveryStreet2.check' => s("Écrivez la deuxième ligne de l'adresse de livraison en {value} caractères au plus.", Customer::model()->getPropertyRange('deliveryStreet2')[1]),
			'selling\\Customer::deliveryPostcode.check' => s("Écrivez le code postal de livraison en {value} caractères au plus.", Customer::model()->getPropertyRange('deliveryPostcode')[1]),
			'selling\\Customer::deliveryCity.check' => s("Écrivez la ville de livraison en {value} caractères au plus.", Customer::model()->getPropertyRange('deliveryCity')[1]),
		];

		// L'opérateur + garde la clé de gauche : la formulation de l'AMAP l'emporte.
		if($isAmap) {
			$messages = [
				'typeInvalid' => s("Ce type d'adhérent n'est pas reconnu. Laissez la colonne {value} vide.", '<b>type</b>'),
				'lastNameMissing' => s("Il manque le nom de famille de l'adhérent."),
				'selling\\Customer::lastName.empty' => s("Indiquez le nom de l'adhérent."),
				'commercialNameIncompatible' => s("Le nom commercial sera ignoré car c'est un adhérent particulier."),
				'legalNameIncompatible' => s("La raison sociale sera ignorée car c'est un adhérent particulier."),
				'emailExisting' => s("Cette adresse e-mail est déjà celle d'un adhérent ou d'une ligne plus haut. Cette ligne ne sera pas importée."),
				'nameExisting' => s("Ce nom est déjà celui d'un adhérent ou d'une ligne sans adresse plus haut. Cette ligne ne sera pas importée."),
				'proExcluded' => s("Un adhérent est un particulier. Cette ligne ne sera pas importée."),
				'inviteNoEmail' => s("Vous ne pouvez pas inviter cet adhérent à créer son compte si vous ne fournissez pas d'adresse e-mail."),
			] + $messages;
		}

		return $messages;

	}

	public function getPrices(\structure\Structure $eStructure, array $data): string {

		['import' => $import, 'errorsCount' => $errorsCount] = $data;

		$h = '';

		if($errorsCount > 0) {
			$h .= \main\CsvUi::getGlobalErrors($errorsCount, \learning\HelpUi::url('ie-prix'));
		} else {
			$h .= \main\DesignUi::getWeigh(
				'info',
				'upload',
				p("Importer le prix", "Importer les {value} prix", count($import)),
				NULL,
				array_merge(
					[
						['icon' => 'tag', 'text' => p("<b>Le prix du tableau ci-dessous</b> sera créé dans votre structure.", "<b>Les {value} prix du tableau ci-dessous</b> seront créés dans votre structure.", count($import))]
					],
					\product\CsvUi::getProPriceIncludingConsequences($eStructure)
				),
				[],
				TRUE
			);

			$h .= '<a data-ajax="/selling/csv:doCreatePrices" post-id="'.$eStructure['id'].'" class="btn btn-secondary" data-ajax-waiter="'.s("Importation en cours, merci de patienter...").'">'.p("Importer le prix", "Importer les {value} prix", count($import)).'</a>';
		}

		$h .= $this->getAlerts($eStructure, $data);

		$h .= '<div class="util-overflow-lg">';

			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Produit").'</th>';
						$h .= '<th class="text-end">'.s("Prix").'</th>';
						$h .= '<th>'.s("Cible").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody class="td-vertical-align-top">';

				foreach($import as $price) {

					$formatted = $price['formatted'];

					$h .= '<tr class="'.($price['errors'] ? 'csv-error' : ($price['warnings'] ? 'csv-warning' : '')).'">';

						$h .= '<td>';

							if($formatted['product']->notEmpty()) {
								$h .= \product\ProductUi::link($formatted['product'], withPrincipal: TRUE);
							} else {
								$h .= '<span class="color-danger">'.\Asset::icon('exclamation-triangle').' '.encode($price['reference']).'</span>';
							}

						$h .= '</td>';
						$h .= '<td class="td-min-content text-end">';
							if($price['price_discount'] !== NULL) {
								$h .= new \product\PriceUi()->priceWithoutDiscount($price['price']);
								$h .= \util\TextUi::money($price['price_discount']);
							} else {
								$h .= \util\TextUi::money($price['price']);
							}
						$h .= '</td>';
						$h .= '<td>';

							switch($price['type']) {

								case 'product' :
									if(in_array('privateProError', $price['errors'])) {
										$h .= '<span class="color-danger">'.\Asset::icon('exclamation-triangle').' '.encode(implode(', ', $price['target'])).'</span>';
									} else {
										$h .= match($formatted['type']) {
											'private' => s("Prix particulier"),
											'pro' => s("Prix professionnel")
										};
									}
									break;

								case 'group' :
									foreach($formatted['cCustomerGroup'] as $eCustomerGroup) {
										$h .= '<div>'.s("Groupe {value}", CustomerGroupUi::link($eCustomerGroup)).'</div>';
									}
									foreach($formatted['groupError'] as $error) {
										$h .= '<div class="color-danger">'.\Asset::icon('exclamation-triangle').' '.$error.'</div>';
									}
									break;

								case 'customer' :
									foreach($formatted['cCustomer'] as $eCustomer) {
										$h .= '<div>'.s("Client {value}", CustomerUi::link($eCustomer)).'</div>';
									}
									foreach($formatted['customerError'] as $error) {
										$h .= '<div class="color-danger">'.\Asset::icon('exclamation-triangle').' '.$error.'</div>';
									}
									break;

								case 'catalog' :
									foreach($formatted['cCatalog'] as $eCatalog) {
										$h .= '<div>'.s("Catalogue {value}", encode($eCatalog['name'])).'</div>';
									}
									foreach($formatted['catalogError'] as $error) {
										$h .= '<div class="color-danger">'.\Asset::icon('exclamation-triangle').' '.$error.'</div>';
									}
									break;

								default :
									$h .= '<span class="color-danger">'.\Asset::icon('exclamation-triangle').' '.encode(implode(', ', $price['target'])).'</span>';
									break;

							}

						$h .= '</td>';
					$h .= '</tr>';

					if($price['errors'] or $price['warnings']) {

						$messages = [
							'referenceMissing' => s("Il manque la référence du produit"),
							'referenceError' => s("La référence du produit n'est pas reconnue"),
							'typeError' => s("La cible du prix n'est pas reconnue"),
							'privateProError' => s("Vous n'avez pas indiqué si c'est un prix particulier ou professionnel"),
							'productPrivateIncompatible' => s("Ce produit n'est pas activé pour les ventes aux particuliers"),
							'productProIncompatible' => s("Ce produit n'est pas activé pour les ventes aux profesionnels"),
							'groupMissing' => s("Aucun groupe n'a été donné"),
							'groupError' => s("Un ou plusieurs groupes ne sont pas reconnus"),
							'customerMissing' => s("Aucun client n'a été donné"),
							'customerError' => s("Un ou plusieurs clients ne sont pas reconnus"),
							'catalogMissing' => s("Aucun catalogue n'a été donné"),
							'catalogError' => s("Un ou plusieurs catalogues ne sont pas reconnus"),
							'catalogNotFound' => s("Le produit n'a pas été trouvé dans un ou plusieurs des catalogues et le prix ne sera pas importé dans ces catalogues"),
							'priceMissing' => s("Vous n'avez pas indiqué de prix"),
							'priceDiscountConsistency' => s("Le prix remisé ne peut pas être plus élevé que le prix initial"),
						];

						$h .= '<tr>';
							$h .= '<td colspan="5">';
								$h .= '<ul class="mb-0">';
									foreach($price['errors'] as $error) {

										$text = str_contains($error, '\\') ?
											\util\TextUi::error($error) :
											$messages[$error];

										if($text !== '') {
											$h .= '<li class="color-danger">'.$text.'</li>';
										}

									}
									foreach($price['warnings'] as $warning) {
										$h .= '<li class="color-warning">'.$messages[$warning].'</li>';
									}
								$h .= '</ul>';
							$h .= '</td>';
						$h .= '</tr>';

					}

				}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/** Les colonnes de l'import des clients, présentées par une leçon de l'aide (`{{colonnes:…}}`). */
	public static function getImportCustomersDataList(): array {

		$private = '<span class="util-literal">'.CustomerUi::getCategories()[Customer::PRIVATE].'</span>';
		$pro = '<span class="util-literal">'.CustomerUi::getCategories()[Customer::PRO].'</span>';
		$onlyPrivate = '<div class="util-annotation">'.s("Uniquement pour les clients {value}", $private).'</div>';
		$onlyPro = '<div class="util-annotation">'.s("Uniquement pour les clients {value}", $pro).'</div>';

		$list = [
			[
				s("Type de client").' '.\util\FormUi::asterisk(),
				'type',
				s("Les valeurs possibles :").
				'<ul>'.
					'<li>'.$private.' → '.CustomerUi::getCategories()[Customer::PRIVATE].'</li>'.
					'<li>'.$pro.' → '.CustomerUi::getCategories()[Customer::PRO].'</li>'.
				'</ul>',
				CustomerUi::getCategories()[Customer::PRIVATE]
			],
			[
				s("Prénom"),
				'private_first_name',
				s("Le prénom du client").$onlyPrivate,
				s("Tomate")
			],
			[
				s("Nom").' '.\util\FormUi::asterisk(),
				'private_last_name',
				s("Le nom de famille du client").$onlyPrivate,
				s("Tomate")
			],
			[
				s("Nom commercial").' '.\util\FormUi::asterisk(),
				'pro_commercial_name',
				s("Le nom commercial du client").$onlyPro,
				s("Biocoop d'ici")
			],
			[
				s("Raison sociale"),
				'pro_legal_name',
				s("La raison sociale du client. Peut-être laissée vide si elle est identique au nom commercial.").$onlyPro,
				s("SAS Biocoop ICI")
			],
			[
				s("E-mail"),
				'email',
				s("L'e-mail principal du client qu'il pourra utiliser pour se connecter à son compte client si vous l'y avez invité"),
				s("toto@exemple.fr")
			],
			[
				s("Inviter ce client à créer un compte client"),
				'invite',
				s("<example>yes</example> pour envoyer un e-mail à l'adresse indiquée dans la colonne <example>email</example> pour inciter votre client à se créer un mot de passe, <example>no</example> ou vide sinon", ['example' => '<span class="util-literal">']),
				'yes'
			],
			[
				s("Numéro de téléphone"),
				'phone',
				s("Le numéro de téléphone du client"),
				'5'
			],
			[
				s("Groupes"),
				'groups',
				s("Les groupes auxquels appartient le client. Indiquez le nom des groupes séparés par des virgules."),
				'AMAP / Petit panier'
			],
			[
				s("Nom du contact"),
				'pro_contact_name',
				s("Le nom de votre contact chez ce client professionnel").$onlyPro,
				'Jacques Durand'
			],
			[
				s("Numéro de SIRET"),
				'pro_siret',
				s("Le numéro de SIRET du professionnel").$onlyPro,
				s("12345678901234")
			],
			[
				s("Numéro de TVA"),
				'pro_vat_number',
				s("Le numéro de TVA intracommunautaire du professionnel").$onlyPro,
				s("FR76123456789")
			],
			s("Adresse de livraison").'<div class="util-annotation">'.s("L'adresse de livraison sera aussi utilisée pour la facturation si vous ne renseignez pas d'adresse de facturation.").'</div>',
			[
				s("Ligne 1"),
				'delivery_street_1',
				s("La première ligne de l'adresse de livraison"),
				s("13 rue des Oiseaux")
			],
			[
				s("Ligne 2"),
				'delivery_street_2',
				s("La deuxième ligne de l'adresse de livraison"),
				s("Lieu dit les Moineauxs")
			],
			[
				s("Code postal"),
				'delivery_postcode',
				s("Le code postal de l'adresse de livraison"),
				'42420'
			],
			[
				s("Ville"),
				'delivery_city',
				s("La ville de l'adresse de livraison"),
				s("Maville")
			],
			[
				s("Pays").' '.\util\FormUi::asterisk(),
				'delivery_country',
				s("Le pays de l'adresse de livraison. Pour connaitre la liste des pays acceptés, reportez-vous au menu déroulant sur la page de modification d'un client. <b>Vous devez au moins fournir un pays pour votre client, que ce soit le pays de livraison ou de facturation.</b>"),
				s("France")
			],
			s("Adresse de facturation").'<div class="util-annotation">'.s("Peut être laissée vide si elle correspond à l'adresse de facturation").'</div>',
			[
				s("Ligne 1"),
				'invoice_street_1',
				s("La première ligne de l'adresse de facturation"),
				s("13 rue des Oiseaux")
			],
			[
				s("Ligne 2"),
				'invoice_street_2',
				s("La deuxième ligne de l'adresse de facturation"),
				s("Lieu dit les Moineauxs")
			],
			[
				s("Code postal"),
				'invoice_postcode',
				s("Le code postal de l'adresse de facturation"),
				'42420'
			],
			[
				s("Ville"),
				'invoice_city',
				s("La ville de l'adresse de facturation"),
				s("Maville")
			],
			[
				s("Pays").' '.\util\FormUi::asterisk(),
				'invoice_country',
				s("Le pays de l'adresse de facturation. Pour connaitre la liste des pays acceptés, reportez-vous au menu déroulant sur la page de modification d'un client. <b>Vous devez au moins fournir un pays pour votre client, que ce soit le pays de livraison ou de facturation.</b>"),
				s("France")
			]
		];

		return $list;

	}

	/** Les colonnes de l'import des prix, présentées par une leçon de l'aide (`{{colonnes:…}}`). */
	public static function getImportPricesDataList(): array {

		$list = [
			[
				s("Référence du produit").' '.\util\FormUi::asterisk(),
				'reference',
				s("La référence du produit dont vous souhaitez importer le prix. <b>N'indiquez pas le nom du produit, mais bien la référence alphanumérique.</b>"),
				'TOMANC'
			],
			[
				s("Type de prix").' '.\util\FormUi::asterisk(),
				'type',
				s("Indiquez le type de prix que vous souhaitez mettre à jour pour ce projet :").
				'<ul>'.
					'<li><span class="util-literal">product</span> → '.s("Nouveau prix de base du produit").'</li>'.
					'<li><span class="util-literal">customer</span> → '.s("Nouveau prix du produit pour un client").'</li>'.
					'<li><span class="util-literal">group</span> → '.s("Nouveau prix du produit pour un groupe de clients").'</li>'.
					'<li><span class="util-literal">catalog</span> → '.s("Nouveau prix du produit pour un catalogue").'</li>'.
				'</ul>',
				'product'
			],
			[
				s("Destinataire du prix"),
				'target',
				s("Renseignez ici le destinataire de ce prix, la valeur à indiquer dépend du type de prix.<br/>Indiquez pour un prix :").
				'<ul>'.
					'<li>'.
						s("{value}", '<span class="util-literal">product</span>').
						'<ul>'.
							'<li>'.s("{value} pour mettre à jour le prix pour les clients particuliers", '<span class="util-literal">private</span>').'</li>'.
							'<li>'.s("{value} pour mettre à jour le prix pour les clients professionnels", '<span class="util-literal">pro</span>').'</li>'.
						'</ul>'.
					'</li>'.
					'<li>'.
						s("{value}, les numéros des clients qui bénéficieront de ce prix, séparés par des virgules (exemple : {example})", ['value' => '<span class="util-literal">customer</span>', 'example' => '<span class="util-literal">C2, C78</span>']).
					'</li>'.
					'<li>'.
						s("{value}, le nom des groupes de clients qui bénéficieront de ce prix, séparés par des virgules (exemple : {example})", ['value' => '<span class="util-literal">group</span>', 'example' => '<span class="util-literal">AMAP</span>']).
					'</li>'.
					'<li>'.
						s("{value}, le nom des catalogues qui bénéficieront de ce prix, séparés par des virgules (exemple : {example})", ['value' => '<span class="util-literal">catalog</span>', 'example' => '<span class="util-literal">DG, VD</span>']).
					'</li>'.
				'</ul>',
				'private'
			],
			[
				s("Prix").' '.\util\FormUi::asterisk(),
				'price',
				s("Le nouveau prix. Un prix pour les professionnels est lu en € HT, ou en € TTC si votre structure a choisi la saisie des prix professionnels toutes taxes comprises, puis enregistré hors taxes au taux de TVA du produit."),
				'3,5'
			],
			[
				s("Prix remisé"),
				'price_discount',
				s("Le nouveau prix remisé, lu en € HT ou en € TTC, comme le prix"),
				'3'
			]
		];

		return $list;

	}

}
?>
