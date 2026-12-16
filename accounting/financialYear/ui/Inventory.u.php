<?php
namespace financialYear;

/**
 * L'écran d'inventaire des stocks.
 *
 * Une ligne par compte de stock, la valeur portée au bilan à gauche, celle qui vient d'être comptée
 * à droite. Rien d'autre : le détail par article reste dans le tableur de l'utilisateur, que le
 * justificatif fiscal l'oblige de toute façon à conserver.
 */
class InventoryUi {

	public function __construct() {

		\Asset::css('financialYear', 'financialYear.css');
		\Asset::js('financialYear', 'inventory.js');

	}

	public function getTitle(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		return \main\DesignUi::getPageHeader(
			s("Inventaire des stocks {year}", ['year' => FinancialYearUi::getYear($eFinancialYear)]),
			back: \structure\StructureUi::urlConnected('/financialYear/:close', $eStructure).'&id='.$eFinancialYear['id']
		);

	}

	public function index(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $lines, array $addableAccounts, FinancialYear $eFinancialYearPrevious = new FinancialYear()): string {

		if($lines === [] and $addableAccounts === []) {
			return $this->getEmpty();
		}

		$form = new \util\FormUi();

		$content = '<p>'.s("Indiquez pour chaque compte ce que vous avez compté au {date}, au prix payé pour ce que vous avez acheté et au coût de production pour ce que vous avez produit. L'enregistrement passe les écritures pour vous : l'annulation de ce que porte le compte aujourd'hui, puis la constatation de ce que vous venez de compter.", [
			'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
		]).'</p>';
		$content .= '<p>'.s("Un compte laissé vide n'est pas inventorié et reste tel quel. Pour ramener un stock épuisé à zéro, saisissez 0.").'</p>';

		$h = \main\DesignUi::getStartPoster(
			title: s("Comment fonctionne l'inventaire"),
			content: $content
		);

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/inventory:doUpdateCollection', $eStructure), ['id' => 'account-inventory', 'autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eFinancialYear['id']);

			$h .= '<div class="stick-sm util-overflow-sm">';

				$h .= '<table class="tr-even tr-hover">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Compte").'</th>';
							$h .= '<th class="text-end">'.s("Solde actuel du compte").'</th>';
							$h .= '<th class="text-end">'.s("Compté au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]).'</th>';
							$h .= '<th>'.s("Contrepartie").'</th>';
							$h .= '<th></th>';
						$h .= '</tr>';
					$h .= '</thead>';

					foreach($lines as $accountLabel => $line) {
						$h .= $this->getLine($eStructure, $eFinancialYear, $form, (string)$accountLabel, $line);
					}

					$h .= $this->getAddLine($form);

				$h .= '</table>';

			$h .= '</div>';

			$h .= $this->getRowTemplate($form);

			// Masqué tant qu'aucun compte n'est choisi, et pour la même raison que la contrepartie :
			// sans compte, il n'y a rien à ajouter. Enregistrer sans passer par lui reste possible,
			// le serveur lit aussi la ligne restée en cours de saisie.
			$h .= '<div class="mt-1 financial-year-actions">';
				$h .= $form->submit(s("Enregistrer l'inventaire et créer les écritures"), ['class' => 'btn btn-primary btn-lg']);
				$h .= '<a class="btn btn-outline-primary hide" data-inventory-add onclick="FinancialYearInventory.addRow()">'.s("Ajouter un compte de stock").'</a>';
			$h .= '</div>';

		$h .= $form->close();

		$h .= $this->getFile($eStructure, $eFinancialYear, $eFinancialYearPrevious);

		return $h;

	}

