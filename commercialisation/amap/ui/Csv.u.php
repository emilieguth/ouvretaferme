<?php
namespace amap;

class CsvUi {

	/**
	 * Le fichier entier, en-tête compris, une cellule par colonne de `CsvLib::getExportCustomersColumns()`.
	 *
	 * Les quatre premières colonnes sont celles de l'import des adhérents
	 * (`commercialisation/amap/static/adherents.csv`), sous leur libellé : l'import d'une AMAP les
	 * reconnaît par `getImportCustomersAliases()`, et un fichier exporté se réimporte tel quel dans une
	 * autre AMAP. `invite` n'y est pas, c'est un geste d'import ; `account` dit à la place si
	 * l'adhérent a déjà un compte.
	 *
	 * Une valeur inconnue reste une cellule vide, ce qui se trie et se filtre dans un tableur : un
	 * adhérent sans adhésion, sans demande acceptée, ou dont on ne sait pas s'il accepte les envois.
	 */
	public function getExportCustomers(\Collection $cCustomer, array $columns): array {

		$labels = self::getExportCustomersLabels();

		$export = [array_map(fn(string $column) => $labels[$column], $columns)];

		foreach($cCustomer as $eCustomer) {

			$export[] = array_map(fn(string $column) => $this->getExportCustomersValue($eCustomer, $column), $columns);

		}

		return $export;

	}

	private function getExportCustomersValue(\selling\Customer $eCustomer, string $column): mixed {

		return match($column) {
			'private_first_name' => $eCustomer['firstName'],
			'private_last_name' => $eCustomer['lastName'],
			'email' => $eCustomer['email'],
			'phone' => $eCustomer['phone'],
			'account' => $this->getYesNo($eCustomer['user']->notEmpty()),
			'opt_in' => $this->getYesNo($eCustomer['contact']->getOptIn()),
			'membership_status' => $eCustomer['eMembership']->empty() ? '' : MembershipUi::getStatus($eCustomer['eMembership']),
			'membership_end' => $eCustomer['eMembership']->empty() ? '' : $eCustomer['eMembership']['endAt'],
			'membership_amount' => $eCustomer['eMembership']->empty() ? '' : $eCustomer['eMembership']['amount'],
			'address' => $this->getMembershipRequestField($eCustomer, MembershipRequest::FIELD_ADDRESS),
			'household' => $this->getMembershipRequestField($eCustomer, MembershipRequest::FIELD_HOUSEHOLD),
			'charter' => $this->getYesNo($this->getMembershipRequestField($eCustomer, MembershipRequest::FIELD_CHARTER))
		};

	}

	private function getMembershipRequestField(\selling\Customer $eCustomer, string $field): mixed {

		return $eCustomer['eMembershipRequest']->empty() ? NULL : $eCustomer['eMembershipRequest']->getField($field);

	}

	/**
	 * Le libellé de chaque colonne que l'export peut écrire, qui est l'en-tête du fichier. Le code est
	 * celui sous lequel la documentation décrit chaque colonne.
	 *
	 * @return array<string, string>
	 */
	public static function getExportCustomersLabels(): array {

		return [
			'private_first_name' => s("Prénom"),
			'private_last_name' => s("Nom"),
			'email' => s("E-mail"),
			'phone' => s("Téléphone"),
			'account' => s("Compte"),
			'opt_in' => s("Accord pour les e-mails"),
			'membership_status' => s("Adhésion"),
			'membership_end' => s("Fin de l'adhésion"),
			'membership_amount' => s("Montant de l'adhésion"),
			'address' => s("Adresse postale"),
			'household' => s("Personnes du ménage"),
			'charter' => s("Charte acceptée")
		];

	}

	/**
	 * Libellé => code, pour toutes les colonnes que l'export peut écrire : l'import d'une AMAP
	 * renomme ainsi l'en-tête d'un fichier exporté avant de le lire.
	 *
	 * @return array<string, string>
	 */
	public function getImportCustomersAliases(): array {

		return array_flip(self::getExportCustomersLabels());

	}

