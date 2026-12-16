<?php
namespace main;

/**
 * L'omnibox : un champ unique où l'on cherche, et où ce qu'on a choisi reste sous les
 * yeux en jetons.
 *
 * Un seul point d'entrée pour tout le site : le markup, le clavier et l'apparence sont
 * ici, la page ne fournit que ce qu'elle sait — ses suggestions, ses jetons actifs. Le
 * cadre est un `form-control` du framework, pas un châssis refait : une recherche doit
 * se lire comme un champ de saisie, et elle vieillit avec les autres.
 *
 * Deux modes, qui ne se distinguent pas à l'usage — dans les deux, un critère actif est
 * un jeton et le texte tapé ne fait que réduire les suggestions :
 *
 * - **navigation** : la suggestion porte une `url`, la choisir change de page, et le
 *   jeton est un lien vers la page sans lui. L'état reste dans la requête, donc le lien
 *   partagé et le bouton retour restent justes, et rien ne dépend du JS pour s'effacer.
 * - **local** : la suggestion n'a pas d'url, la choisir pose un jeton et émet
 *   l'événement `omnibox` sur la boîte ; la page filtre alors ce qu'elle affiche déjà,
 *   sans rien recharger. À réserver aux pages qui portent déjà toutes leurs lignes.
 */
class OmniboxUi {

