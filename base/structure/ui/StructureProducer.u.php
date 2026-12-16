<?php
namespace structure;

class StructureProducerUi implements StructureCommonUi {

	/** L'adresse du panneau de la création, qui garde l'invitation et la recherche d'aides d'où elle part. */
	public static function urlCreate(Structure $eStructure, ?string $producerType = NULL): string {
		return self::buildUrlCreate('/demarrer/ferme', $eStructure, ['producerType' => $producerType]);
	}

	/** L'accueil qui rouvre le panneau de la création par-dessus (`getCreateOpened()`). */
	public static function urlCreateOpened(Structure $eStructure): string {
		return self::buildUrlCreate('/', $eStructure, ['structureCreate' => '1', 'producerType' => $eStructure['producerType']]);
	}

	private static function buildUrlCreate(string $path, Structure $eStructure, array $parameters): string {

		$parameters += [
			'inviteKey' => $eStructure['inviteKey'],
			'aidQuery' => $eStructure['aidQuery'],
		];

		$query = http_build_query(array_filter($parameters, fn(?string $value) => $value !== NULL));

		return $path.($query === '' ? '' : '?'.$query);

	}

	/**
	 * Le panneau de la création que l'adresse de l'accueil demande ouvert, rouvert par-dessus. Les
	 * arguments quittent la barre avant que le panneau y pose la sienne : la fermeture rend l'accueil seul.
	 */
	public function getCreateOpened(Structure $eStructure): string {

		$arguments = ['structureCreate', 'producerType', 'inviteKey', 'aidQuery'];
		$remove = implode(' ', array_map(fn(string $argument) => 'history.removeArgument("'.$argument.'");', $arguments));

		// Le choix du profil d'une première structure est l'accueil lui-même : seules les informations s'y
		// ouvrent par-dessus.
		if($eStructure['isFirst'] and $eStructure['producerType'] === NULL) {
			return '<div '.attr('onrender', $remove).'></div>';
		}

		return '<div '.attr('onrender', $remove.' new Ajax.Navigation(this).url("'.self::urlCreate($eStructure, $eStructure['producerType']).'").fetch()').'></div>';

	}