	/**
	 * La pièce jointe du comptage.
	 *
	 * Un seul fichier pour tout l'exercice : les exploitants tiennent un tableau unique pour toutes
	 * leurs catégories, et le découper par compte reviendrait à leur imposer la structure de la base
	 * de données. Aucun format n'est imposé non plus, le logiciel ne l'ouvrant jamais.
	 */
	private function getFile(\structure\Structure $eStructure, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious): string {

		\Asset::js('financialYear', 'inventory.js');

		$form = new \util\FormUi();

		$eFile = $eFinancialYear['eFile'] ?? new File();
		$eFilePrevious = $eFinancialYearPrevious['eFile'] ?? new File();

		// Pas d'encadré : le tableau au-dessus n'en a pas, et deux traitements visuels différents
		// feraient lire deux écrans là où il n'y en a qu'un.
		$h = '<h3 class="mt-2">'.s("Votre feuille de comptage").'</h3>';

			$h .= '<p>'.s("Le détail de votre comptage (quantités, prix unitaires) reste dans votre tableur. Joignez-le ici : {siteName} le conserve avec l'exercice comme justificatif et pour que vous puissiez repartir des mêmes bases l'an prochain.").'</p>';

			// La feuille de l'an dernier, tant que celle de cette année n'est pas déposée : c'est
			// d'elle qu'on repart pour recompter les mêmes choses, et sans ce rappel il faudrait
			// aller la rechercher sur l'exercice précédent.
			if($eFile->empty() and $eFilePrevious->notEmpty()) {

				$urlPrevious = \structure\StructureUi::urlConnected('/financialYear/inventory:downloadFile', $eStructure).'&id='.$eFinancialYearPrevious['id'];

				$h .= '<p class="mt-1">'.s("Votre feuille de {year} : {link}", [
					'year' => FinancialYearUi::getYear($eFinancialYearPrevious),
					'link' => '<a href="'.$urlPrevious.'" data-ajax-download data-waiter>'.encode($eFilePrevious['name']).'</a>',
				]).'</p>';

			}

			if($eFile->notEmpty()) {

				$url = \structure\StructureUi::urlConnected('/financialYear/inventory:downloadFile', $eStructure).'&id='.$eFinancialYear['id'];

				$h .= \main\DesignUi::getActionBar(
					'<a href="'.$url.'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('download').' '.encode($eFile['name'] ?? s("Télécharger")).'</a>',
					new \util\FormUi()->button(
						\Asset::icon('trash').' '.s("Supprimer"),
						[
							'class' => 'btn btn-outline-primary',
							'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/inventory:doDeleteFile', $eStructure),
							'post-id' => $eFinancialYear['id'],
							'data-confirm' => s("Voulez-vous supprimer cette feuille de comptage ?"),
						]
					),
					'mt-1'
				);

			}

			// Envoi classique et non ajax, comme l'import OFX : binary => TRUE pose l'enctype
			// multipart, et le fichier part dès qu'il est choisi. Un second bouton « Envoyer »
			// ferait croire qu'on peut choisir sans envoyer, alors qu'il n'y a rien d'autre à
			// saisir dans ce formulaire.
			$h .= $form->openUrl(\structure\StructureUi::urlConnected('/financialYear/inventory:doFile', $eStructure), ['id' => 'account-inventory-file', 'binary' => TRUE, 'method' => 'post']);

				$h .= $form->hidden('structure', $eStructure['id']);
				$h .= $form->hidden('id', $eFinancialYear['id']);

				$h .= '<div class="mt-1">';
					$h .= $form->file('inventoryFile', ['class' => 'hide', 'onchange' => 'FinancialYearInventory.uploadFile(this);']);
					$h .= '<label id="label-inventory-file" class="btn btn-outline-primary" data-waiter="'.s("Envoi en cours...").'" onclick="FinancialYearInventory.chooseFile();">';
						$h .= $eFile->empty() ? s("Choisir un fichier") : s("Remplacer le fichier");
					$h .= '</label>';
				$h .= '</div>';

			$h .= $form->close();