	/**
	 * La description de chaque colonne qu'une leçon de l'aide peut présenter, en titre,
	 * description et exemple.
	 *
	 * @return array<string, array>
	 */
	public static function getImportCustomersDefinitions(): array {

		return [
			'private_first_name' => [
				s("Prénom"),
				s("Le prénom de l'adhérent"),
				s("Agnès")
			],
			'private_last_name' => [
				s("Nom").' '.\util\FormUi::asterisk(),
				s("Le nom de famille de l'adhérent"),
				s("Dupont")
			],
			'email' => [
				s("E-mail"),
				s("L'adresse e-mail de l'adhérent, celle qu'il utilisera pour se connecter à son compte si vous l'y invitez. Une adresse déjà connue de l'AMAP, ou répétée plus haut dans le fichier, fait ignorer la ligne."),
				s("agnes@exemple.fr")
			],
			'invite' => [
				s("Inviter cet adhérent à créer un compte"),
				s("<example>yes</example> pour envoyer un e-mail à l'adresse indiquée dans la colonne <example>email</example> et inviter l'adhérent à se créer un mot de passe, <example>no</example> ou vide sinon", ['example' => '<span class="util-literal">']),
				'yes'
			],
			'phone' => [
				s("Numéro de téléphone"),
				s("Le numéro de téléphone de l'adhérent"),
				'0639985678'
			],
		];

	}

	/** Les colonnes de l'import des adhérents que la documentation présente, dans l'ordre de `$columns`. */
	public static function getImportCustomersDataList(array $columns): array {

		$definitions = self::getImportCustomersDefinitions();

		$list = [];

		foreach($columns as $column) {

			[$title, $description, $example] = $definitions[$column];

			$list[] = [$title, $column, $description, $example];

		}

		return $list;

	}

	/**
	 * La description de chaque colonne que l'export peut écrire, en titre, description et exemple,
	 * sous le code de `CsvLib::getExportCustomersColumns()`.
	 *
	 * @return array<string, array>
	 */
	public static function getExportCustomersDefinitions(): array {

		return [
			'private_first_name' => [
				s("Prénom"),
				s("Le prénom de l'adhérent"),
				s("Agnès")
			],
			'private_last_name' => [
				s("Nom"),
				s("Le nom de famille de l'adhérent"),
				s("Dupont")
			],
			'email' => [
				s("E-mail"),
				s("L'adresse e-mail de l'adhérent"),
				s("agnes@exemple.fr")
			],
			'phone' => [
				s("Numéro de téléphone"),
				s("Le numéro de téléphone de l'adhérent"),
				'0639985678'
			],
			'account' => [
				s("Compte"),
				s("<example>oui</example> si l'adhérent a créé son compte sur {siteName}, <example>non</example> sinon", ['example' => '<span class="util-literal">']),
				s("oui")
			],
			'opt_in' => [
				s("Accord pour les e-mails"),
				s("<example>oui</example> si l'adhérent accepte les e-mails de l'AMAP, <example>non</example> s'il les a refusés, vide s'il n'a pas encore répondu", ['example' => '<span class="util-literal">']),
				s("oui")
			],
			'membership_status' => [
				s("État de l'adhésion"),
				s("L'état de la dernière adhésion de l'adhérent, <example>Valide</example>, <example>En attente</example> ou <example>Expirée</example>, vide s'il n'a jamais adhéré", ['example' => '<span class="util-literal">']),
				s("Valide")
			],
			'membership_end' => [
				s("Fin de l'adhésion"),
				s("La date de fin de la dernière adhésion, au format AAAA-MM-JJ"),
				'2026-08-31'
			],
			'membership_amount' => [
				s("Montant de la cotisation"),
				s("Le montant de la cotisation de la dernière adhésion, en euros, avec un point pour séparer les centimes"),
				'12.5'
			],
			'address' => [
				s("Adresse postale"),
				s("L'adresse postale donnée par l'adhérent dans sa dernière demande d'adhésion acceptée"),
				s("13 rue des Oiseaux 42420 Maville")
			],
			'household' => [
				s("Nombre de personnes du ménage"),
				s("Le nombre de personnes du ménage donné dans la dernière demande d'adhésion acceptée"),
				'3'
			],
			'charter' => [
				s("Acceptation de la charte"),
				s("<example>oui</example> si l'adhérent a accepté la charte dans sa dernière demande d'adhésion acceptée, vide sinon", ['example' => '<span class="util-literal">']),
				s("oui")
			],
		];

	}

	/** Les colonnes de l'export des adhérents que la documentation présente, sous leur libellé d'en-tête. */
	public static function getExportCustomersDataList(array $columns): array {

		$definitions = self::getExportCustomersDefinitions();
		$labels = self::getExportCustomersLabels();

		$list = [];

		foreach($columns as $column) {

			[$title, $description, $example] = $definitions[$column];

			$list[] = [$title, $labels[$column], $description, $example];

		}

		return $list;

	}

