<?php
namespace structure;

class RoleUi {

	const VIGNETTES_MAX = 7;

	public function __construct() {

		\Asset::css('structure', 'role.css');

	}

	/**
	 * Un rôle se lit seul : une carte par rôle, ses secteurs en rangées, et dans chacun ses droits avec leur
	 * valeur. Toutes les cartes portent les mêmes secteurs dans le même ordre : deux rôles se comparent secteur
	 * contre secteur. Le sens complet de chaque droit se replie sous les cartes.
	 */
	public function getManage(Structure $eStructure, \Collection $cRole, array $rights): string {

		$h = $this->getIntro($eStructure);

		if($cRole->empty()) {
			$h .= \main\DesignUi::getBlockEmpty(s("Aucun rôle pour l'instant"));
		} else {

			$h .= '<div class="util-cards util-cards-2 util-cards-start util-list-cards mt-2">';
				foreach($cRole as $eRole) {
					$h .= $this->getCard($eStructure, $eRole, $rights);
				}
			$h .= '</div>';

		}

		$h .= $this->getRightsFold($rights);

		return $h;

	}

	/**
	 * L'encart dit ce que l'écran ne peut pas montrer, l'administrateur n'ayant pas de carte, et dans un
	 * réseau ce qu'un rôle y voit hors des formations, qu'aucune case ne règle.
	 */
	protected function getIntro(Structure $eStructure): string {

		$help = $eStructure->isCommunity() ?
			s("Un rôle décide de ce que chaque membre peut faire des formations. Celui des administrateurs n'est pas modifiable, et eux seuls administrent {the}, ses membres et ses invitations. Pour le reste, un rôle que vous ajoutez voit {the} comme un producteur.", ['the' => StructureUi::getText($eStructure, 'the')]) :
			s("Un rôle décide de ce que chaque membre de l'équipe peut faire. Celui des administrateurs ne se modifie pas, et eux seuls accèdent notamment au paramétrage de la structure, hors comptabilité, à l'équipe et aux coordonnées des clients, à l'émission des factures de vente et à la communication.");

		$h = '<div class="util-block-info">';
			$h .= \Asset::icon('info-circle', ['class' => 'util-block-icon']);
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("Les administrateurs ont tous les droits").'</div>';
				$h .= '<div class="util-block-info-help">'.$help.'</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function getCreateButton(Structure $eStructure): string {
		return '<a href="/structure/role:create?structure='.$eStructure['id'].'" class="btn btn-secondary">'.\Asset::icon('plus-circle').' '.s("Ajouter un rôle").'</a>';
	}

