<?php
namespace quotation;

/**
 * La contribution sans compte : renseigner ses prix d'abord, s'inscrire ensuite.
 *
 * L'ordre est l'inverse de l'habituel, et c'est tout l'objet de cette page. Un
 * producteur à qui on demande de créer un compte avant d'avoir vu à quoi sert la
 * relevés de prix ne le créent pas. À qui vient de saisir vingt prix, en revanche,
 * l'inscription ne coûte plus qu'un formulaire de plus — et ses prix l'attendent
 * de l'autre côté.
 *
 * Quatre écrans, un par étape, l'état vivant en session : filière, prix,
 * structure, inscription. Aucune écriture en base avant la création du compte —
 * ce qui est saisi ici n'appartient encore à personne.
 */
class ContributeUi {

	public function __construct() {

		\Asset::css('quotation', 'quotation.css');

	}

	/**
	 * L'URL du tunnel, éventuellement sur une étape nommée.
	 *
	 * Sans étape, la page sert la plus avancée que la contribution permet. Avec, elle
	 * sert celle-là — à condition qu'elle ait déjà été franchie, c'est la page qui en
	 * décide.
	 */
	public static function url(?string $step = NULL): string {
		return '/releves-de-prix/contribuer'.($step === NULL ? '' : '?step='.$step);
	}

	/**
	 * Les méthodes `protected` de cette classe sont les crochets par lesquels un autre
	 * tunnel se greffe sur celui-ci.
	 *
	 * La page de saisie d'un réseau (`ResponseUi`) rend les mêmes écrans, avec ses
	 * étapes, ses routes et ses champs cachés. Des crochets valent mieux qu'une recopie
	 * du balisage : la grille des prix, ses garde-fous et ses états de validité vivent
	 * une seule fois, et les deux tunnels ne peuvent pas diverger.
	 */
	protected function getStepList(): array {

		return [
			'sector' => s("Vos filières"),
			'prices' => s("Vos prix"),
			'structure' => s("Votre ferme"),
			'account' => s("Votre compte"),
		];

	}

	protected function getStepUrl(string $step): string {
		return self::url($step);
	}

	protected function getAction(string $action): string {
		return '/quotation/contribute:'.$action;
	}

	/**
	 * Les filières voyagent avec les prix : l'action relit la liste pour savoir quelles
	 * cotations sont recevables, et un retour en arrière sur l'étape 1 ne doit pas
	 * laisser l'étape 2 valider des prix d'une filière abandonnée.
	 */
	protected function getPricesHidden(\util\FormUi $form, array $sectors): string {

		$h = '';

		foreach($sectors as $sector) {
			$h .= $form->hidden('sector[]', $sector);
		}

		return $h;

	}

	/**
	 * Un formulaire ajax ne poste que ce qu'il contient, ni l'adresse de la page ni sa
	 * requête (`form.js`) : ce dont l'action de l'étape 2 a besoin se cache ici.
	 */
	protected function getStructureHidden(\util\FormUi $form): string {
		return '';
	}

	/**
	 * Le bouton de l'étape des prix. « Continuer » tant qu'il reste des étapes à
	 * franchir ; une réponse dont les prix sont repris n'en a plus qu'une, et son
	 * bouton dit ce qu'il fait.
	 */
	protected function getPricesLabel(): string {
		return s("Continuer");
	}

	/**
	 * Ce qui précède la grille des prix : le fil, le titre et le raccourci du compte.
	 */
	protected function getPricesIntro(array $prices, array $reachable): string {

		$h = $this->getSteps('prices', $reachable);
		$h .= $this->getHeader(
			s("Vos prix de vente"),
			s("Renseignez les prix que vous pratiquez aujourd'hui.<br/>Laissez vide ce que vous ne vendez pas, seules les cotations que vous remplissez compteront.")
		);

		$h .= $this->getAccountNotice();

		return $h;

	}

	protected function getStructureSubtitle(int $prices): string {
		return p("Votre prix est prêt à être enregistré.", "Vos {value} prix sont prêts à être enregistrés.", $prices).'<br/>'.s("Nous avons besoin de quelques informations pour intégrer votre ferme aux données régionales.");
	}

	protected function getPostcodeHelp(): string {
		return s("Il n'apparaît nulle part dans les relevés de prix : nous n'en tirons que votre département et votre région.");
	}

	/**
	 * Sans code postal, les prix du tunnel public comptent encore dans le prix national.
	 */
	protected function isPostcodeRequired(): bool {
		return FALSE;
	}