	/**
	 * @param array $suggestions Ce que le déroulant propose : `['group' => …, 'label' => …, 'value' => …, 'url' => …,
	 *                           'icon' => …]`, groupées dans l'ordre du tableau. `terms` porte des mots que la recherche
	 *                           lit en plus du libellé, sans les afficher. `url` bascule en mode navigation, et
	 *                           `fill`, avec elle, pose ses valeurs par nom dans les champs du panneau qu'elle ouvre,
	 *                           pour un texte saisi que l'adresse porterait dans les journaux. Le lien ouvert dans
	 *                           un nouvel onglet n'a que l'adresse, et ces champs y restent vides.
	 *                           `value` distingue deux libellés identiques de groupes différents, `icon` est l'adresse
	 *                           complète d'un symbole SVG, `cursor` désigne d'avance ce qu'Entrée prendra, `explicit`
	 *                           à TRUE ne se prend qu'au clic, au doigt ou à la flèche, jamais par Entrée à défaut
	 *                           d'autre ligne visée, pour une ligne qui lance un autre geste que la réponse attendue
	 *                           et qu'une Entrée tapée par habitude ne doit pas déclencher, `notice`
	 *                           à TRUE fait de la suggestion une ligne à lire, ni lien, ni cible des flèches, ni survolable,
	 *                           pour ce qui manque ou qu'il n'y a rien à proposer, comme le refus du champ de saisie.
	 *                           `action`, un libellé, pose au bout de la ligne le bouton qui dit ce que fait son choix,
	 *                           sans ouvrir un second geste : la ligne reste la cible. `done` à TRUE y pose une coche à la
	 *                           place, pour une ligne déjà faite, qui ne montre plus son `action`. `partial` à TRUE
	 *                           sur les entrées d'une famille dit que le serveur l'a coupée : elle ne compte pas ses
	 *                           entrées, déplie sa réserve par « Voir plus » et finit par une ligne qui invite à taper.
	 *                           `typed` à TRUE fait de la suggestion le modèle d'une ligne qui reprend le texte tapé :
	 *                           `{value}` y est remplacé dans `label` et dans `url`, et elle ne se montre que devant du
	 *                           texte qui suit `pattern`, une expression régulière, quand elle en porte une. Un
	 *                           tableau vide laisse la page les fournir en JS, sur
	 *                           l'événement `omniboxsuggest`.
	 *                           Dans une famille en puces, `selected` à TRUE garde à sa place la valeur retenue, cernée,
	 *                           même posée en jeton, `tint` lui donne les classes de la marque que sa valeur porte dans la
	 *                           liste (`badge-*`), `color` la couleur de cette marque quand elle est une donnée, et au bureau `calendar`, `[mois, année]`, en fait une pastille de
	 *                           calendrier (`util-calendar`), où `icon` se pose aussi devant le libellé. `searched` à TRUE
	 *                           ne montre la suggestion que devant du texte tapé, et `months`, du HTML rendu par
	 *                           `getMonthSelector()`, fait de la puce celle qui ouvre ce sélecteur sous sa rangée.
	 * @param ?string $suggestionsUrl L'adresse qui rend les suggestions, quand la liste est trop grande ou trop
	 *                           mouvante pour voyager avec la page. Elle reçoit `query` et répond `{results: […]}`,
	 *                           comme les autocomplétions du framework, et c'est alors **elle** qui filtre : le
	 *                           composant n'y retouche pas. Un `said` dans la réponse est dit en tête de liste
	 *                           (`UtilOmnibox.say()`), pour une recherche qui ne trouve rien.
	 * @param array $suggestionsBody Ce que la page doit rappeler à chaque appel — le contexte sans lequel le serveur
	 *                           ne saurait pas de quoi on parle.
	 * @param array $tokens Les critères déjà posés : `['label' => …, 'group' => …, 'value' => …, 'url' => …]`. `done` à
	 *                           TRUE pose un jeton plein (`is-done`), celui d'une ligne validée parmi les jetons de contexte.
	 * @param ?string $count Le décompte de ce que la recherche laisse. Vide, il ne s'affiche pas.
	 * @param ?string $countLabel Le mot que le JS accole au nombre quand c'est lui qui compte (mode local).
	 * @param ?string $clear L'URL du bouton d'effacement en mode navigation. Sans elle, il efface les jetons en JS.
	 * @param bool $fullscreen Au doigt, la boîte part en plein écran au focus (`UtilOmnibox.openFullscreen()`). Sans
	 *                           cela (`data-inline`), elle reste à sa place, liste dessous, et le clavier du téléphone
	 *                           monte sous l'écran : un champ dont la phrase décrit ce que l'écran montre autour de lui.
	 * @param bool $fullscreenBottom Le plein écran d'un champ posé en bas de l'écran, celui du menu hors du bureau : il
	 *                           part dès que la nav passe en bas (`UtilOmnibox.isFullscreen()`), et non au doigt
	 *                           seul, garde le champ en bas, au-dessus du clavier, et pose la liste au-dessus de lui.
	 *                           Une flèche remplace la loupe pour en sortir. Incompatible avec `fullscreen: FALSE`.
	 * @param ?string $name Fait de la boîte un champ de formulaire : chaque jeton poste sa valeur dans `<name>[]`.
	 *                           Les champs cachés suivent la boîte au lieu d'y vivre, parce qu'au doigt la boîte part
	 *                           sous `document.body`, hors du formulaire, et un envoi à ce moment perdrait les jetons.
	 * @param bool $folded La recherche repliée d'un en-tête d'écran (`DesignUi::getPageHeader()`, `search`) : une loupe
	 *                           tant que rien n'est cherché, et les jetons sur leur propre rangée sous le titre, où chacun se
	 *                           lit en entier quel qu'en soit le nombre. À réserver aux écrans où chercher est un geste parmi
	 *                           d'autres : là où la recherche est l'objet de l'écran, la replier la cacherait.
	 * @param array $chips Les familles, par leur `group`, dont les choix sont assez courts pour se poser en puces sur une
	 *                           ou deux lignes au lieu d'une ligne chacun : des mois, des moyens de paiement, débit et crédit.
	 * @param bool $searchIcon La loupe en tête du champ. Sans elle (`util-omnibox-plain`), le champ ne se lit plus comme
	 *                           une recherche : celui d'une case où l'on tape une quantité, qui n'a rien à chercher.
	 * @param bool $scroll Le champ garde sa largeur quels que soient ses jetons (`util-omnibox-scroll`) : une seule ligne,
	 *                           les jetons entiers et le champ qui défile, le texte tapé toujours entier. Pour un champ
	 *                           logé dans une piste qu'il ne doit pas élargir.
	 * @param bool $chipsExplicit Entrée sans suggestion visée ne prend jamais une puce, qui se choisit au clic ou à la
	 *                           flèche : là où les puces précisent une phrase au lieu de filtrer une liste.
	 * @param array $chipsRail Parmi les familles en puces, par leur `group`, celles dont les choix se suivent dans un
	 *                           ordre, des durées ou une précision : au bureau, elles se rangent en rail
	 *                           (`util-filter-options`), qui se lit comme une échelle.
	 * @param bool $clearable La croix d'effacement au bout du champ. Sans elle, la croix de chaque jeton reste seule à
	 *                           retirer : là où un seul jeton se pose (`singleByGroup` sur une seule famille), la croix
	 *                           du bout referait celle du jeton. Sans objet avec `folded`, qui refuse FALSE.
	 * @param bool $restart La croix recommence la saisie (`util-omnibox-restart`) : elle se montre dès qu'il y a du
	 *                           texte tapé, pas seulement des jetons. Pour un champ où l'on écrit une phrase, et non des
	 *                           critères. `$scroll` le fait déjà.
	 * @param bool $typing La croix n'efface que le texte tapé (`util-omnibox-typing`) : elle ne se montre que devant du
	 *                           texte, chaque jeton gardant la sienne. Le champ qui la pose se charge du geste.
	 * @param bool $aside Une place à côté de la liste (`util-omnibox-aside`), entre le champ et elle, où se range le bouton
	 *                           qui conclut la saisie (`UtilOmnibox.renderButton()`) au lieu de se coller au champ. La
	 *                           page y pose ce qui l'accompagne, l'aperçu de ce qui sera écrit, et la place où la ranger :
	 *                           à côté de la liste, le bouton ne déplace jamais les choix qu'on vise. Incompatible avec
	 *                           `folded`, qui enveloppe le champ et sa liste.
	 * @param bool $familyAside Au-delà de 575 px, le titre de chaque famille passe à gauche de son contenu
	 *                           (`util-omnibox-family-aside`) : une liste assez large pour que des familles de formes
	 *                           différentes, lignes et puces, se lisent sur une même colonne.
	 * @param bool $loneTitle Le titre d'une famille quand la liste n'en montre qu'une. Sans lui (`data-lone-untitled`),
	 *                           sa première ligne vient sous le champ : une boîte d'une seule famille, dont le libellé
	 *                           du champ dit déjà ce qu'elle propose.
	 */
	public static function get(
		array $suggestions = [],
		?string $suggestionsUrl = NULL,
		array $suggestionsBody = [],
		array $tokens = [],
		?string $placeholder = NULL,
		?string $count = NULL,
		?string $countLabel = NULL,
		?string $clear = NULL,
		?string $id = NULL,
		string $class = '',
		bool $singleByGroup = FALSE,
		bool $fullscreen = TRUE,
		bool $fullscreenBottom = FALSE,
		?string $name = NULL,
		bool $folded = FALSE,
		array $chips = [],
		bool $searchIcon = TRUE,
		bool $chipsExplicit = FALSE,
		array $chipsRail = [],
		bool $scroll = FALSE,
		bool $clearable = TRUE,
		bool $restart = FALSE,
		bool $typing = FALSE,
		bool $aside = FALSE,
		bool $familyAside = FALSE,
		bool $loneTitle = TRUE
	): string {

		if($fullscreenBottom and $fullscreen === FALSE) {
			throw new \Exception('fullscreenBottom expects fullscreen');
		}

		// Repliée, la boîte efface par « Tout effacer » et cache déjà la croix du bout (component.css,
		// `.util-omnibox-folded .util-omnibox-clear`). Ce lien ne peut pas partir : `UtilOmnibox.addToken()` pose les
		// jetons devant lui.
		if($folded and $clearable === FALSE) {
			throw new \Exception('folded expects clearable');
		}

		// L'une montre la croix devant un jeton, l'autre l'y cache : la croix ne peut pas faire les deux gestes.
		if($restart and $typing) {
			throw new \Exception('restart excludes typing');
		}

		// Repliée, la boîte enveloppe le champ et sa liste, et `UtilOmnibox.renderButton()` cherche la place à côté
		// de la liste parmi les enfants de la boîte.
		if($aside and $folded) {
			throw new \Exception('aside excludes folded');
		}

		// Le cadre est un .form-control : une page sans le moindre formulaire n'aurait
		// pas chargé la feuille qui le dessine.
		\Asset::css('util', 'form.css');
		\Asset::js('main', 'omnibox.js');

		// is-filled porte l'affichage du bouton d'effacement, ici comme en JS : sans
		// jeton, il n'y a rien à effacer et un bouton mort dans un champ vide se lit
		// comme une panne.
		$h = '<div class="util-omnibox '.($folded ? 'util-omnibox-folded' : '').' '.($tokens === [] ? '' : 'is-filled').' '.($searchIcon ? '' : 'util-omnibox-plain').' '.($scroll ? 'util-omnibox-scroll' : '').' '.($restart ? 'util-omnibox-restart' : '').' '.($typing ? 'util-omnibox-typing' : '').' '.$class.'"';
		if($id !== NULL) {
			$h .= ' id="'.$id.'"';
		}
		if($singleByGroup) {
			$h .= ' data-single-by-group';
		}
		if($name !== NULL) {
			$h .= ' data-name="'.encode($name).'"';
		}
		if($chips !== []) {
			$h .= ' data-chips="'.encode(json_encode($chips)).'"';
		}
		if($chipsExplicit) {
			$h .= ' data-chips-explicit';
		}
		if($chipsRail !== []) {
			$h .= ' data-chips-rail="'.encode(json_encode($chipsRail)).'"';
		}
		if($familyAside) {
			$h .= ' data-family-aside';
		}
		if($loneTitle === FALSE) {
			$h .= ' data-lone-untitled';
		}
		if($fullscreen === FALSE) {
			$h .= ' data-inline';
		}
		if($fullscreenBottom) {
			$h .= ' data-fullscreen="bottom"';
		}
		if($suggestions !== []) {
			$h .= ' data-suggestions="'.encode(json_encode($suggestions)).'"';
		}

		if($suggestionsUrl !== NULL) {
			$h .= ' data-suggestions-url="'.encode($suggestionsUrl).'"';
			$h .= ' data-suggestions-body="'.encode(json_encode($suggestionsBody)).'"';
		}
		$h .= '>';

			if($folded) {
				$h .= self::getFoldedTokens($tokens, $count, $clear);
				$h .= '<div class="util-omnibox-main">';
				// La loupe seule se nomme par ce que le champ dira en se dépliant.
				$h .= '<button type="button" class="btn btn-only-icon btn-outline-secondary util-omnibox-unfold">'.\Asset::icon('search').'<span class="util-icon-name">'.encode($placeholder ?? s("Chercher...")).'</span></button>';
			}

			$h .= '<div class="util-omnibox-field form-control">';

				// La flèche ne se montre qu'en plein écran, à la place de la loupe : le panneau couvre la page, et
				// le retour du téléphone n'est pas un geste que tout le monde connaît. Un lien et non un bouton, comme
				// la croix : le clic dans le champ qui n'atteint ni lien ni saisie lui rend le focus.
				if($fullscreenBottom) {
					$h .= '<a class="util-omnibox-back">'.\Asset::icon('arrow-left').'</a>';
				}

				if($searchIcon) {
					$h .= \Asset::icon('search');
				}

				// Sur une ligne, les jetons et la queue défilent dans leur piste, et la croix reste hors d'elle, au
				// bout du champ : elle se voit et se touche quelle que soit la place que prennent les jetons.
				if($scroll) {
					$h .= '<div class="util-omnibox-track">';
				}

				// Repliée, la boîte pose ses jetons sur leur rangée et non dans le champ.
				foreach($folded ? [] : $tokens as $token) {

					$h .= self::getToken($token);

				}

				// Le champ, le décompte et l'effacement dans un même bloc : ils passent à la
				// ligne ensemble quand les jetons remplissent la précédente. Posés à plat,
				// le champ tenait sur la ligne et la croix tombait seule sous lui.
				$h .= '<span class="util-omnibox-tail">';

					// Rempli par le JS, seul à savoir si les jetons débordent du champ.
					$h .= '<span class="badge util-omnibox-filters" data-label="'.encode(s("{value} filtres", '{value}')).'"></span>';

					$placeholder ??= s("Chercher...");

					$h .= '<input type="text" class="util-omnibox-input" autocomplete="off" placeholder="'.encode($placeholder).'"';

					// Sous Firefox, sans `field-sizing`, la largeur du champ vient de `size`, que le JS recalcule
					// (`UtilOmnibox.sizeInput()`) seulement quand le texte change, jamais au premier affichage : sans lui,
					// la case s'afficherait à vingt caractères.
					if($scroll) {
						$h .= ' size="'.max(mb_strlen($placeholder) + 1, 2).'"';
					}

					$h .= '/>';

					$h .= '<span class="util-omnibox-count"';
					if($countLabel !== NULL) {
						$h .= ' data-label="'.encode($countLabel).'"';
					}
					$h .= '>'.encode($count ?? '').'</span>';

					if($scroll === FALSE and $clearable) {
						$h .= self::getClear($clear);
					}

				$h .= '</span>';

				if($scroll) {

					$h .= '</div>';

					if($clearable) {
						$h .= self::getClear($clear);
					}

				}

			$h .= '</div>';

			if($aside) {
				$h .= '<div class="util-omnibox-aside"></div>';
			}

			// La dernière ligne d'une famille qui garde des entrées en réserve, que le JS écrit et qui les montre sur place,
			// et le bout d'une famille coupée par le serveur (`partial`), dont le nombre ne serait pas le vrai.
			$h .= '<div class="util-omnibox-list" '.attrs([
				'data-more' => s("Voir les {count} autres", ['count' => '{count}']),
				'data-more-partial' => s("Voir plus"),
				'data-partial-idle' => s("Tapez une lettre pour voir la suite…"),
				'data-partial-typed' => s("Continuez à taper pour voir la suite…"),
			]).'></div>';

			if($folded) {
				$h .= '</div>';
			}

			// Le gabarit du jeton posé en JS : son icône est celle du thème, que le JS
			// ne sait pas fabriquer.
			$h .= '<template class="util-omnibox-token-template"><a class="util-omnibox-token" tabindex="0">'.\Asset::icon('x-lg').'</a></template>';
			$h .= '<template class="util-omnibox-check-template">'.\Asset::icon('check-lg').'</template>';
			$h .= '<template class="util-omnibox-more-template"><span class="util-omnibox-item-icon">'.\Asset::icon('chevron-down').'</span></template>';

		$h .= '</div>';

		// Les mêmes valeurs que UtilOmnibox.synchronizeFields(), qui les refait à chaque changement de jeton.
		if($name !== NULL) {

			$form = new \util\FormUi();

			foreach($tokens as $token) {
				$h .= $form->hidden($name.'[]', $token['value'] ?? $token['label'], ['data-omnibox-field' => TRUE]);
			}

		}

		return $h;

	}

