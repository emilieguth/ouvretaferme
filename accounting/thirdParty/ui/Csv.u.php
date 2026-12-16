<?php
namespace thirdParty;

class CsvUi {

	public function __construct() {

		\Asset::css('main', 'csv.css');

	}

	public function getIntroduction(): string {

		$h = '<div class="util-block-info">';
			$h .= '<p>'.s("Vous pouvez importer sur {siteName} vos tiers au format CSV.<br/>Le fichier que vous importez doit respecter un format qui est décrit dans la documentation.").'</p>';
			$h .= '<div class="flex-buttons">';
				$h .= \learning\HelpUi::getButton(\learning\HelpUi::url('ie-tiers'));
				$h .= '<a href="'.self::getExampleUrl().'" data-ajax-navigation="never" class="btn btn-outline-primary">'.\Asset::icon('download').' '.s("Télécharger un exemple").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public static function getExampleUrl(): string {
		return \Asset::getPath('thirdParty', 'tiers.csv');
	}

	public function getCreated(\structure\Structure $eStructure, int $created): string {

		$h = '<div class="util-block-success">';
			$h .= '<p>'.p("{value} tiers a été créé.", "{value} tiers ont été créés.", $created).'</p>';
			$h .= '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/', $eStructure).'" class="btn btn-transparent">'.s("Voir les tiers").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getThirdParties(\structure\Structure $eStructure, array $preview): string {

		['import' => $import, 'counts' => $counts] = $preview;

		$h = '';

		if($counts['create'] > 0) {
			$h .= $this->getWeigh($eStructure, $counts);
		} else {

			$h .= '<div class="util-block">';
				$h .= '<h4>'.s("Aucun tiers à importer").'</h4>';
				if($counts['error'] > 0) {
					$h .= '<p>'.p("Corrigez la ligne en erreur dans le fichier, puis importez-le de nouveau.", "Corrigez les lignes en erreur dans le fichier, puis importez-le de nouveau.", $counts['error']).'</p>';
				} else {
					$h .= '<p>'.s("Tous les tiers de ce fichier existent déjà.").'</p>';
				}
			$h .= '</div>';

		}

		$h .= $this->getAlerts($preview);

		$h .= '<div class="util-overflow util-overflow-lg">';

			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Tiers").'</th>';
						$h .= '<th>'.s("Contact").'</th>';
						$h .= '<th>'.s("Adresse").'</th>';
						$h .= '<th>'.s("Autres données").'</th>';
						$h .= '<th>'.s("Comptes").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody class="td-vertical-align-top">';

					foreach($import as $row) {
						$h .= $this->getRow($row);
					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	protected function getWeigh(\structure\Structure $eStructure, array $counts): string {

		$title = p("Importer le tiers", "Importer les {value} tiers", $counts['create']);

		$consequences = [
			['icon' => 'person-plus', 'text' => p("<b>Le tiers</b> sera créé.", "<b>{value} tiers</b> seront créés.", $counts['create'])],
		];

		if($counts['error'] > 0) {
			$consequences[] = ['icon' => 'exclamation-triangle', 'alert' => TRUE, 'text' => p("<b>{value} ligne en erreur</b> ne sera pas importée, corrigez-la dans le fichier pour l'importer ensuite.", "<b>{value} lignes en erreur</b> ne seront pas importées, corrigez-les dans le fichier pour les importer ensuite.", $counts['error'])];
		}

		$rest = [];

		if($counts['present'] > 0) {
			$rest[] = p("<b>{value} tiers déjà présent</b> ne sera ni recréé ni modifié.", "<b>{value} tiers déjà présents</b> ne seront ni recréés ni modifiés.", $counts['present']);
		}

		$action = '<a data-ajax="'.\structure\StructureUi::urlConnected('/thirdParty/csv:doCreateThirdParties', $eStructure).'" class="btn btn-secondary" data-ajax-waiter="'.s("Importation en cours, merci de patienter...").'">'.$title.'</a>';

		return \main\DesignUi::getWeigh('info', 'upload', $title, NULL, $consequences, $rest, TRUE, $action);

	}

	protected function getAlerts(array $preview): string {

		$h = '';

		if($preview['columnsIgnored'] !== []) {
			$h .= '<div class="util-block">';
				$h .= '<h4>'.s("Colonnes ignorées").'</h4>';
				$h .= '<p>'.s("Ces colonnes ne correspondent à aucune donnée de la documentation, elles ne seront pas importées.").'</p>';
				$h .= '<p style="font-style: italic">'.encode(implode(', ', $preview['columnsIgnored'])).'</p>';
			$h .= '</div>';
		}

		if($preview['accountsOutsideAccrual']) {
			$h .= '<div class="util-block-info">';
				$h .= '<h4>'.s("Numéros de compte").'</h4>';
				$h .= '<p>'.s("Les numéros de compte client et fournisseur sont enregistrés sur vos tiers. Ils servent en comptabilité à l'engagement, et à la clôture d'une comptabilité de trésorerie.").'</p>';
			$h .= '</div>';
		}

		return $h;

	}

	protected function getRow(array $row): string {

		$h = '<tr class="'.($row['status'] === 'error' ? 'csv-error' : '').'">';

			$h .= '<td>';
				if($row['name'] !== NULL) {
					$h .= '<b>'.encode($row['name']).'</b>';
				}
			$h .= '</td>';

			$h .= '<td>';
				foreach(['contact_name' => 'person-vcard', 'contact_email' => 'at', 'contact_phone' => 'telephone'] as $column => $icon) {
					if($row[$column] !== NULL) {
						$h .= '<div>'.\Asset::icon($icon).'&nbsp;&nbsp;'.encode($row[$column]).'</div>';
					}
				}
			$h .= '</td>';

			$h .= '<td>';
				foreach(['street_1', 'street_2'] as $column) {
					if($row[$column] !== NULL) {
						$h .= '<div>'.encode($row[$column]).'</div>';
					}
				}
				if($row['postcode'] !== NULL or $row['city'] !== NULL) {
					$h .= '<div>'.encode(implode(' ', array_filter([$row['postcode'], $row['city']], fn(?string $value) => $value !== NULL))).'</div>';
				}
				if($row['country'] !== NULL) {
					$h .= '<div>'.encode($row['country']).'</div>';
				}
			$h .= '</td>';

			$h .= '<td>';
				$h .= $this->getPresentation([
					s("Raison sociale") => $row['legal_name'],
					s("SIRET") => $row['siret'],
					s("SIREN") => $row['siren'],
					s("TVA") => $row['vat_number'],
				]);
			$h .= '</td>';

			$h .= '<td>';
				$h .= $this->getPresentation([
					s("Client") => $row['accountNumbers']['customerAccountNumber'],
					s("Fournisseur") => $row['accountNumbers']['supplierAccountNumber'],
				]);
			$h .= '</td>';

		$h .= '</tr>';

		$messages = $this->getMessages($row);

		if($messages !== []) {

			$class = ($row['status'] === 'error') ? 'color-danger' : 'color-muted';

			$h .= '<tr>';
				$h .= '<td colspan="5">';
					$h .= '<ul class="mb-0">';
						foreach($messages as $message) {
							$h .= '<li class="'.$class.'">'.$message.'</li>';
						}
					$h .= '</ul>';
				$h .= '</td>';
			$h .= '</tr>';

		}

		return $h;

	}

	protected function getPresentation(array $values): string {

		$values = array_filter($values, fn(?string $value) => $value !== NULL);

		if($values === []) {
			return '';
		}

		$h = '<dl class="util-presentation util-presentation-1" style="grid-row-gap: 0.125rem">';
			foreach($values as $label => $value) {
				$h .= '<dt>'.$label.'</dt>';
				$h .= '<dd>'.encode($value).'</dd>';
			}
		$h .= '</dl>';

		return $h;

	}

	protected function getMessages(array $row): array {

		if($row['present'] !== NULL) {
			return [
				match($row['present']) {
					'siret' => s("Ce tiers existe déjà (même SIRET) et ne sera pas modifié."),
					'name' => s("Ce tiers existe déjà (même nom) et ne sera pas modifié."),
				}
			];
		}

		$messages = [];

		foreach($row['errors'] as $error) {

			$message = str_contains($error, '\\') ?
				\util\TextUi::error($error) :
				$this->getError($error, $row);

			if($message !== '') {
				$messages[] = $message;
			}

		}

		return $messages;

	}

	protected function getError(string $error, array $row): string {

		return match($error) {
			'nameMissing' => s("Il manque le nom du tiers."),
			'siretFormat' => s("Le SIRET se compose uniquement de 14 chiffres."),
			'sirenFormat' => s("Le SIREN doit compter 9 chiffres, une fois les espaces retirés."),
			'sirenSiret' => s("Le SIREN doit reprendre les 9 premiers chiffres du SIRET."),
			'countryUnknown' => s("Le pays « {value} » n'est pas reconnu.", encode($row['country'])),
			'customer_accountPrefix' => s("Le numéro de compte client se compose de {prefix} suivi de {min} à {max} chiffres ou lettres.", ['prefix' => ThirdParty::ACCOUNT_NUMBER_PREFIXES['customerAccountNumber']] + array_combine(['min', 'max'], ThirdParty::getAccountNumberSuffixRange('customerAccountNumber'))),
			'supplier_accountPrefix' => s("Le numéro de compte fournisseur se compose de {prefix} suivi de {min} à {max} chiffres ou lettres.", ['prefix' => ThirdParty::ACCOUNT_NUMBER_PREFIXES['supplierAccountNumber']] + array_combine(['min', 'max'], ThirdParty::getAccountNumberSuffixRange('supplierAccountNumber'))),
			'nameDuplicate' => s("Ce nom figure aussi sur une autre ligne du fichier."),
			'legalNameDuplicate' => s("Cette raison sociale figure aussi sur une autre ligne du fichier."),
			'siretDuplicate' => s("Ce SIRET figure aussi sur une autre ligne du fichier."),
			'customerAccountNumberDuplicate' => s("Ce numéro de compte client figure aussi sur une autre ligne du fichier."),
			'supplierAccountNumberDuplicate' => s("Ce numéro de compte fournisseur figure aussi sur une autre ligne du fichier."),
			'customerAccountNumberExtends', 'supplierAccountNumberExtends' => s("Ce numéro commence par celui d'un autre compte, ou en est le début, et les deux se confondraient dans la balance."),
		};

	}

	/** Les colonnes de l'import des tiers, présentées par une leçon de l'aide (`{{colonnes:…}}`). */
	public static function getImportThirdPartiesDataList(): array {

		$onlyAccrual = '<div class="util-annotation">'.s("Sert à l'engagement et à la clôture en trésorerie").'</div>';

		$list = [
			[
				s("Nom").' '.\util\FormUi::asterisk(),
				'name',
				s("Le nom du tiers, tel qu'il apparaîtra dans la liste de vos tiers. Deux lignes du fichier ne peuvent pas porter le même nom."),
				s("Coopérative du Haut-Val")
			],
			[
				s("Raison sociale"),
				'legal_name',
				s("La raison sociale du tiers. Peut être laissée vide si elle est identique au nom."),
				s("SCA Coopérative du Haut-Val")
			],
			[
				s("Numéro de SIRET"),
				'siret',
				s("Le numéro de SIRET du tiers, 14 chiffres. Les espaces sont acceptés."),
				'812 345 678 00021'
			],
			[
				s("Numéro de SIREN"),
				'siren',
				s("Le numéro de SIREN du tiers, 9 chiffres. S'il est laissé vide, il se déduit des 9 premiers chiffres du SIRET."),
				'812345678'
			],
			[
				s("Numéro de TVA"),
				'vat_number',
				s("Le numéro de TVA intracommunautaire du tiers"),
				'FR32812345678'
			],
			s("Adresse du siège"),
			[
				s("Ligne 1"),
				'street_1',
				s("La première ligne de l'adresse"),
				s("ZA des Prés")
			],
			[
				s("Ligne 2"),
				'street_2',
				s("La deuxième ligne de l'adresse"),
				s("12 rue de l'Artisanat")
			],
			[
				s("Code postal"),
				'postcode',
				s("Le code postal de l'adresse"),
				'63370'
			],
			[
				s("Ville"),
				'city',
				s("La ville de l'adresse"),
				s("Lempdes")
			],
			[
				s("Pays"),
				'country',
				s("Le pays de l'adresse, en toutes lettres. Pour connaître la liste des pays acceptés, reportez-vous au menu déroulant sur la page de modification d'un tiers."),
				s("France")
			],
			s("Contact"),
			[
				s("Nom du contact"),
				'contact_name',
				s("Le nom de votre contact chez ce tiers"),
				s("Claire Fontanel")
			],
			[
				s("E-mail"),
				'contact_email',
				s("L'adresse e-mail de votre contact"),
				'commandes@haut-val.example'
			],
			[
				s("Numéro de téléphone"),
				'contact_phone',
				s("Le numéro de téléphone de votre contact"),
				'04 65 71 00 01'
			],
			s("Numéros de compte").$onlyAccrual,
			[
				s("Compte client"),
				'customer_account',
				s("Le numéro de compte client du tiers, en entier ou sans son préfixe {value}", \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS),
				\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS.'00012'
			],
			[
				s("Compte fournisseur"),
				'supplier_account',
				s("Le numéro de compte fournisseur du tiers, en entier ou sans son préfixe {value}", \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS),
				\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS.'SEMCO'
			],
		];

		return $list;

	}

}
?>