	protected function hasSiret(): bool {
		return TRUE;
	}

	/**
	 * Le tunnel public ne demande pas d'adresse : le compte de l'étape suivante porte la sienne.
	 */
	protected function getStructureEmail(\util\FormUi $form): string {
		return '';
	}

	/**
	 * La fin du formulaire de l'étape « Votre ferme ». Le consentement au partage y est
	 * demandé, décoché : la ferme créée à l'étape du compte le porte, et il ouvre bien plus
	 * que les relevés de prix. Il était présumé jusqu'au 22/09/2026, ce que contredisait la
	 * page /presentation/data.
	 */
	protected function getStructureSubmit(\util\FormUi $form): string {

		$label = s("J'accepte de partager les données anonymisées de ma ferme, qui alimentent les relevés de prix et les autres fonctionnalités communautaires de {siteName}.");

		$urlData = \main\SiteUi::getSitePage('data');

		if($urlData !== NULL) {
			$label .= ' <a href="'.$urlData.'" target="_blank">'.s("Comment elles sont anonymisées").'</a>';
		}

		$h = $form->group(
			content: $form->checkbox('consent', 1, ['callbackLabel' => fn($input) => $input.'<span>'.$label.'</span>'])
		);

		$h .= $form->group(
			content: $form->submit(s("Continuer"))
		);

		return $h;

	}