	protected function getCard(Structure $eStructure, Role $eRole, array $rights): string {

		// La fiche d'un rôle rend dans les pages d'une ferme : celle d'un réseau n'a que sa carte, qui en
		// montre déjà les membres et les droits.
		$name = $eStructure->isCommunity() ?
			'<span class="util-list-subject">'.encode($eRole['name']).'</span>' :
			'<a href="/structure/role:show?id='.$eRole['id'].'" class="util-list-subject">'.encode($eRole['name']).'</a>';

		// La pile suit le nom du rôle et non la phrase qui compte ses membres : celle-ci est un paragraphe
		// (`DesignUi::getDeckHeadVisual()`), et une vignette, un bloc, n'y tient pas.
		$title = $name.$this->getVignettesStack($eRole['cMember']);

		$members = ($eRole['members'] === 0) ?
			s("Personne n'a ce rôle") :
			p("{value} personne", "{value} personnes", $eRole['members']);

		$update = $eRole->acceptUpdate() ?
			'<a href="/structure/role:update?id='.$eRole['id'].'" class="btn btn-outline-primary btn-sm">'.\Asset::icon('pencil').' '.s("Modifier").'</a>' :
			'';

		$h = '<div class="util-deck">';
			$h .= \main\DesignUi::getDeckHead('person', 'settings', $title, $members, aside: $update ?: NULL);
			$h .= '<div class="util-deck-content">';
				$h .= '<dl class="util-presentation util-presentation-1">';

					// Les droits suivent l'ordre du pli dans chaque carte, accordés ou non, sous le nom et la valeur
					// que leur donne la fiche du rôle : deux cartes voisines se lisent ligne contre ligne.
					foreach($this->getProperties($rights) as [$section, $properties, $color]) {

						$h .= '<dt><span class="'.$color.'">'.$section.'</span></dt>';
						$h .= '<dd>';

							foreach($properties as $property) {

								$class = $eRole->grants($property) ? '' : ' class="util-presentation-detail color-muted"';

								$h .= '<div'.$class.'>'.self::p($property)->label.' '.self::getValue($property, $eRole[$property]).'</div>';

							}

						$h .= '</dd>';

					}

				$h .= '</dl>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les premières vignettes des membres qui portent le rôle : au-delà, elles passeraient à la ligne dans
	 * une demi-carte, et la phrase de la carte dit déjà combien ils sont. Elles se suivent sans se
	 * chevaucher, chacune devant se reconnaître, là où util-vignettes-stack les donne seulement à compter.
	 */
	protected function getVignettesStack(\Collection $cMember): string {

		if($cMember->empty()) {
			return '';
		}

		$h = '<span class="role-members">';

			$shown = 0;

			foreach($cMember as $eMember) {

				if($shown++ === self::VIGNETTES_MAX) {
					break;
				}

				$h .= \user\UserUi::getVignette($eMember['user'], '1.5rem');

			}

		$h .= '</span>';

		return $h;

	}

	/**
	 * Les membres qui portent le rôle, chacun menant à sa fiche comme sur la page de l'équipe.
	 */
	protected function getMembers(\Collection $cMember): string {

		$h = '<div class="util-vignettes mt-1">';

			foreach($cMember as $eMember) {
				$h .= \main\DesignUi::getVignette('span', \user\UserUi::getVignette($eMember['user'], '2rem'), '<a href="/structure/member:show?id='.$eMember['id'].'">'.$eMember['user']->getName().'</a>');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que permet chaque droit à chacun de ses niveaux, dont la carte ne donne que la valeur.
	 */
	protected function getRightsFold(array $rights): string {

		$table = '<div class="util-table util-table-stack role-rights">';

			$table .= '<div class="util-table-head">';
				$table .= '<div>'.s("Droit").'</div>';
				$table .= '<div>'.s("Ce qu'il permet").'</div>';
			$table .= '</div>';

			foreach($this->getProperties($rights) as [$title, $properties, $color]) {

				$table .= '<div class="util-table-title '.$color.'">'.$title.'</div>';

				foreach($properties as $property) {
					$table .= '<div class="util-table-row">';
						$table .= '<div><strong>'.self::p($property)->label.'</strong></div>';
						$table .= '<div>'.self::getDescription($property).'</div>';
					$table .= '</div>';
				}

			}

		$table .= '</div>';

		$h = \main\DesignUi::getFold('<h3>'.\main\DesignUi::getFoldHead(s("Ce que permet chaque droit")).'</h3>', $table, class: 'mt-2');

		return $h;

	}

	/**
	 * La fiche d'un rôle reprend ses droits, un secteur par carte. Un droit ne change que par
	 * le formulaire du rôle entier : les rangées se lisent sans geste. Une carte par rang : chaque droit dit
	 * ce qu'il permet sous sa valeur, en plusieurs lignes, et une demi-page au bureau lui laisserait une colonne
	 * plus étroite qu'au téléphone.
	 */
	public function getRole(Role $eRole, array $rights): string {

		$h = '<div class="util-cards util-cards-1">';

		foreach($this->getProperties($rights) as [$title, $properties, $color]) {

			$record = '<div class="util-record-main"><div class="util-record-head"><div class="util-record-identity"><h3 class="util-record-title '.$color.'">'.$title.'</h3></div></div></div>';
			$record .= '<ul class="util-record-list">';
				foreach($properties as $property) {
					$record .= \main\DesignUi::getRecordItem(
						self::p($property)->label,
						self::getValue($property, $eRole[$property]).'<div class="util-annotation util-annotation-long mt-1">'.self::getDescription($property).'</div>',
						class: 'util-record-item-wide'
					);
				}
			$record .= '</ul>';

			$h .= \main\DesignUi::getRecord($record);

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Sous le nom du rôle, ceux qui le portent plutôt que leur nombre, que la rangée montre déjà : elle
	 * prend la place du contexte de l'en-tête, alignée sur le titre et non sur le retour.
	 */
	public function getRoleTitle(Role $eRole, \Collection $cMember): string {

		return \main\DesignUi::getPageHeader(
			encode($eRole['name']),
			context: $cMember->empty() ? s("Personne n'a ce rôle") : $this->getMembers($cMember),
			back: StructureUi::urlRole($eRole['structure']),
			create: $eRole->assertUpdate() ? \main\DesignUi::getDiscLink(s("Modifier le rôle"), 'pencil', ['href' => '/structure/role:update?id='.$eRole['id']]) : ''
		);

	}

	/**
	 * Les secteurs de `RoleLib::getRights()`, chacun sous son titre et dans la couleur de son univers, la même
	 * sur la carte, la fiche, le formulaire et le pli.
	 */
	public function getProperties(array $rights): array {

		$sections = [];

		foreach($rights as $section => $properties) {
			$sections[] = [self::getSection($section), $properties, self::getSectionColor($section)];
		}

		return $sections;

	}

	public static function getSection(string $section): string {
		return match($section) {
			'production' => s("Production"),
			'commercialisation' => s("Commercialisation"),
			'management' => s("Gestion"),
			// Pas « Formations », qui est le nom de son seul droit et se lirait deux fois sur la carte.
			'learning' => s("Accompagnement"),
		};
	}

	protected static function getSectionColor(string $section): string {
		return match($section) {
			'production' => 'color-production',
			'commercialisation' => 'color-commercialisation',
			'management' => 'color-accounting',
			'learning' => 'color-primary',
		};
	}

	protected static function getValue(string $property, mixed $value): string {

		// Les formations nomment leurs niveaux d'après ce qu'ils ouvrent : l'encadrement n'est pas une
		// part du droit complet mais un autre métier (décidé le 2026-11-16).
		if($property === 'learning') {
			return match($value) {
				Role::FULL => '<span class="badge badge-success">'.s("Complet").'</span>',
				Role::LIMITED => '<span class="badge badge-success badge-outline">'.s("Encadrement").'</span>',
				Role::DENIED => '<span class="badge badge-off">'.s("Aucun").'</span>',
			};
		}

		return match($value) {

			// Un accès restreint est accordé : il prend la teinte d'« Intégral », au contour, pour ne pas se lire comme « Non ».
			Role::LIMITED => '<span class="badge badge-success badge-outline">'.s("Restreint").'</span>',
			Role::FULL => '<span class="badge badge-success">'.s("Intégral").'</span>',

			TRUE => '<span class="badge badge-success">'.s("Oui").'</span>',
			FALSE, Role::DENIED => '<span class="badge badge-off">'.s("Non").'</span>',

		};
	}

	/**
	 * Ce que permet un droit, sous sa case dans le formulaire du rôle (`labelAfter`), sous sa valeur sur la fiche
	 * du rôle, et dans le pli de la page des rôles.
	 */
	public static function getDescription(string $property): string {

		return match($property) {

			'planning' => '<ul class="mb-0">'.
				'<li>'.s("<u>Accès restreint</u> : consulter l'intégralité du planning et saisir uniquement son temps de travail et commenter les interventions").'</li>'.
				'<li>'.s("<u>Accès intégral</u> : consulter et modifier l'intégralité du planning").'</li>'.
			'</ul>',
			'selling' => s("Consulter les pages sur la commercialisation, gérer le stock, manipuler les bons de livraison et modifier les ventes, les boutiques en ligne et les clients"),
			'productionObserve' => s("Consulter sans modifier les pages relatives aux cultures"),
			'productionAnalyze' => s("Consulter les pages d'analyse de la production et le prévisionnel financier"),
			'commercialisationAnalyze' => s("Consulter les pages d'analyse de la commercialisation à l'exception de celles mentionnant vos clients"),
			'accountingProof' => s("Déposer des justificatifs et retrouver les siens dans « Mes justificatifs ». Accès automatique en cas de droits actifs sur la comptabilité."),
			'accountingAnalyze' => s("Consulter la synthèse comptable et ses documents : bilan, compte de résultat, soldes intermédiaires de gestion, archives, fichier FEC et attestation, ainsi que les analyses financières. Ne donne accès ni à la saisie, ni aux déclarations de TVA, ni à la tenue des exercices."),
			'accounting' => '<ul class="mb-0">'.
				'<li>'.s("L'<u>accès restreint</u> permet de consulter sans les modifier les pages de la facturation électronique, la banque, les cahiers de caisse et la comptabilité").'</li>'.
				'<li>'.s("L'<u>accès intégral</u> permet de consulter et de tenir la comptabilité, de saisir les écritures, les cahiers de caisse et les rapprochements bancaires").'</li>'.
			'</ul>',
			'learning' => '<ul class="mb-0">'.
				'<li>'.s("<u>Complet</u> permet d'écrire les formations, leur contenu et leurs dates, et de gérer les inscriptions").'</li>'.
				'<li>'.s("<u>Encadrement</u> permet de s'ajouter aux encadrants d'une formation et, sur celles qu'on encadre, de consulter les inscrits, d'imprimer la feuille d'émargement, de pointer les présents, de modifier et d'envoyer le lien de la visio, et d'animer une date").'</li>'.
			'</ul>',

		};

	}

	public function create(Role $eRole, array $rights): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/role:doCreate');

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eRole['structure']);

			$h .= $this->getWrite($form, $eRole, $rights);

			$h .= $form->group(
				content: $form->submit(s("Ajouter"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-role-create',
			title: s("Ajouter un rôle"),
			body: $h
		);

	}

	public function update(Role $eRole, array $rights): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/role:doUpdate');

			$h .= $form->hidden('id', $eRole['id']);
			$h .= $this->getWrite($form, $eRole, $rights);

			$submit = \main\DesignUi::getActionBar(
				$form->submit(s("Enregistrer")),
				'<a data-ajax="/structure/role:doDelete" class="btn btn-outline-primary" post-id="'.$eRole['id'].'" data-confirm="'.s("Ce rôle sera supprimé et ne pourra plus être attribué à votre équipe, voulez-vous continuer ?").'">'.s("Supprimer ce rôle").'</a>'
			);

			$h .= $form->group(
				content: $submit
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-role-update',
			title: s("Modifier un rôle"),
			body: $h
		);

	}

	public function getWrite(\util\FormUi $form, Role $eRole, array $rights): string {

		$h = $form->dynamicGroups($eRole, ['name*']);

		$h .= '<h2 class="mt-2">'.s("Quels accès pour ce rôle ?").'</h2>';

		foreach($this->getProperties($rights) as [$title, $properties, $color]) {

			$h .= '<div class="util-block">';
				$h .= $form->group(content: '<h3 class="'.$color.'">'.$title.'</h3>');
				$h .= $form->dynamicGroups($eRole, $properties);
			$h .= '</div>';

		}

		return $h;

	}


	/**
	 * Ce que chaque rôle fixe d'un réseau permet, à l'infinitif pour suivre « pour », sous son nom dans
	 * le choix du rôle d'une invitation, sur la page de l'invitation et à l'accueil qui suit son
	 * acceptation. Chaque phrase dit ce que le rôle ouvre, hors de l'inscription par la page publique du
	 * réseau, ouverte à tout compte, et `learning/test/RoleNetworkPurpose.t.php` joue chaque rôle sur ce
	 * qu'elle dit et sur ce qu'elle tait.
	 * NULL hors d'un réseau, et pour un rôle que le réseau a créé : ses droits sont ce que le réseau en
	 * a fait.
	 */
	public static function getNetworkPurpose(Structure $eStructure, Role $eRole): ?string {

		if($eStructure->isNetwork() === FALSE) {
			return NULL;
		}

		$eRole->expects(['fqn']);

		return match($eRole['fqn']) {
			'admin' => s("inviter et retirer des membres, modifier le profil {of}, et tout ce que fait un conseiller", ['of' => StructureUi::getText($eStructure, 'of')]),
			'advisor' => s("tenir l'annuaire {of} et accompagner ses structures, créer les formations et leurs dates, et gérer leurs inscriptions", ['of' => StructureUi::getText($eStructure, 'of')]),
			'supervisor' => s("animer les formations confiées, en consulter les inscrits et pointer les présents"),
			'member' => s("partager une structure avec {the} et retrouver les formations qu'il propose à ses membres", ['the' => StructureUi::getText($eStructure, 'the')]),
			default => NULL
		};

	}

	public static function getEducationAdmin(): string {
		return s("Formateur");
	}

	public static function getDefaultTemporary(): string {
		return s("Saisonnier");
	}

	public static function getDefaultPermanent(): string {
		return s("Salarié");
	}

	public static function getDefaultObserverProduction(): string {
		return s("Observateur");
	}

	public static function getDefaultAccountant(): string {
		return s("Comptable");
	}

	public static function getFqn(string $fqn, int $number = 1): string {
		return match($fqn) {
			'admin' => p("Administrateur", "Administrateurs", $number),
			'ghost' => p("Sans compte", "Sans compte", $number),
			// « Membre » nommait deux portées sur le même écran : le rail dit « Membres » pour
			// tout le monde — producteurs, administrateurs, conseillers —, la section ne range
			// que les adhérents. Le rail a raison, c'est la section qui se renomme.
			'member' => p("Producteur", "Producteurs", $number),
			'producer' => p("Producteur", "Producteurs", $number),
			'referent' => p("Référent", "Référents", $number),
			'advisor' => p("Conseiller", "Conseillers", $number),
			'supervisor' => p("Encadrant", "Encadrants", $number),
			'student' => p("Étudiant", "Étudiants", $number),
		};
	}

	public static function p(string $property): \PropertyDescriber {

		$d = Role::model()->describer($property, [
			'name' => s("Nom du rôle"),
			'planning' => s("Planning"),
			'selling' => s("Gestion des ventes"),
			'productionAnalyze' => s("Analyse de la production"),
			'productionObserve' => s("Consultation des cultures"),
			'commercialisationAnalyze' => s("Analyse des ventes"),
			'accounting' => s("Comptabilité"),
			'accountingProof' => s("Dépôt de pièces justificatives"),
			'accountingAnalyze' => s("Analyse comptable"),
			'learning' => s("Formations"),
		]);

		$production = '<span class="badge badge-production">'.\Asset::icon('leaf').' '.s("Production").'</span>';
		$productionPlanning = '<span class="badge badge-production">'.\Asset::icon('calendar3').' '.s("Planning").'</span>';
		$productionCrops = '<span class="badge badge-production">'.\Asset::icon('journals').' '.s("Cultures").'</span>';
		$productionAnalyze = '<span class="badge badge-production">'.\Asset::icon('bar-chart').' '.s("Analyse").'</span>';

		$commercialisation = '<span class="badge badge-commercialisation">'.\Asset::icon('basket').' '.s("Vente").'</span>';
		$commercialisationSales = '<span class="badge badge-commercialisation">'.\Asset::icon('wallet').' '.s("Commercialisation").'</span>';
		$commercialisationAnalyze = '<span class="badge badge-commercialisation">'.\Asset::icon('bar-chart').' '.s("Analyse").'</span>';

		$accounting = '<span class="badge badge-accounting">'.\Asset::icon('piggy-bank').' '.s("Gestion").'</span>';
		$accountingProof = '<span class="badge badge-accounting">'.\Asset::icon('paperclip').' '.s("Justificatifs").'</span>';
		$accountingAnalyze = '<span class="badge badge-accounting">'.\Asset::icon('bar-chart').' '.s("Analyse").'</span>';

		$learning = '<span class="badge badge-primary">'.\Asset::icon('mortarboard-fill').' '.s("Formations").'</span>';

		switch($property) {

			case 'planning' :

				$d->values = [
					Role::LIMITED => \Asset::icon('exclamation-circle').' '.s("Accès restreint"),
					Role::FULL => \Asset::icon('check-circle').' '.s("Accès intégral"),
					Role::DENIED => \Asset::icon('x-circle').' '.s("Accès interdit")
				];

				$d->labelAfter = '<div>'.$production.' '.\Asset::icon('chevron-right').' '.$productionPlanning.'</div>';
				$d->labelAfter .= \util\FormUi::info(self::getDescription($property));

				break;

			case 'selling' :

				$d->field = 'yesNo';
				$d->labelAfter = '<div>'.$commercialisation.' '.\Asset::icon('chevron-right').' '.$commercialisationSales.'</div>';
				$d->labelAfter .= \util\FormUi::info(self::getDescription($property));
				break;

			case 'productionObserve' :
				$d->field = 'yesNo';
				$d->labelAfter = '<div>'.$production.' '.\Asset::icon('chevron-right').' '.$productionCrops.'</div>';
				$d->labelAfter .= \util\FormUi::info(self::getDescription($property));
				break;

			case 'productionAnalyze' :
				$d->field = 'yesNo';
				$d->labelAfter = '<div>'.$production.' '.\Asset::icon('chevron-right').' '.$productionAnalyze.'</div>';
				$d->labelAfter .= \util\FormUi::info(self::getDescription($property));
				break;

			case 'commercialisationAnalyze' :
				$d->field = 'yesNo';
				$d->labelAfter = '<div>'.$commercialisation.' '.\Asset::icon('chevron-right').' '.$commercialisationAnalyze.'</div>';
				$d->labelAfter .= \util\FormUi::info(self::getDescription($property));
				break;

			case 'accountingProof' :
				$d->field = 'yesNo';
				$d->labelAfter = '<div>'.$accounting.' '.\Asset::icon('chevron-right').' '.$accountingProof.'</div>';
				$d->labelAfter .= \util\FormUi::info(self::getDescription($property));
				break;

			case 'accountingAnalyze' :
				$d->field = 'yesNo';
				$d->labelAfter = '<div>'.$accounting.' '.\Asset::icon('chevron-right').' '.$accountingAnalyze.'</div>';
				$d->labelAfter .= \util\FormUi::info(self::getDescription($property));
				break;

			case 'accounting' :

				$d->values = [
					Role::LIMITED => \Asset::icon('exclamation-circle').' '.s("Accès restreint"),
					Role::FULL => \Asset::icon('check-circle').' '.s("Accès intégral"),
					Role::DENIED => \Asset::icon('x-circle').' '.s("Accès interdit")
				];

				$d->labelAfter = '<div>'.$accounting.'</div>'.\util\FormUi::info(self::getDescription($property));

				break;

			case 'learning' :

				$d->values = [
					Role::FULL => \Asset::icon('check-circle').' '.s("Complet"),
					Role::LIMITED => \Asset::icon('exclamation-circle').' '.s("Encadrement"),
					Role::DENIED => \Asset::icon('x-circle').' '.s("Aucun")
				];

				$d->labelAfter = '<div>'.$learning.'</div>'.\util\FormUi::info(self::getDescription($property));

				break;

		}

		return $d;

	}

}