	/**
	 * La recherche d'une liste tirée des champs de son `\Search` (`getSearchTokens()`, `getSearchSuggestions()`), en
	 * mode navigation et repliée : chaque critère est un paramètre de l'adresse, que les liens des autres écrans
	 * posent aussi, et la recherche les relit tels quels.
	 *
	 * @param array $fields Les critères, dans l'ordre de la liste. Chacun porte `name`, le paramètre de l'adresse, et
	 *                           `group`, sa famille, puis l'une de ces deux formes :
	 *                           - `values`, `[valeur => libellé]`, les choix d'une liste. Un id s'y nomme d'après la
	 *                             collection que la page a chargée pour sa structure, jamais d'après une lecture de
	 *                             l'id. `tokens`, `[valeur => libellé]`, nomme le jeton d'un choix quand son libellé
	 *                             seul ne dit pas la famille (« 7 jours »). `format` nomme une valeur de l'adresse absente
	 *                             de la liste, ou rend NULL pour la phrase neutre. La valeur retenue reste à sa place,
	 *                             marquée. `chips` à TRUE pose ses choix en puces. Avec elles, `tints`, `[valeur => classes]`, donne
	 *                             à un choix la marque de sa valeur dans la liste, `colors`, `[valeur => couleur CSS]`, la
	 *                             teinte d'une marque dont la couleur est une donnée (un groupe de clients) et qui l'emporte
	 *                             sur `tints` pour le même choix, `icons`, `[valeur => nom d'icône]`, son
	 *                             icône, `calendar`, `[valeur => [mois, année]]`, une pastille de calendrier, et `rail` à
	 *                             TRUE range des choix qui se suivent en rail. `monthsShown`, une liste de mois `AAAA-MM`
	 *                             parmi les valeurs, borne les pastilles à ces mois et à la valeur retenue : les autres ne
	 *                             se montrent que devant leur nom tapé et dans le sélecteur de mois (`getMonthSelector()`).
	 *                           - `text`, une phrase `s()` où `{value}` reprend le texte tapé, pour un critère libre :
	 *                             elle nomme la suggestion à chaque frappe, puis le jeton. `pattern` borne le texte que
	 *                             le critère accepte, en expression régulière lue par le JS et par `preg_match()`.
	 *                           - `search`, `fn(string $query): array` `[valeur => libellé]`, pour un id qu'une liste
	 *                             posée ne saurait porter : appelée par la route seule (`getSearchResults()`), sur une
	 *                             Lib bornée à la structure. `values` y nomme la seule valeur que la page a chargée, et
	 *                             `partial` à TRUE dit que la Lib coupe sa réponse.
	 * @param string $url L'adresse de la liste sans critère, celle de « Tout effacer ». Ce qu'elle porte en plus
	 *                           d'un critère, comme le tri, passe dans chaque lien.
	 * @param ?string $suggestionsUrl La route qui rend les suggestions par `getSearchResults()`. Elle reçoit
	 *                           `$suggestionsBody` et les critères posés sous leur nom dans l'adresse, pour rebâtir le
	 *                           même `\Search` que la page, et rebâtit `$url` d'après la structure et le contexte du
	 *                           corps qu'elle valide.
	 * @param bool $folded La recherche repliée derrière sa loupe, ou affichée en champ quand l'écran la donne à lire
	 *                           d'emblée, comme le filtre du plan de culture (`series\HeaderUi::getPlanFilter()`).
	 * @param string $class Les classes de la boîte, `util-omnibox-lg` pour le champ affiché.
	 */
	public static function getFromSearch(\Search $search, array $fields, string $url, ?string $placeholder = NULL, ?string $count = NULL, ?string $suggestionsUrl = NULL, array $suggestionsBody = [], bool $folded = TRUE, string $class = ''): string {

		foreach($fields as $field) {

			// `query` est le texte tapé, `id` et `structure` désignent la structure que la route charge (`StructureLib::load()`) :
			// un critère de ce nom les remplacerait dans le corps.
			if(in_array($field['name'], ['query', 'id', 'structure'], TRUE)) {
				throw new \Exception('Field name '.$field['name'].' is reserved');
			}

			if(isset($field['search']) and $suggestionsUrl === NULL) {
				throw new \Exception('Field '.$field['name'].' expects suggestionsUrl');
			}

		}

		$tokens = self::getSearchTokens($search, $fields, $url);

		$chips = [];
		$chipsRail = [];

		foreach($fields as $field) {

			if($field['chips'] ?? FALSE) {
				$chips[] = $field['group'];
			}

			if($field['rail'] ?? FALSE) {
				$chipsRail[] = $field['group'];
			}

		}

		// Au bureau, la liste d'une tête prend toute sa largeur, et le titre de chaque famille passe à gauche de ses choix.
		// La structure du corps passe avant les critères : `+` garde la clé de gauche.
		return self::get(
			suggestions: ($suggestionsUrl === NULL) ? self::getSearchSuggestions($search, $fields, $url) : [],
			suggestionsUrl: $suggestionsUrl,
			suggestionsBody: ($suggestionsUrl === NULL) ? [] : $suggestionsBody + self::getSearchQuery($search, $fields),
			tokens: $tokens,
			placeholder: $placeholder,
			count: $count,
			clear: $tokens === [] ? NULL : $url,
			class: $class,
			folded: $folded,
			chips: $chips,
			chipsRail: $chipsRail,
			familyAside: TRUE
		);

	}