		return $h;

	}

	private function getLine(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \util\FormUi $form, string $accountLabel, array $line): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		// La classe du plan, et non le compte à huit chiffres : c'est sur elle que porte la recherche
		// de comptes, donc c'est elle qu'il faut lui donner à écarter.
		$h = '<tr '.attr('data-inventory-class', $line['eAccount']->notEmpty() ? $line['eAccount']['class'] : $accountLabel).'>';

			$h .= '<td>';
				$h .= '<a href="'.$urlJournal.'/grand-livre?accountLabel='.$accountLabel.'">'.encode($accountLabel).'</a>';
				if($line['description'] !== NULL) {
					$h .= '<br /><span class="color-muted">'.encode($line['description']).'</span>';
				}
			$h .= '</td>';

			// Le solde d'aujourd'hui n'est pas une donnée neutre : c'est exactement le montant que
			// l'enregistrement va annuler, et le voir à côté de ce qu'on saisit est ce qui permet de
			// se rendre compte qu'on s'est trompé d'un facteur dix.
			$h .= '<td class="text-end t-highlight">';
				$h .= \util\TextUi::money($line['current']);
			$h .= '</td>';

			$h .= '<td class="text-end">';
				$h .= '<div class="financial-year-amount" data-wrapper="value['.$accountLabel.']">';
					$h .= $form->inputGroup(
						$form->number('value['.$accountLabel.']', $line['value'], [
							'step' => '0.01',
							'min' => 0,
							'class' => 'text-end',
						]).
						$form->unit(s("€"))
					);
				$h .= '</div>';
			$h .= '</td>';

			$h .= '<td>';
				$h .= '<div class="financial-year-inventory-variation" data-wrapper="variationAccountLabel['.$accountLabel.']">';
					$h .= $form->dynamicField($line['eInventory'], 'variationAccountLabel['.$accountLabel.']', function($d) use ($line) {
						$d->label = NULL;
						$d->autocompleteBody = ['classPrefix' => $line['variationClass']];
						// L'autocomplétion se pré-remplit avec un élément, pas avec un numéro : c'est
						// lui qui porte le libellé affiché dans le champ.
						$d->autocompleteDefault = fn() => $line['eAccountVariation'];
					});
				$h .= '</div>';
			$h .= '</td>';

			// Retirer une ligne enregistrée supprime ses écritures avec elle : le compte revient à ce
			// qu'il portait avant le comptage. Mettre 0 n'aurait pas le même sens — c'est un stock
			// épuisé, pas un inventaire qu'on n'a jamais fait.
			$h .= '<td class="text-end">';

				if($line['eInventory']->notEmpty()) {

					$h .= '<a class="btn btn-only-icon btn-outline-primary" '.attrs([
						'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/inventory:doDelete', $eStructure),
						'post-id' => $line['eInventory']['id'],
						'data-confirm' => s("Retirer ce compte de votre inventaire et supprimer ses écritures de stock ?"),
					]).'>'.\Asset::icon('x-lg').'</a>';

				}

			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Une structure qui n'a jamais mouvementé de compte de classe 3 n'a rien à inventorier ici, et
	 * c'est le cas le plus fréquent : le micro-BA n'a pas de bilan. On le dit plutôt que de montrer
	 * un tableau vide, qui laisserait croire à une panne.
	 */
	private function getEmpty(): string {

		return \main\DesignUi::getBlockEmpty(
			s("Rien à inventorier"),
			s("Votre plan comptable ne comporte aucun compte de stock. Si vous détenez des stocks, ajoutez d'abord le compte de classe 3 qui leur correspond à votre plan comptable.")
		);

	}

	/**
	 * La ligne d'ajout, en pied de tableau.
	 *
	 * Un seul compte à la fois, et c'est assez : l'inventaire se fait une fois l'an, et le compte
	 * ajouté rejoint le tableau dès l'enregistrement. Un formulaire capable d'en ajouter plusieurs
	 * d'un coup demanderait du JavaScript pour une situation qui ne se présente qu'à la première
	 * année de tenue d'un stock.
	 */
	private function getAddLine(\util\FormUi $form): string {

		$h = '<tr>';

			$h .= '<td>';
				$h .= '<div data-wrapper="accountLabel">';
					$h .= $form->dynamicField(new Inventory(), 'accountLabel', function($d) {
						$d->label = NULL;
					});
				$h .= '</div>';
			$h .= '</td>';

			// Un compte qu'on ajoute n'a rien porté : son solde est zéro. Écrit par le JS en même
			// temps que la contrepartie, et pas avant : tant qu'aucun compte n'est choisi, un
			// « 0,00 € » posé d'avance se lirait comme le solde d'un compte qui n'existe pas.
			$h .= '<td class="text-end t-highlight" data-inventory-balance '.attr('data-balance', \util\TextUi::money(0)).'></td>';

			$h .= '<td class="text-end">';
				$h .= '<div class="financial-year-amount" data-wrapper="newValue">';
					$h .= $form->inputGroup(
						$form->number('newValue', NULL, [
							'step' => '0.01',
							'min' => 0,
							'class' => 'text-end',
						]).
						$form->unit(s("€"))
					);
				$h .= '</div>';
			$h .= '</td>';

			// Le filtre et la valeur sont posés par le JS dès qu'un compte de stock est choisi : la
			// famille de contrepartie se déduit de son numéro, et elle ne peut donc pas être connue
			// au rendu. La notation [new] évite de heurter le tableau variationAccountLabel[<compte>]
			// des lignes du dessus, qui est une autre clé de $_POST.
			$h .= '<td data-inventory-variation '.attrs([
				'data-purchased-classes' => join(',', InventoryLib::PURCHASED_STOCK_CLASSES),
				'data-produced-classes' => join(',', InventoryLib::PRODUCED_STOCK_CLASSES),
				'data-variation-supplies' => \account\AccountSetting::STOCK_VARIATION_SUPPLIES_CLASS,
				'data-variation-products' => \account\AccountSetting::STOCK_VARIATION_PRODUCTS_CLASS,
				'data-account-label-size' => \account\AccountLabelLib::ACCOUNT_LABEL_SIZE,
			]).'>';
				// Masqué tant qu'aucun compte de stock n'est choisi : sans compte, la famille de
				// contrepartie est inconnue, le champ n'est donc filtré par rien et accepterait
				// n'importe quel compte du plan. Le JS le révèle au moment du choix.
				$h .= '<div class="financial-year-inventory-variation hide" data-wrapper="variationAccountLabel[new]">';
					$h .= $form->dynamicField(new Inventory(), 'variationAccountLabel[new]', function($d) {
						$d->label = NULL;
						$d->placeholder = s("Choisissez d'abord un compte");
						// Les trois phrases voyagent en attribut plutôt que dans le JS : un texte
						// affiché appartient au PHP, qui seul sait le traduire. Trois phrases
						// entières et non un gabarit à trous : s() résout {value} au rendu, et un
						// gabarit qui lui échapperait afficherait « value par défaut ».
						$d->attributes['data-inventory-placeholder'] = s("Choisissez d'abord un compte");
						$d->attributes['data-inventory-placeholder-supplies'] = s("{value} par défaut", \account\AccountSetting::STOCK_VARIATION_SUPPLIES_CLASS);
						$d->attributes['data-inventory-placeholder-products'] = s("{value} par défaut", \account\AccountSetting::STOCK_VARIATION_PRODUCTS_CLASS);
					});
				$h .= '</div>';
			$h .= '</td>';

			$h .= '<td></td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le gabarit d'une ligne qu'on vient d'ajouter, sans quitter l'écran.
	 *
	 * Le compte de stock et la contrepartie y sont figés : ce sont deux autocomplétions, et les
	 * recréer en JavaScript reviendrait à refabriquer l'état interne d'un composant du framework.
	 * Ils se corrigent en retirant la ligne, ce qui suffit pour une saisie annuelle. Le montant, lui,
	 * reste modifiable : c'est là que se font les fautes de frappe.
	 *
	 * Tout le markup vient du PHP et non du JavaScript, qui ne fait que substituer le numéro de
	 * compte et poser deux libellés en texte.
	 */
	private function getRowTemplate(\util\FormUi $form): string {

		$h = '<template id="account-inventory-template">';

			$h .= '<tr data-inventory-row="__account__" data-inventory-class="__class__">';

				$h .= '<td>';
					$h .= '<span>__account__</span>';
					$h .= '<br /><span class="color-muted" data-inventory-description></span>';
				$h .= '</td>';

				// Un compte qu'on ajoute n'a rien porté : il n'y a rien à annuler.
				$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(0).'</td>';

				$h .= '<td class="text-end">';
					$h .= '<div class="financial-year-amount" data-wrapper="value[__account__]">';
						$h .= $form->inputGroup(
							$form->number('value[__account__]', NULL, [
								'step' => '0.01',
								'min' => 0,
								'class' => 'text-end',
							]).
							$form->unit(s("€"))
						);
					$h .= '</div>';
				$h .= '</td>';

				$h .= '<td data-wrapper="variationAccountLabel[__account__]">';
					$h .= '<span data-inventory-variation-label></span>';
					$h .= $form->hidden('variationAccountLabel[__account__]', '');
				$h .= '</td>';

				$h .= '<td class="text-end">';
					$h .= '<a class="btn btn-only-icon btn-outline-primary" onclick="FinancialYearInventory.removeRow(this)">'.\Asset::icon('x-lg').'</a>';
				$h .= '</td>';

			$h .= '</tr>';

		$h .= '</template>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Inventory::model()->describer($property, [
			'accountLabel' => s("Compte de stock"),
			'variationAccountLabel' => s("Contrepartie"),
			'value' => s("Valeur comptée"),
		]);

		switch($property) {

			// Le filtre de classe est posé ligne par ligne par getLine() : il vaut 603 ou 713 selon
			// que le stock a été acheté ou produit, ce que le describer ne peut pas savoir seul.
			case 'variationAccountLabel':
				// Le prepend de query() n'est pas décoratif : FormUi ne construit l'input-group qui
				// aligne le champ et son bouton d'effacement que si un prepend ou un append existe.
				// Le retirer laissait les deux empilés l'un sous l'autre.
				new \account\AccountUi()->query($d, \structure\Structure::getConnected());
				break;

			// Le plan agricole compte une cinquantaine de comptes de classe 3, hiérarchisés sur
			// cinq niveaux : une liste déroulante y noie le compte cherché. L'autocomplétion du
			// produit sait déjà les chercher par numéro comme par libellé.
			case 'accountLabel':
				$d->autocompleteBody = [
					'classPrefix' => \account\AccountSetting::STOCK_GENERAL_CLASS,
					'classPrefixExclude' => \account\AccountSetting::STOCK_DEPRECIATION_CLASS,
				];
				new \account\AccountUi()->query($d, \structure\Structure::getConnected());
				$d->placeholder = s("Ajouter un compte de stock…");
				break;

		}

		return $d;

	}

}
?>