	/**
	 * La création d'une structure de producteur, une question par étape : le profil, puis les
	 * informations qui la créent. Les ateliers et « Par quoi démarrer » suivent sur les pages de la
	 * structure créée, et la barre en compte les segments. Seul le segment courant s'allume tant que la
	 * structure n'existe pas : un segment clair dit une étape enregistrée, et rien ne l'est avant
	 * « Créer ma structure ».
	 * Le profil d'une première structure se choisit sur l'accueil, et les informations s'ouvrent dans un
	 * panneau dont la croix y ramène. Une structure de plus fait tout le parcours dans le panneau.
	 * Planche « dashboard-169-arrivee-v3 » (piste « Une question à la fois », validée le 14/11/2026).
	 */
	public function getCreate(Structure $eStructure): string {

		\Asset::css('main', 'onboarding.css');
		\Asset::js('structure', 'create.js');
		\Asset::css('structure', 'structure.css');

		$title = ($eStructure['firstName'] === NULL) ?
			s("Créons votre structure sur {siteName}.") :
			s("{firstName}, créons votre structure sur {siteName}.", ['firstName' => encode($eStructure['firstName'])]);

		$h = '<div class="onboarding">';

			$h .= '<div class="onboarding-panel onboarding-panel-plain onboarding-panel-question onboarding-narrow">';
				$h .= '<div class="onboarding-steps">';
					$h .= self::getCreateProgress($eStructure['aidQuery'], 1);
					$h .= '<div class="onboarding-step is-current">';
						$h .= '<h2>'.$title.'</h2>';
						$h .= StructureUi::getProducerTypeDecks($eStructure);
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</div>';

			$h .= $this->getCreateOthers($eStructure);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau de la création : le profil quand l'adresse n'en porte pas, les informations sinon. Une
	 * structure de plus revient au profil par la flèche du panneau ; une première le retrouve sous le
	 * panneau, sur l'accueil.
	 */
	public function create(Structure $eStructure): \Panel {

		\Asset::css('main', 'onboarding.css');
		\Asset::css('structure', 'structure.css');

		$progress = fn(int $current) => '<div class="mb-2">'.self::getCreateProgress($eStructure['aidQuery'], $current).'</div>';

		if($eStructure['producerType'] === NULL) {

			return new \Panel(
				id: 'panel-structure-create',
				width: \Panel::SHORT,
				title: s("Quelle structure créez-vous ?"),
				body: $progress(1).StructureUi::getProducerTypeDecks($eStructure)
			);

		}

		return new \Panel(
			id: 'panel-structure-create',
			width: \Panel::SHORT,
			back: $eStructure['isFirst'] ? NULL : self::urlCreate($eStructure),
			title: s("Quelques informations"),
			body: $progress(2).$this->getCreateInformations($eStructure)
		);

	}

	/**
	 * Une barre sans libellé, un segment par étape jusqu'à « Par quoi démarrer » : le profil, les
	 * informations, les ateliers. Une création venue de l'outil des aides y retourne après les
	 * ateliers, et sa barre s'arrête à eux. La structure se crée en quittant les informations : au-delà,
	 * les segments passés disent des étapes enregistrées.
	 */
	public static function getCreateProgress(?string $aidQuery, int $current): string {

		$steps = ($aidQuery === NULL) ? 4 : 3;

		$h = '<div class="onboarding-progress">';
			$h .= '<div class="onboarding-stepper">';
				for($step = 1; $step <= $steps; $step++) {

					if($step === $current) {
						$h .= '<span class="is-current"></span>';
					} else if($step < $current and $current > 2) {
						$h .= '<span class="is-done"></span>';
					} else {
						$h .= '<span></span>';
					}

				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	private function getCreateInformations(Structure $eStructure): string {

		// Dans la colonne étroite du panneau, un libellé à côté de son champ se replie sur deux lignes.
		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax('/structure/structure:doCreate', ['id' => 'structure-create', 'autocomplete' => 'off']);
			$h .= $this->getCreateForm($form, $eStructure);
		$h .= $form->close();

		return $h;

	}

	public function getCreateForm(\util\FormUi $form, Structure $eStructure): string {

		// Un étudiant ou un projet d'installation parle de sa ferme, les autres profils de leur structure.
		$isFarm = match($eStructure['producerType']) {
			Structure::LEARNER, Structure::INSTALLATION => TRUE,
			Structure::REAL, Structure::TEST => FALSE,
		};
		$wording = fn(string $farm, string $structure) => $isFarm ? $farm : $structure;

		// Une structure d'étudiant n'a pas d'activité à dater.
		$properties = match($eStructure['producerType']) {
			Structure::LEARNER => ['name*', 'legalEmail*', 'legalCountry'],
			Structure::REAL, Structure::TEST, Structure::INSTALLATION => ['name*', 'startedAt', 'legalEmail*', 'legalCountry'],
		};

		$h = $form->hidden('isLegal', TRUE);
		$h .= $form->hidden('type', Structure::PRODUCER);
		$h .= $form->hidden('producerType', $eStructure['producerType']);

		if($eStructure['inviteKey'] !== NULL) {
			$h .= $form->hidden('inviteKey', $eStructure['inviteKey']);
		}

		if($eStructure['aidQuery'] !== NULL) {
			$h .= $form->hidden('aidQuery', $eStructure['aidQuery']);
		}

		$h .= $form->asteriskInfo();
		$h .= $form->dynamicGroups($eStructure, $properties, [
			'name*' => function($d) use($wording) {
				$d->label = $wording(s("Nom de la ferme"), s("Nom de la structure"));
			},
			'legalEmail*' => function($d) use($wording) {
				$d->label = $wording(s("Adresse e-mail de la ferme"), s("Adresse e-mail de la structure"));
			}
		]);
		// Les autres signes de qualité se choisissent dans le paramétrage, une fois la structure créée.
		$h .= new StructureUi()->getOrganicGroup($form, $eStructure);
		$h .= $form->group(content: $form->submit($wording(s("Créer ma ferme"), s("Créer ma structure")), ['data-waiter' => s("Création en cours")]));

		return $h;

	}

	/**
	 * Sous les profils d'une première structure, ce qui n'en crée pas une de producteur : rejoindre
	 * une structure par son code, créer une AMAP, qui quitte ce parcours pour le sien, ou entrer dans
	 * la communauté sans structure. Le code se saisit dans son propre formulaire, qui ne peut pas vivre
	 * dans celui de la création.
	 */
	private function getCreateOthers(Structure $eStructure): string {

		if($eStructure['isFirst'] === FALSE) {
			return '';
		}

		// Une invitation à livrer une AMAP mène ici pour créer la structure qui livrera : son code est
		// déjà posé, et y créer une AMAP laisserait l'invitation sans rien à accepter.
		$canJoin = ($eStructure['inviteKey'] === NULL);

		if($canJoin === FALSE and $eStructure['canCreateAmap'] === FALSE) {
			return '';
		}

		$h = '<div class="onboarding-bound onboarding-narrow structure-create-others">';

			$h .= '<div class="util-mores util-mores-center">';
				if($canJoin) {
					$h .= '<a class="util-more" data-action="structure-create-invite">'.s("J'ai un code d'invitation").'</a>';
				}
				if($eStructure['canCreateAmap']) {
					$h .= '<a href="/demarrer/amap" class="util-more">'.s("Je crée une AMAP").'</a>';
				}
				if($eStructure['canJoinCommunity']) {
					$h .= '<a href="'.\main\ForumUi::url('home').'" class="util-more">'.s("Je veux juste rejoindre la communauté").'</a>';
				}
			$h .= '</div>';

			if($canJoin) {
				// Il se déplie dans une colonne du parcours, pour en garder les côtés et l'écart qui suit.
				$h .= '<div class="structure-create-invite onboarding-panel-plain hide">';
					$h .= '<div class="onboarding-steps">'.new InviteUi()->join().'</div>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	public function getCreateTitle(Structure $eStructure): string {

		return s("Créer ma structure");

	}

	public static function getWelcomeMascot(): string {
		return 'abeille';
	}

	public static function getText(Structure $eStructure, string $text, mixed $value = 1): string {

		return match($text) {

			'of' => s("de la ferme"),
			'one' => s("une ferme"),
			'the' => s("la ferme"),
			'this' => s("cette ferme"),
			'your' => s("votre ferme"),

			'my' => p("Ma structure", "Mes structures", $value),

			'propertyLogo' => s("Logo de la structure"),
			'propertyBanner' => s("Bandeau de la structure"),
			'propertyName' => s("Nom de la structure"),
			'propertyIsLegal' => throw new \UnsupportedException(),
			'propertyLegalEmail' => s("Adresse e-mail de la structure"),
			'propertyPresentation' => s("Présentation de la structure"),

			'settingsGeneral' => s("Administratif"),

			'delete' => s("Supprimer la structure"),

			// Mesuré le 12/09/2026 : deux fermes actives passent la garde de `getLegalForm()`
			// (`isLegal() === FALSE and acceptLegal()`), et cette clé manquante y levait un
			// `UnhandledMatchError` — le panneau entier tombait.
			'updateLegal' => s("Votre ferme est désormais portée par une structure juridique ?")

		};

	}

}
?>