	/**
	 * Un jeton par critère de l'adresse, qui mène à la même liste sans lui. Une valeur que la liste du champ ne
	 * connaît pas filtre quand même : elle fait un jeton à la phrase neutre, que sa croix retire.
	 */
	public static function getSearchTokens(\Search $search, array $fields, string $url): array {

		$current = self::getSearchQuery($search, $fields);

		$tokens = [];

		foreach($fields as $field) {

			$name = $field['name'];

			if(array_key_exists($name, $current) === FALSE) {
				continue;
			}

			$value = $current[$name];

			$tokens[] = [
				'group' => $field['group'],
				'value' => $value,
				'label' => self::getSearchLabel($field, $value),
				'url' => self::getSearchUrl($url, array_diff_key($current, [$name => TRUE])),
			];

		}

		return $tokens;

	}

	/**
	 * Les choix de chaque liste, qui posent leur valeur dans l'adresse à la place de celle de leur champ, puis le
	 * modèle de chaque critère libre (`typed`), que le JS remplit du texte tapé.
	 */
	public static function getSearchSuggestions(\Search $search, array $fields, string $url): array {

		$current = self::getSearchQuery($search, $fields);

		$suggestions = [];

		foreach($fields as $field) {

			$name = $field['name'];

			if(isset($field['text'])) {

				$suggestion = [
					'group' => $field['group'],
					'label' => $field['text'],
					// `{value}` en clair et en dernier, que le JS remplace par le texte tapé encodé : posé par
					// `http_build_query()`, il serait encodé comme celui qu'une autre valeur de l'adresse porterait.
					'url' => self::getSearchTyped(self::getSearchUrl($url, array_diff_key($current, [$name => TRUE])), $name),
					'typed' => TRUE,
				];

				if(isset($field['pattern'])) {
					$suggestion['pattern'] = $field['pattern'];
				}

				$suggestions[] = $suggestion;

				continue;

			}

			// Ses `values` ne nomment que la valeur posée : les choix viennent de la route.
			if(isset($field['search'])) {
				continue;
			}

			$shown = $field['monthsShown'] ?? NULL;

			foreach($field['values'] as $value => $label) {

				$suggestion = [
					'group' => $field['group'],
					'value' => (string)$value,
					'label' => $label,
				];

				// Un mois que la famille ne montre pas attend qu'on tape son nom, sauf le retenu, qui reste en vue.
				if($shown !== NULL and in_array((string)$value, $shown, TRUE) === FALSE and ($current[$name] ?? NULL) !== (string)$value) {
					$suggestion['searched'] = TRUE;
				}

				// La valeur retenue reste dans sa famille, en puce comme en ligne, et mène à la liste sans elle, comme son jeton.
				if(($current[$name] ?? NULL) === (string)$value) {
					$suggestion['selected'] = TRUE;
					$suggestion['url'] = self::getSearchUrl($url, array_diff_key($current, [$name => TRUE]));
				} else {
					$suggestion['url'] = self::getSearchUrl($url, [$name => (string)$value] + $current);
				}

				if(isset($field['tokens'][$value])) {
					$suggestion['token'] = $field['tokens'][$value];
				}

				// Une couleur saisie l'emporte sur les classes d'une marque : c'est la plus précise des deux.
				if(isset($field['colors'][$value])) {
					$suggestion['color'] = $field['colors'][$value];
				} else if(isset($field['tints'][$value])) {
					$suggestion['tint'] = $field['tints'][$value];
				}

				if(isset($field['icons'][$value])) {
					$suggestion['icon'] = self::getIconUrl($field['icons'][$value]);
				}

				if(isset($field['calendar'][$value])) {
					$suggestion['calendar'] = $field['calendar'][$value];
				}

				$suggestions[] = $suggestion;

			}

			if($shown !== NULL) {

				$urls = [];

				foreach(array_keys($field['values']) as $value) {
					$urls[(string)$value] = (($current[$name] ?? NULL) === (string)$value) ?
						self::getSearchUrl($url, array_diff_key($current, [$name => TRUE])) :
						self::getSearchUrl($url, [$name => (string)$value] + $current);
				}

				$suggestions[] = self::getMonthSelector($field['group'], self::getSearchUrl($url, $current), $urls, $current[$name] ?? NULL);

			}

		}

		return $suggestions;

	}