	/**
	 * Le fil des étapes : où l'on en est, et combien il reste. C'est la seule chose
	 * qui fait finir un tunnel.
	 *
	 * Le balisage de `util-steps` (framework) plutôt qu'un fil maison, mais pas
	 * `StepsUi::display()` : celui-ci écrit une **date** sous le nom et laisse vide
	 * la pastille d'une étape à venir. Ici la pastille porte le rang de l'étape.
	 */
	public function getSteps(string $current, array $reachable = []): string {

		\Asset::css('util', 'steps.css');

		$steps = $this->getStepList();

		$position = array_search($current, array_keys($steps), TRUE);

		$h = '<div class="util-steps">';

			foreach($steps as $step => $label) {

				$index = array_search($step, array_keys($steps), TRUE);
				$state = ($index < $position) ? 'done' : (($index === $position) ? 'active' : '');

				// Une étape déjà franchie redevient un lien : changer de filière ou
				// compléter un prix oublié ne doit pas obliger à tout reprendre, et la
				// session garde ce qui a été saisi. L'étape courante et les suivantes
				// restent inertes — on ne saute pas en avant.
				$tag = ($state === 'done' and in_array($step, $reachable, TRUE)) ? 'a' : 'div';
				$href = ($tag === 'a') ? ' href="'.$this->getStepUrl($step).'"' : '';

				$h .= '<'.$tag.' class="util-steps-step '.$state.'"'.$href.'>';
					$h .= '<div class="util-steps-label">'.$label.'</div>';
					$h .= '<div class="util-steps-who"></div>';
					$h .= '<div class="util-steps-circle">'.($state === 'done' ? \Asset::icon('check-lg') : $index + 1).'</div>';
				$h .= '</'.$tag.'>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getHeader(string $title, string $subtitle = ''): string {

		$h = '<div class="quotation-contribute-header">';
			$h .= '<h1>'.$title.'</h1>';
			if($subtitle !== '') {
				$h .= '<p>'.$subtitle.'</p>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Étape 1 : les filières.
	 *
	 * Plusieurs, cochées puis validées : un maraîcher qui vend aussi des fruits
	 * déclarait auparavant l'une des deux et devait recommencer pour l'autre. Rien
	 * n'oblige à toutes les cocher — l'étape suivante ne demande que ce qui est
	 * coché, et une case de plus n'est qu'une case de plus.
	 *
	 * Un vrai formulaire depuis qu'il y a plusieurs valeurs : `new FormData(form)`
	 * ramène bien les cases cochées, contrairement au bouton déclencheur d'un
	 * `data-ajax` — c'est ce qui avait imposé le motif `post-*` du temps où l'on
	 * postait une filière unique au clic sur la carte.
	 */
	public function getSector(\Collection $cSector, array $sectors = []): string {

		$form = new \util\FormUi();

		$h = $this->getSteps('sector');
		$h .= $this->getHeader(
			s("Quels prix voulez-vous partager ?"),
			s("Les relevés de prix rassemblent les prix de vente des producteurs et productrices.<br/>Cochez ce que vous produisez, vous renseignerez vos prix à l'étape suivante.")
		);

		$h .= $form->openAjax('/quotation/contribute:doSector');

			$h .= '<div class="util-cards util-cards-2 mb-2">';

				foreach($cSector as $eSector) {

					$h .= '<label class="util-card flex-align-center quotation-contribute-sector">';
						$h .= $form->inputCheckbox('sector[]', $eSector['id'], ['checked' => in_array($eSector['id'], $sectors, TRUE)]);
						$h .= '<div class="util-card-title mb-0">'.encode($eSector['name']).'</div>';
					$h .= '</label>';

				}

			$h .= '</div>';

			$h .= '<div class="quotation-contribute-buttons">';
				$h .= $form->submit(s("Continuer"), ['class' => 'btn btn-lg btn-primary']);
			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	/**
	 * Étape 2 : les prix.
	 *
	 * La même grille que l'écran des contributeurs, moins la colonne de suivi
	 * automatique — elle n'a pas de sens sans produits rattachés, donc sans compte.
	 * Aucun prix n'est obligatoire : celui qui n'en a que trois à donner en donne
	 * trois, et c'est déjà trois de plus.
	 */
	public function getPrices(\Collection $cQuotation, array $prices, array $sectors, array $reachable = []): string {

		// Le même JS que l'écran des contributeurs : c'est lui qui remplit le
		// garde-fou sous un prix aberrant.
		\Asset::js('quotation', 'suggestion.js');

		$form = new \util\FormUi();

		$h = $this->getPricesIntro($prices, $reachable);

		$h .= $form->openAjax($this->getAction('doPrices'));

			$h .= $this->getPricesHidden($form, $sectors);

			// Une grille par filière, sous son titre : les espèces d'une filière ne disent pas où commence la suivante,
			// et une saisie qui passe des légumes aux aromates sans rien entre les deux se lit comme une seule liste.
			// Une filière seule garde le sien.
			// Les cotations arrivent rangées par filière (`SuggestionLib::sortByPlant()`).
			// Le titre replie sa filière, ouverte au chargement : une filière remplie se ferme pour atteindre la
			// suivante sans parcourir ses cent produits. Fermée, elle garde ses champs dans le formulaire, et l'envoi
			// les emporte avec les autres.
			foreach($cQuotation->getColumnCollection('sector', 'sector') as $eSector) {

				$cQuotationSector = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['sector']->is($eSector));

				$h .= '<div class="quotation-sector">';

					$grid = '<div class="util-table util-table-bordered util-table-stack util-list-cards util-table-plain quotation-contribute-grid">';

						$grid .= '<div class="util-table-head">';
							$grid .= '<div>'.s("Produit").'</div>';
							$grid .= '<div>'.s("Vente directe").'<small>'.s("TTC").'</small></div>';
							$grid .= '<div>'.s("Vente en magasin").'<small>'.s("HT").'</small></div>';
						$grid .= '</div>';

						foreach($cQuotationSector as $eQuotation) {
							$grid .= $this->getPricesRow($form, $eQuotation, $prices);
						}

					$grid .= '</div>';

					$h .= \main\DesignUi::getFold('<h2>'.\main\DesignUi::getFoldHead('<span>'.SectorUi::getLabel($eSector).' '.\main\DesignUi::getCounter($cQuotationSector->count()).'</span>').'</h2>', $grid, TRUE);

				$h .= '</div>';

			}

			$h .= '<div class="quotation-contribute-buttons">';
				$h .= $form->submit($this->getPricesLabel(), ['class' => 'btn btn-primary btn-xl']);
			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	/**
	 * Au téléphone, chaque produit se replie sur son nom (`\main\DesignUi::getFoldRow()`) : la liste se parcourt sans
	 * défiler sous des champs vides, et un toucher sur le nom ouvre ses deux prix. Un produit déjà chiffré
	 * s'ouvre d'office, ses prix ne se cachent pas à qui revient les relire.
	 */
	private function getPricesRow(\util\FormUi $form, Quotation $eQuotation, array $prices): string {

		$open = (
			($prices[$eQuotation['id'].'_'.Suggestion::PRIVATE] ?? NULL) !== NULL or
			($prices[$eQuotation['id'].'_'.Suggestion::PRO] ?? NULL) !== NULL
		);

		$subject = '<span class="util-list-subject">';
			$subject .= encode($eQuotation['name']).' ';
			$subject .= '<small class="quotation-entry-unit">'.s("par {unit}", ['unit' => encode($eQuotation['unit']['singular'])]).'</small>';
		$subject .= '</span>';

		$head = TableUi::getVignette($eQuotation, $subject, 'span');

		$contents = [];

		foreach([Suggestion::PRIVATE => s("TTC"), Suggestion::PRO => s("HT")] as $type => $taxes) {

			$attributes = [
				'step' => '0.01',
				'min' => 0,
				'onfocus' => 'this.select()',
			];

			$guard = $eQuotation[($type === Suggestion::PRIVATE) ? 'guardPrivate' : 'guardPro'];

			if($guard !== NULL) {
				$attributes['data-guard-min'] = $guard['min'];
				$attributes['data-guard-max'] = $guard['max'];
				// onchange et non oninput : à la frappe, un prix de 12 € déclenche
				// l'alerte au « 1 » puis au « 2 » avant de la retirer.
				$attributes['onchange'] = 'QuotationSuggestion.checkPrice(this)';
			}

			$h = '<div class="quotation-price-label">'.(($type === Suggestion::PRIVATE) ? s("Vente directe") : s("Vente en magasin")).'</div>';
			$h .= '<div class="quotation-price-field" data-wrapper="price['.$eQuotation['id'].'_'.$type.']">';
				$h .= $form->inputGroup(
					$form->number('price['.$eQuotation['id'].'_'.$type.']', $prices[$eQuotation['id'].'_'.$type] ?? NULL, $attributes).
					// L'unité après l'assiette : c'est elle qui décide du montant à
					// saisir. Un prix au kilo tapé sur une cotation à la pièce ne
					// produit aucune erreur, il fausse la médiane en silence.
					$form->unit('€ <small>'.$taxes.'</small> <small class="color-muted">/ '.encode($eQuotation['unit']['short'] ?? $eQuotation['unit']['singular']).'</small>')
				);
			$h .= '</div>';

			// Rempli par le JS, mais les deux textes viennent du serveur pour
			// rester traduisibles. Deux et non un : « vérifiez votre saisie » ne
			// dit pas dans quel sens regarder, et c'est la seule chose qui aide.
			// data-fold-hold : le rang ne se replie pas sur une alerte affichée.
			if($guard !== NULL) {
				$h .= '<div class="quotation-guard" data-fold-hold '.
					'data-message-low="'.encode(s("Votre prix semble anormalement bas, veuillez vérifier votre saisie")).'" '.
					'data-message-high="'.encode(s("Votre prix semble anormalement haut, veuillez vérifier votre saisie")).'"></div>';
			}

			$contents[] = $h;

		}

		return \main\DesignUi::getFoldRow(
			$head,
			$contents,
			open: $open,
			class: 'quotation-contribute-row',
			headClass: 'quotation-entry-name',
			contentClass: 'quotation-price'
		);

	}

	/**
	 * L'invitation faite à qui a déjà un compte, avant qu'il ne remplisse.
	 *
	 * Posée ici et non à la fin : depuis son compte, la saisie est plus courte, puisque
	 * les référentiels y sont déjà réglés et que les produits proposent leurs tarifs.
	 * Quelqu'un qui découvre ce raccourci après avoir rempli quarante champs a
	 * travaillé pour rien.
	 */
	protected function getAccountNotice(): string {

		$h = '<p>'.s("Connectez-vous pour saisir vos prix depuis votre ferme : vos filières y sont déjà réglées, et vos produits vous proposent leurs tarifs.").'</p>';
		// Pas de `redirect` vers le tunnel : une fois connecté, celui-ci renvoie à
		// l'accueil. Le lien mène donc là où la connexion mène naturellement, et les
		// prix déjà saisis attendent sur l'écran de saisie de la ferme.
		$h .= '<a href="/user/log:form" class="btn btn-outline-primary">'.s("Se connecter").'</a>';

		return \main\DesignUi::getAccentCard('info', NULL, s("Vous avez déjà un compte ?"), $h, 'quotation-contribute-notice');

	}

	/**
	 * Ce que le formulaire de l'étape suivante demande n'a rien d'évident pour qui vient
	 * donner ses prix : le dire avant, et dire aussi que c'est saisi une fois pour toutes.
	 *
	 * Séparé du reste parce que son second paragraphe parle du compte : sans compte, il
	 * est faux, et la page de saisie d'un réseau le réécrit.
	 */
	protected function getStructureInfo(): string {

		$h = '<p>'.s("Des relevés de prix ne valent que si chaque prix vient d'une ferme réelle et n'y compte qu'une fois : c'est ce que garantit le SIRET, qui n'est jamais publié. Le code postal sert à vous situer car sans lui, vos prix comptent dans le prix national mais dans aucun prix de région ni de département, et vous ne pourrez pas vous comparer à vos voisins.").'</p>';
		$h .= '<p>'.s("Ces informations sont enregistrées avec votre compte : vous ne les saisirez qu'une fois, les prochaines transmissions ne demanderont plus que vos prix.").'</p>';

		return \main\DesignUi::getAccentCard('info', NULL, s("Pourquoi ces informations ?"), $h);

	}

	/**
	 * Étape 3 : la structure.
	 *
	 * Le tunnel public demande le SIRET d'une ferme française, et c'est ce qui le
	 * distingue d'un sondage : des relevés de prix ne valent que si chaque prix vient
	 * d'une structure réelle, et une seule fois. Il n'est vérifié qu'en forme ici,
	 * l'unicité se joue à la création du compte. La page d'un réseau ne le demande pas
	 * (`hasSiret()`).
	 *
	 * Un champ exigé porte l'astérisque, et son refus vient du serveur sous le champ,
	 * jamais d'une bulle du navigateur : le mode de production ne peut pas porter
	 * `required`, et deux façons de refuser dans le même formulaire se liraient comme
	 * deux règles.
	 */
	public function getStructure(\structure\Structure $eStructure, int $prices, array $reachable = []): string {

		// Le gabarit des formulaires publics du produit — colonne de libellés à 40 %,
		// largeur bornée, bouton dans un groupe : c'est celui de l'inscription, et
		// c'est l'écran suivant.
		$form = new \util\FormUi(['firstColumnSize' => 40]);

		$h = $this->getSteps('structure', $reachable);

		// Titre, encart et formulaire dans le même conteneur étroit : centrer les deux
		// derniers en laissant le titre au bord de la page les désolidarisait, et l'œil
		// ne rattachait plus le formulaire à ce qui l'annonce.
		$h .= '<div class="quotation-contribute-narrow">';

		$h .= $this->getHeader(s("Votre ferme"), $this->getStructureSubtitle($prices));

		$h .= $this->getStructureInfo();

		$h .= $form->openAjax($this->getAction('doStructure'), ['class' => 'quotation-contribute-form']);

			$h .= $form->asteriskInfo();

			$h .= $this->getStructureHidden($form);

			// Les champs sont ceux de `structure\Structure` et se rendent par leur
			// describer : libellés, listes de pays, recherche du SIRET dans la base de
			// l'administration et contrôles de saisie viennent avec, et le tunnel ne peut
			// pas diverger de l'écran de configuration qui décrit les mêmes données.
			$h .= $form->dynamicGroup($eStructure, 'name*', function(\PropertyDescriber $d) {
				$d->label = s("Nom de votre ferme");
			});

			// Le pays juste avant l'identifiant, parce que c'est lui qui le commande : le
			// SIRET n'existe qu'en France. Il décide aussi du découpage — la France se lit
			// par région et par département, la Belgique d'un seul tenant — et de la
			// lecture du code postal, 5000 étant belge quand un code français ne fait
			// jamais quatre chiffres.
			$h .= $form->dynamicGroup($eStructure, 'legalCountry*', function(\PropertyDescriber $d) {

				$d->attributes = [
					'group' => is_array(\user\Country::form()),
				];

				// La ligne du SIRET apparaît et disparaît avec le pays, plutôt que de
				// demander un numéro que le producteur n'a pas. La liste des identifiants
				// vient de UserSetting : la France y compte sept entrées, l'outre-mer
				// ayant les siennes.
				if($this->hasSiret()) {
					$d->attributes['onchange'] = 'document.getElementById("quotation-contribute-siret").style.display = '.json_encode(\user\UserSetting::COUNTRY_FRANCE).'.includes(parseInt(this.value, 10)) ? "" : "none";';
				}

			});

			if($this->hasSiret()) {

				$france = $eStructure['legalCountry']->notEmpty() ? $eStructure['legalCountry']->isFrance() : TRUE;

				$h .= '<div id="quotation-contribute-siret"'.($france ? '' : ' style="display: none"').'>';
					$h .= $form->dynamicGroup($eStructure, 'siret*');
				$h .= '</div>';

			}

			$h .= $form->dynamicGroup($eStructure, 'legalPostcode', function(\PropertyDescriber $d) {
				$d->asterisk = $this->isPostcodeRequired();
				$d->after = \util\FormUi::info($this->getPostcodeHelp());
			});

			// Le mode de production sépare deux relevés de prix : un prix bio et un prix
			// conventionnel ne se comparent pas. Demandé ici et obligatoire, parce qu'il
			// n'y a pas de valeur neutre — répondre à la place du producteur le rangerait
			// dans un segment qu'il n'a pas choisi.
			$h .= $form->dynamicGroup($eStructure, 'organic*', function(\PropertyDescriber $d) {
				$d->label = s("Êtes-vous en agriculture biologique ?");
				// Sans `required` : c'est lui qui supprime l'option vide du select
				// (`FormUi::select()`), et la liste s'ouvrirait alors sur « Non ». Un
				// producteur bio qui ne touche pas au champ serait rangé en conventionnel
				// sans l'avoir dit. La réponse reste exigée, côté serveur.
				$d->attributes = ['placeholder' => s("< Choisissez >")];
				$d->after = \util\FormUi::info(s("Les prix bio et conventionnels sont relevés séparément. La conversion compte comme du bio."));
			});

			$h .= $this->getStructureEmail($form);

			$h .= $this->getStructureSubmit($form);

		$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Étape 4 : le compte.
	 *
	 * L'inscription n'est pas réécrite ici — elle vit dans le paquet `user` et
	 * porte ses propres règles. Cet écran ne fait que dire ce qui attend de l'autre
	 * côté, et passer la main.
	 */
	public function getAccount(array $structure, int $prices, \user\User $eUser, \structure\Invite $eInvite, array $reachable = []): string {

		$h = $this->getSteps('account', $reachable);

		// Même bloc étroit qu'à l'étape « votre ferme » : c'est le même enchaînement
		// titre / encart / formulaire, et le voir changer de largeur d'un écran à
		// l'autre donnerait l'impression d'avoir changé de site.
		$h .= '<div class="quotation-contribute-narrow">';

		$h .= $this->getHeader(
			s("Votre compte"),
			s("Il ne reste qu'une adresse e-mail et un mot de passe à choisir. Vos prix et votre ferme sont conservés, ils seront enregistrés dès votre première connexion !")
		);

		// Les deux indicateurs en chiffres en ligne, comme la synthèse des relevés de prix
		// publics juste au-dessus du relevé.
		$h .= \main\DesignUi::getFiguresLine([
			\main\DesignUi::getFiguresLineItem(encode($structure['name'] ?? ''), s("Ferme")),
			\main\DesignUi::getFiguresLineItem((string)$prices, s("Prix renseignés"))
		]);

		// Sans promesse que les prix suivent : ils ne sont repris qu'à la création
		// d'un compte. Qui a déjà le sien les saisira depuis sa ferme, où la saisie
		// est de toute façon plus courte.
		$h .= '<p class="color-muted quotation-contribute-already mt-1">'.s("Vous avez déjà un compte ? <link>Connectez-vous</link> pour saisir vos prix depuis votre ferme.", ['link' => '<a href="/user/log:form">']).'</p>';

		// Le formulaire de /inscription/producteur tel quel, et non une copie de ses
		// champs : il poste sur cette route, dont le gestionnaire crée le compte,
		// connecte et redirige. Les prix, eux, restent en session — c'est la première
		// visite de l'écran de saisie qui les reprend.
		$h .= '<div class="quotation-contribute-signup">';

			// L'encart et le titre viennent de l'écran d'inscription, pas d'une copie :
			// c'est le même formulaire, servi ici sans quitter le tunnel.
			$h .= new \user\UserUi()->getSignUpStart($eUser);

			$h .= '<h2 class="text-center mb-2">'.s("Mes informations").'</h2>';

			// Le formulaire revient sur le tunnel après l'inscription plutôt que sur
			// l'accueil : la ferme n'existe pas encore au moment où cette URL est écrite,
			// et c'est le tunnel qui, une fois connecté, sait vers quels relevés de prix
			// renvoyer.
			$h .= new \user\UserUi()->signUp('/inscription/producteur', $eUser, $eInvite, self::url());

		$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qu'on voit en arrivant sur la page une fois les prix repris.
	 *
	 * Le tunnel ne se rejoue pas : quelqu'un qui revient a déjà tout donné, et lui
	 * redemander ses prix serait le meilleur moyen de le perdre là où il était sur
	 * le point d'aboutir.
	 */
	public function getDone(): string {

		$h = '<div class="util-block-success">';
			$h .= s("Vos prix ont été enregistrés, merci ! Ils compteront dans le prochain relevé.");
		$h .= '</div>';

		return $h;

	}

}
?>