	/**
	 * Le bilan par adhérent, en-tête compris. Ce fichier ne se réimporte pas, il se lit. Sans
	 * adhésion, ses cellules restent vides, et le règlement aussi quand l'adhésion n'a pas de vente
	 * (cotisation sans montant).
	 */
	public function getExportBalance(\Collection $cCustomer, bool $membership): array {

		$header = [s("Nom"), s("Prénom"), s("E-mail")];

		if($membership) {
			array_push($header, s("Adhésion"), s("Début de l'adhésion"), s("Fin de l'adhésion"), s("Règlement de l'adhésion"), s("Montant de l'adhésion"));
		}

		if($membership) {
			array_push($header, s("Contrats pendant l'adhésion"), s("Montant des contrats pendant l'adhésion"));
		} else {
			array_push($header, s("Contrats en cours"), s("Montant des contrats en cours"));
		}

		$export = [$header];

		foreach($cCustomer as $eCustomer) {

			$line = [
				$eCustomer['lastName'],
				$eCustomer['firstName'],
				$eCustomer['email']
			];

			if($membership) {

				$eMembership = $eCustomer['eMembership'];

				array_push($line, ...($eMembership->empty() ? ['', '', '', '', ''] : [
					MembershipUi::getStatus($eMembership),
					$eMembership['startAt'],
					$eMembership['endAt'],
					$eMembership['sale']->empty() ? '' : \selling\SaleUi::p('paymentStatus')->values[$eMembership->getSalePaymentStatus()],
					$eMembership['amount']
				]));

			}

			array_push($line, $eCustomer['contracts'], $eCustomer['contractsAmount']);

			$export[] = $line;

		}

		return $export;

	}

	/**
	 * Les livraisons d'un mois, en-tête compris : une ligne par date, adhérent, contrat et produit. Le
	 * produit reste vide pour une commande par date dont les cases ne sont pas lues.
	 */
	public function getExportDeliveries(\Collection $cDistribution): array {

		$export = [[s("Date"), s("Nom"), s("Prénom"), s("Contrat"), s("Producteur"), s("Produit"), s("Quantité")]];

		foreach($cDistribution as $eDistribution) {

			foreach($eDistribution['cSubscription'] as $eSubscription) {

				$export[] = [
					$eDistribution['shopDate']['deliveryDate'],
					$eSubscription['customer']['lastName'],
					$eSubscription['customer']['firstName'],
					$eSubscription['contract']['name'],
					$eSubscription['contract']['producer']['producer']['name'],
					$eSubscription['product']->empty() ? '' : $eSubscription['product']['name'],
					$eSubscription['numberDistribution']
				];

			}

		}

		return $export;

	}

	/**
	 * Le bilan d'une période (`BalanceLib::getByPeriod()`), en-tête compris : une ligne par contrat qui
	 * livre sur la période. Un contrat qui en déborde porte son dû entier et la part de la période
	 * (arbitrage C1 de G9-29). Les cagnottes n'y sont pas : leur solde est celui d'un producteur et
	 * jamais d'un contrat.
	 */
	public function getExportPeriod(\Collection $cContract): array {

		$export = [[s("Contrat"), s("Producteur"), s("Souscriptions"), s("Engagé"), s("Sur la période")]];

		foreach($cContract as $eContract) {
			$export[] = [
				$eContract['name'],
				$eContract['producer']['producer']['name'],
				$eContract['subscriptions'],
				$eContract['engaged'],
				$eContract['engagedInPeriod']
			];
		}

		return $export;

	}

	/**
	 * Le bilan d'un contrat archivé (`BalanceLib::getByContract()`), en-tête compris : une ligne par
	 * adhérent, les colonnes de l'onglet Bilan. La cagnotte d'une souscription qu'elle ne règle pas vaut
	 * `NULL`, que `CsvLib::toCsv()` sort en cellule vide. La cagnotte et « Ce qui reste » quittent
	 * l'export pour qui ne lit pas les cagnottes (`$wallets`), comme à l'écran.
	 */
	public function getExportProducerBalance(\Collection $cSubscription, bool $wallets): array {

		$export = [array_merge(
			[s("Nom"), s("Prénom"), s("Produit"), s("Livraisons"), s("Livré")],
			$wallets ? [s("Cagnotte"), s("Ce qui reste")] : []
		)];

		foreach($cSubscription as $eSubscription) {
			$export[] = array_merge(
				[
					$eSubscription['customer']['lastName'],
					$eSubscription['customer']['firstName'],
					$eSubscription['product']->empty() ? '' : $eSubscription['product']['name'],
					$eSubscription['delivered'],
					$eSubscription['deliveredAmount']
				],
				$wallets ? [$eSubscription['eCustomerWallet']->empty() ? NULL : $eSubscription['eCustomerWallet']['balance'], BalanceUi::getRemainingText($eSubscription)] : []
			);
		}

		return $export;

	}

	/** `NULL` est « on ne sait pas » et reste vide. */
	private function getYesNo(?bool $value): string {

		return match($value) {
			NULL => '',
			TRUE => s("oui"),
			FALSE => s("non")
		};

	}

}
?>