	/**
	 * Une famille de mois d'une recherche qui bâtit elle-même ses suggestions, rendue comme celle de `getFromSearch()` avec
	 * `monthsShown` : une rangée de pastilles de calendrier, les mois de `$shown` et le mois retenu, puis « Autre mois »
	 * (`getMonthSelector()`) quand d'autres restent. Devant du texte tapé, ce sont les mois dont le nom le contient, et
	 * « Autre mois » se retire. `$months`, `[AAAA-MM => adresse]`, dans l'ordre de la rangée ; l'adresse du mois retenu
	 * mène à la liste sans lui, comme son jeton. `$value` donne la valeur de chaque suggestion d'après le mois.
	 */
	public static function getMonthSuggestions(string $group, array $months, ?string $selected, array $shown, string $url, string $query, \Closure $value): array {

		$needle = toFqn($query);
		$suggestions = [];

		foreach($months as $month => $monthUrl) {

			$label = \util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR);

			if($needle === '' ? (in_array($month, $shown, TRUE) === FALSE and $month !== $selected) : str_contains(toFqn($label), $needle) === FALSE) {
				continue;
			}

			$suggestion = [
				'group' => $group,
				'value' => $value($month),
				'label' => $label,
				'calendar' => [\util\DateUi::getMonthName((int)substr($month, 5, 2), type: 'short'), substr($month, 0, 4)],
				'url' => $monthUrl,
			];

			if($month === $selected) {
				$suggestion['selected'] = TRUE;
			}

			$suggestions[] = $suggestion;

		}

		if($needle === '' and array_diff(array_keys($months), $shown, [$selected]) !== []) {
			$suggestions[] = self::getMonthSelector($group, $url, $months, $selected);
		}

		return $suggestions;

	}

	/**
	 * La dernière puce d'une famille de mois qui n'en montre que quelques-uns (`monthsShown`), « Autre mois », qui ouvre
	 * sous la rangée le sélecteur de tous les autres : une année en tête, les flèches vers ses voisines, et ses douze mois.
	 * `$months`, `[AAAA-MM => adresse]`, dit les mois qui se choisissent et où chacun mène ; un mois de l'année hors de
	 * cette liste se montre sans se choisir. Chaque mois est une suggestion (`util-omnibox-item`), que le clic, Entrée et
	 * l'appui long prennent comme une pastille. Toutes les années sont rendues, et la flèche ne fait que changer celle
	 * qui se voit (omnibox.js) : aucune route, la liste des mois étant connue au rendu. `$url`, l'adresse de la liste
	 * telle qu'elle est, reste celle de la puce, comme toute suggestion en porte une : elle ouvre le sélecteur sans
	 * naviguer, et ne retire ni ne pose aucun critère.
	 */
	public static function getMonthSelector(string $group, string $url, array $months, ?string $selected): array {

		$years = array_unique(array_map(fn(string $month) => (int)substr($month, 0, 4), array_keys($months)));
		sort($years);

		$year = ($selected !== NULL and isset($months[$selected])) ? (int)substr($selected, 0, 4) : \Clock::year();
		$year = max(reset($years), min(end($years), $year));

		$h = '<div class="util-omnibox-months" data-year="'.$year.'" hidden>';

			foreach($years as $position => $current) {

				$h .= '<div data-year="'.$current.'">';

					$h .= '<div class="util-omnibox-months-head">';
						$h .= self::getMonthStep($years[$position - 1] ?? NULL, 'chevron-left');
						$h .= '<span class="util-omnibox-months-title">'.$current.'</span>';
						$h .= self::getMonthStep($years[$position + 1] ?? NULL, 'chevron-right');
					$h .= '</div>';

					$h .= '<div class="util-omnibox-months-grid">';

						for($number = 1; $number <= 12; $number++) {

							$month = $current.'-'.sprintf('%02d', $number);
							$name = \util\DateUi::getMonthName($number, type: 'short');

							if(isset($months[$month]) === FALSE) {
								$h .= '<span class="util-omnibox-months-off">'.encode($name).'</span>';
								continue;
							}

							$label = \util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR);

							$h .= '<a '.attrs([
								'href' => $months[$month],
								'class' => 'util-omnibox-item hide'.(($month === $selected) ? ' is-selected' : ''),
								'data-group' => $group,
								'data-value' => $month,
								'data-label' => $label,
								'data-ajax-navigation' => 'never',
							]).'>'.encode($name).'</a>';

						}

					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return [
			'group' => $group,
			'value' => 'months',
			'label' => s("Autre mois"),
			'icon' => self::getIconUrl('calendar3'),
			'url' => $url,
			'months' => $h,
		];

	}

	// La flèche vers une année voisine, ou sa place vide au bout de la plage : l'année reste centrée.
	private static function getMonthStep(?int $year, string $icon): string {

		if($year === NULL) {
			return '<span class="util-omnibox-months-step"></span>';
		}

		return '<button type="button" class="btn btn-only-icon btn-outline-secondary util-omnibox-months-step" data-months-year="'.$year.'">'.\Asset::icon($icon).'</button>';

	}

	/**
	 * Ce que la route d'une recherche à route (`getFromSearch()`, `suggestionsUrl`) répond au texte tapé, dans l'ordre
	 * des champs. En mode distant, le JS ne filtre plus et ne fabrique aucune ligne `typed` : la route filtre les listes,
	 * écrit la ligne de chaque critère libre sur le texte reçu, et ne cherche les champs `search` que devant du texte.
	 */
	public static function getSearchResults(\Search $search, array $fields, string $url, string $query): array {

		$current = self::getSearchQuery($search, $fields);
		$needle = toFqn($query);

		// Les choix de chaque liste, rangés par famille pour suivre l'ordre des champs.
		$listed = [];

		foreach(self::getSearchSuggestions($search, $fields, $url) as $suggestion) {
			if(($suggestion['typed'] ?? FALSE) === FALSE and ($needle === '' ? (($suggestion['searched'] ?? FALSE) === FALSE) : str_contains(toFqn($suggestion['label']), $needle))) {
				$listed[$suggestion['group']][] = $suggestion;
			}
		}

		$suggestions = [];

		foreach($fields as $field) {

			$name = $field['name'];
			$others = array_diff_key($current, [$name => TRUE]);

			if(isset($field['text']) === FALSE and isset($field['search']) === FALSE) {
				array_push($suggestions, ...($listed[$field['group']] ?? []));
				continue;
			}

			if($query === '') {
				continue;
			}

			if(isset($field['text'])) {

				// Le délimiteur `~` échappé, l'expression est celle que le JS lit par `new RegExp()`.
				if(isset($field['pattern']) and preg_match('~'.str_replace('~', '\~', $field['pattern']).'~u', $query) !== 1) {
					continue;
				}

				$suggestions[] = [
					'group' => $field['group'],
					'label' => str_replace('{value}', $query, $field['text']),
					'url' => self::getSearchUrl($url, $others + [$name => $query]),
				];

			} else {

				// Ni `sub`, ni `vignette`, ni `friend` : le JS les pose en HTML, et un libellé vient d'une saisie.
				foreach($field['search']($query) as $value => $label) {

					$suggestion = [
						'group' => $field['group'],
						'value' => (string)$value,
						'label' => $label,
						'url' => self::getSearchUrl($url, [$name => (string)$value] + $others),
					];

					if($field['partial'] ?? FALSE) {
						$suggestion['partial'] = TRUE;
					}

					$suggestions[] = $suggestion;

				}

			}

		}

		return $suggestions;

	}

	// La valeur d'un critère telle que l'adresse la porte. Un zéro en est une (« À livrer aujourd'hui ») : seuls
	// l'absence, la chaîne vide et le faux d'une case ne posent rien.
	private static function getSearchQuery(\Search $search, array $fields): array {

		$query = [];

		foreach($fields as $field) {

			$value = $search->get($field['name']);

			if($value === NULL or $value === FALSE or $value === '') {
				continue;
			}

			$query[$field['name']] = ($value === TRUE) ? '1' : (string)$value;

		}

		return $query;

	}

	private static function getSearchLabel(array $field, string $value): string {

		if(isset($field['text'])) {
			return str_replace('{value}', $value, $field['text']);
		}

		foreach($field['values'] as $key => $label) {
			if((string)$key === $value) {
				return $field['tokens'][$key] ?? $label;
			}
		}

		return (isset($field['format']) ? $field['format']($value) : NULL) ?? s("{group} {value}", ['group' => $field['group'], 'value' => $value]);

	}

	// L'adresse de la liste vient de la requête (`LIME_REQUEST_PATH`) et va telle quelle dans un `href` : ce qu'un
	// navigateur encode toujours dans un chemin y est encodé ici, pour un client qui l'enverrait en clair.
	private static function getSearchUrl(string $url, array $query): string {

		$url = str_replace(['"', '\'', '<', '>'], ['%22', '%27', '%3C', '%3E'], $url);

		if($query === []) {
			return $url;
		}

		return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query);

	}

	// L'adresse d'un symbole du sprite des icônes, celle que `\Asset::icon()` pose, pour une suggestion qui le porte
	// en `icon` : le JS n'y ajoute que le `<use>`.
	private static function getIconUrl(string $name): string {
		return \Asset::directory('util').'/lib/bootstrap-icons-1.13.1.svg#'.$name;
	}

	private static function getSearchTyped(string $url, string $name): string {
		return $url.(str_contains($url, '?') ? '&' : '?').rawurlencode($name).'={value}';
	}

	private static function getToken(array $token): string {

		$h = '<a class="util-omnibox-token'.(($token['done'] ?? FALSE) === TRUE ? ' is-done' : '').'"';
		$h .= ' data-group="'.encode($token['group'] ?? '').'"';
		$h .= ' data-value="'.encode($token['value'] ?? $token['label']).'"';
		$h .= ' data-label="'.encode($token['label']).'"';
		if(isset($token['url'])) {
			$h .= ' href="'.$token['url'].'"';
		} else {
			$h .= ' tabindex="0"';
		}
		$h .= '><span class="util-omnibox-token-label">'.encode($token['label']).'</span>'.\Asset::icon('x-lg').'</a>';

		return $h;

	}

	/**
	 * La rangée des jetons d'une boîte repliée. Elle reste dans la boîte, que le JS lit pour savoir ce qui est
	 * posé, et c'est l'en-tête qui la place sous le titre.
	 *
	 * Le décompte y est recopié pour le téléphone, où il passe en tête de la rangée : le champ n'y a que la
	 * largeur de l'écran, que le texte tapé doit garder.
	 */
	private static function getFoldedTokens(array $tokens, ?string $count, ?string $clear): string {

		$h = '<div class="util-omnibox-tokens">';

			foreach($tokens as $token) {
				$h .= self::getToken($token);
			}

			$h .= '<a class="util-omnibox-clear-all"';
			if($clear !== NULL) {
				$h .= ' href="'.$clear.'"';
			}
			$h .= '>'.s("Tout effacer").'</a>';

			if($count !== NULL and $count !== '') {
				$h .= '<span class="util-omnibox-tokens-count">'.encode($count).'</span>';
			}

		$h .= '</div>';

		return $h;

	}

	private static function getClear(?string $clear): string {

		$h = '<a class="util-omnibox-clear"';
		if($clear !== NULL) {
			$h .= ' href="'.$clear.'"';
		}
		$h .= '>'.\Asset::icon('x-lg').'</a>';

		return $h;

	}

}
