<?php
namespace main;

class DesignUi {

	/**
	 * ⚠️ Le titre est facultatif depuis le 12/09/2026 : la carte sert aussi un contenu qui n'en a
	 * pas, comme une liste dont le titre est celui du panneau qui la porte. Un titre
	 * vide y laissait une ligne et son `margin-bottom` de 0,25 rem sous le liseré.
	 *
	 * `$class` s'ajoute aux classes de la carte, `$margin` à la grille qui l'enveloppe ; une marge vide
	 * pose la carte sans écart, quand le conteneur donne déjà le sien. `$grid` à FALSE rend la carte
	 * seule, pour une grille util-cards que l'appelant ouvre sur plusieurs cartes : `$margin` n'a alors
	 * pas d'effet. `$aside` suit le libellé dans le titre, qui est un flex : un montant, des boutons, un
	 * tampon, que l'appelant pousse à droite s'il le veut. `$icon` nomme l'icône posée avant le libellé,
	 * hors de son span, dont le flex l'écarte : une icône écrite dans `$title` y collerait au texte. Sans
	 * titre, ni `$aside` ni `$icon` ne s'affichent. `$attributes` passe par
	 * `attrs()` sur la carte et refuse class et id, qui ont leur paramètre.
	 */
	public static function getAccentCard(string $color, ?string $id, ?string $title, string $content, string $class = '', string $margin = 'mb-2', bool $grid = TRUE, string $aside = '', string $icon = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes) or array_key_exists('id', $attributes)) {
			throw new \Exception('The class and the id of an accent card go through $class and $id');
		}

		$h = '<div class="util-card util-card-accent '.self::getAccentClass($color).($class === '' ? '' : ' '.$class).'"'.($id !== NULL ? ' id="'.$id.'"' : '').($attributes === [] ? '' : ' '.attrs($attributes)).'>';

			if($title !== NULL) {
				$h .= '<div class="util-card-title">'.($icon === '' ? '' : \Asset::icon($icon)).'<span>'.$title.'</span>'.$aside.'</div>';
			}

			$h .= $content;

		$h .= '</div>';

		if($grid === FALSE) {
			return $h;
		}

		return '<div class="util-cards'.($margin === '' ? '' : ' '.$margin).'">'.$h.'</div>';

	}

	/**
	 * La classe de couleur d'une carte à accent, que `getAccentCard()` pose sur la carte et qu'un menu échange sur une
	 * carte déjà rendue (`BlockTypeUi::getVariantClass()`) : la chaîne ne s'écrit qu'ici.
	 */
	public static function getAccentClass(string $color): string {
		return 'util-card-accent-'.$color;
	}

	/**
	 * Une carte à geste : ce que la page demande de faire, et les boutons qui le font. Elle s'ouvre sur
	 * une accroche, `$title`, que précède son chiffre `$value` en grand, ou à défaut `$image`, le logo
	 * de ce que la carte propose ; la phrase `$text` dit ensuite de quoi il s'agit. Une accroche qui se
	 * suffit avec son chiffre la laisse vide, et la carte passe alors au bouton.
	 *
	 * Le ton, choisi par l'appelant (NULL, `info`, `warning` ou `danger`), se lit sur l'encre du chiffre,
	 * ou sur le tampon `$stamp`, un mot frappé sur le bord du haut : sans l'un ni l'autre, il ne se voit
	 * pas. Sous un tampon, l'appelant pose sur le bouton de `$buttons` le contour du ton
	 * (`btn-outline-danger`, `btn-outline-warning`, `btn-outline-secondary` pour info), et
	 * `btn-outline-primary` sinon. Sans bouton, quand le geste se fait ailleurs sur la page, la carte
	 * s'arrête à sa phrase.
	 *
	 * Le bouton est un contour tant que l'écran avance sans la carte. Il est plein, `btn-primary btn-lg`,
	 * quand il est le premier geste de la fenêtre, ce qu'on fait d'abord en ouvrant l'écran (la reprise des
	 * séries du plan de culture) : tous les boutons de la carte passent alors en `btn-lg`, le second
	 * (« Ignorer ») restant un contour. Deux choix égaux portent chacun leur plein.
	 *
	 * `$body`, quand l'appelant en pose un, vient entre la phrase et les boutons : la liste de lignes que
	 * la carte porte (les espèces vendues sans ligne dans la liste des récoltes).
	 *
	 * ⚠️ À l'inverse de `getAccentCard()`, la carte se rend sans sa grille : elle vit en rangée, dans
	 * une `util-cards-fit` que l'appelant ouvre une fois pour toutes ses cartes. Le tampon fait
	 * descendre la rangée entière, ce qu'une grille par carte casserait.
	 */
	public static function getActionCard(?string $tone, string $title, string $text, string $buttons, ?string $value = NULL, string $image = '', ?string $stamp = NULL, string $body = ''): string {

		$h = '<div class="util-card util-card-action'.self::getActionCardTone($tone).'">';

			$h .= '<div class="util-card-title">';
				$h .= ($value !== NULL) ? '<span class="util-figure-value">'.$value.'</span>' : $image;
				$h .= '<span>'.$title.'</span>';
			$h .= '</div>';

			// Un chiffre que son accroche suffit à dire se passe de phrase, et un paragraphe vide
			// garderait sa marge entre l'accroche et le bouton.
			if($text !== '') {
				$h .= '<p>'.$text.'</p>';
			}

			if($stamp !== NULL) {
				$h .= '<span class="util-stamp">'.$stamp.'</span>';
			}

			$h .= $body;

			if($buttons !== '') {
				$h .= '<div class="util-card-buttons util-card-foot">'.$buttons.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	private static function getActionCardTone(?string $tone): string {

		return match($tone) {
			NULL => '',
			'info' => ' util-card-action-info',
			'warning' => ' util-card-action-warning',
			'danger' => ' util-card-action-danger',
		};

	}

	/**
	 * Une entrée de liste qui mène à une page ou à un téléchargement, en util-deck (réglages, exports,
	 * échantillons, périodes) : l'icône de son domaine, son intitulé, la ligne qui dit ce qu'il y a derrière,
	 * et le chevron, ou le crayon avec `$edit` quand elle ouvre le formulaire de modification de l'objet plutôt
	 * qu'une page.
	 * `$more`, déjà encodé, suit la phrase dans le corps, comme dans getDeckHead() : des util-deck-figures,
	 * une annotation.
	 *
	 * ⚠️ `data-ajax-download` ne fonctionne que sur un lien (`framework/util/static/js/form.js`) :
	 * un export doit donc rester une balise `a`, ce qu'est un util-deck de nature « lien ».
	 */
	public static function getDeckEntry(string $url, string $icon, string $domain, string $title, string $text = '', bool $download = FALSE, bool $edit = FALSE, string $more = ''): string {

		$h = '<a href="'.$url.'" class="util-deck"'.($download ? ' data-ajax-download data-waiter' : '').'>';
			$h .= self::getDeckHead($icon, $domain, $title, $text, $edit ? 'pencil' : 'chevron-right', more: $more);
		$h .= '</a>';

		return $h;

	}

	/**
	 * Un cadre de deck sans tête, toujours ouvert : `$body`, déjà encodé, dans le pli d'un util-deck util-deck-open,
	 * pour une liste de rangs (util-deck-row) qu'aucun titre de deck n'introduit, le titre de l'écran ou de la section
	 * la nommant déjà. Un deck qui a une tête, qui se replie ou qui porte des bandes s'écrit avec getDeckHead().
	 * `$class` s'ajoute après util-deck-open (un modificateur comme util-deck-sm, une marge, une marque de package),
	 * `$attributes` passe par `attrs()` sur le cadre et `$foldAttributes` sur le pli, pour un script qui s'y branche.
	 */
	public static function getDeckFold(string $body, string $class = '', array $attributes = [], array $foldAttributes = []): string {

		if(array_key_exists('class', $attributes) or array_key_exists('class', $foldAttributes)) {
			throw new \Exception('The class of a deck fold goes through $class');
		}

		$h = '<div class="util-deck util-deck-open'.($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';
			$h .= '<div class="util-deck-fold"'.($foldAttributes === [] ? '' : ' '.attrs($foldAttributes)).'>'.$body.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête d'un util-deck : l'icône ronde dans la couleur de son domaine, l'intitulé et sa phrase,
	 * puis `$aside` et la flèche `$arrow` s'il y en a. `$title`, `$text` et `$aside` sont du HTML,
	 * déjà encodé par l'appelant. L'aside se place entre le corps et la flèche, comme sur la fiche.
	 * `$large` pose l'icône en util-icon-lg ; le reste se lit comme dans getDeckHeadVisual().
	 */
	public static function getDeckHead(string $icon, string $domain, ?string $title, string|array $text = '', string $arrow = '', ?string $aside = NULL, string $kicker = '', string $more = '', string $after = '', ?string $url = NULL, bool|string $heading = FALSE, bool $large = FALSE, ?string $arrowUrl = NULL, ?string $fold = NULL, array $attributes = [], array $titleAttributes = [], array $asideAttributes = [], array $arrowAttributes = [], array $chevronAttributes = [], ?string $toggle = NULL): string {
		return self::getDeckHeadVisual('<div class="util-icon util-icon-round util-icon-'.$domain.($large ? ' util-icon-lg' : '').'">'.\Asset::icon($icon).'</div>', $title, $text, $arrow, $aside, $kicker, $more, $after, $url, $heading, $arrowUrl, $fold, $attributes, $titleAttributes, $asideAttributes, $arrowAttributes, $chevronAttributes, $toggle);
	}

	/**
	 * La tête d'un util-deck dont l'appelant pose lui-même ce qui ouvre la ligne, `$visual`, en HTML, ou
	 * rien quand la tête n'a rien à identifier : une tête de mois, de jour, de semaine. Un logo ou un
	 * calendrier qui porte l'information à la place de l'icône passe aussi par là, comme une poignée de
	 * tri. Une tête qui a quelque chose à identifier prend `getDeckHead()` et son icône ronde. `$title`,
	 * `$text`, `$aside`, `$kicker`, `$more`, `$after`, `$url`, `$arrowUrl`, `$fold` et `$toggle` arrivent
	 * déjà encodés par l'appelant.
	 *
	 * Le corps se lit dans l'ordre où il se pose : `$kicker`, le surtitre ou ce qui ouvre le corps avant
	 * le titre, le titre, un `p` par entrée non vide de `$text` quand c'est un tableau, puis `$more`, ce qui suit la
	 * phrase (util-deck-figures, annotation, complément). Un titre `NULL` ne pose pas de util-deck-title,
	 * pour un corps qu'une phrase ou un nom de ligne suffit à dire. Avec `$url`, le corps est un lien.
	 * `$heading` à TRUE écrit le titre comme ceux des pages publiques ; une balise (`'h3'`) l'écrit dans
	 * cette balise, pour un titre qui prend sa place dans le plan de la page.
	 *
	 * Un `$aside` vide ne pose pas de colonne, comme `NULL` : une ligne sans aside ne s'aligne sur rien.
	 *
	 * Après le corps viennent l'aside, `$after`, ce qui se pose entre le corps et la flèche sans être un
	 * aside (des portes en util-deck-doors, une util-deck-aside-list, des util-deck-colors, un aperçu),
	 * puis la flèche, un lien vers `$arrowUrl` quand elle mène seule quelque part.
	 *
	 * `$fold` fait de la tête celle d'un dépliable qui porte des gestes, et ne peut donc pas être un lien
	 * entier : ses attributs, la bascule de getDeckToggle() ou le lien vers la page où le bloc est
	 * ouvert, se posent sur ses deux ouvreurs, le corps en a.util-deck-body et le chevron en fin de tête.
	 * Un lien, reconnu à son href, donne deux a. Une bascule donne le bouton de getDeckChevron(), que le
	 * clavier atteint, et un corps sans adresse, que Tab saute : le pli n'a qu'un arrêt. Il prend le pas
	 * sur `$url`.
	 *
	 * `$toggle` fait de la tête entière la bascule d'un dépliable sans geste : la tête prend
	 * util-deck-head-toggle et porte ses attributs, la bascule de getDeckToggle() ou celle d'un écran qui
	 * retient son pli, et un clic n'importe où sur elle, icône et aside compris, replie le bloc. Son
	 * chevron est le bouton du clavier, sans attribut : le clic d'Entrée ou d'Espace remonte à la tête.
	 * Une tête qui bascule n'est ni un lien ni un dépliable à gestes : `$toggle` exclut `$url`,
	 * `$arrowUrl` et `$fold`.
	 *
	 * `$attributes`, `$titleAttributes`, `$asideAttributes`, `$arrowAttributes` et `$chevronAttributes` se
	 * posent sur la tête, le titre, l'aside, la flèche et le chevron, leur clé `class` s'ajoutant à celle
	 * du composant.
	 */
	public static function getDeckHeadVisual(string $visual, ?string $title, string|array $text = '', string $arrow = '', ?string $aside = NULL, string $kicker = '', string $more = '', string $after = '', ?string $url = NULL, bool|string $heading = FALSE, ?string $arrowUrl = NULL, ?string $fold = NULL, array $attributes = [], array $titleAttributes = [], array $asideAttributes = [], array $arrowAttributes = [], array $chevronAttributes = [], ?string $toggle = NULL): string {

		if($toggle !== NULL and ($url !== NULL or $arrowUrl !== NULL or $fold !== NULL)) {
			throw new \Exception('A toggle goes without url, arrowUrl nor fold');
		}

		if($fold !== NULL) {
			$body = '<a '.self::getDeckAttributes('util-deck-body', []).($fold === '' ? '' : ' '.$fold).'>';
		} else if($url !== NULL) {
			$body = '<a href="'.$url.'" class="util-deck-body">';
		} else {
			$body = '<div class="util-deck-body">';
		}

		$h = '<div '.self::getDeckAttributes('util-deck-head'.($toggle === NULL ? '' : ' util-deck-head-toggle'), $attributes).($toggle === NULL ? '' : ' '.$toggle).'>';
			$h .= $visual;
			$h .= $body;
				$h .= $kicker;
				if($title !== NULL) {
					$tag = is_string($heading) ? $heading : 'div';
					$h .= '<'.$tag.' '.self::getDeckAttributes('util-deck-title'.($heading === TRUE ? ' util-deck-title-heading' : ''), $titleAttributes).'>'.$title.'</'.$tag.'>';
				}
				foreach((array)$text as $paragraph) {
					if($paragraph !== '') {
						$h .= '<p>'.$paragraph.'</p>';
					}
				}
				$h .= $more;
			$h .= ($fold === NULL and $url === NULL) ? '</div>' : '</a>';
			if($aside !== NULL and $aside !== '') {
				$h .= '<div '.self::getDeckAttributes('util-deck-aside', $asideAttributes).'>'.$aside.'</div>';
			}
			$h .= $after;
			if($arrow !== '') {
				$h .= ($arrowUrl === NULL)
					? '<div '.self::getDeckAttributes('util-deck-arrow', $arrowAttributes).'>'.\Asset::icon($arrow).'</div>'
					: '<a href="'.$arrowUrl.'" '.self::getDeckAttributes('util-deck-arrow', $arrowAttributes).'>'.\Asset::icon($arrow).'</a>';
			}
			if($fold !== NULL) {
				$h .= (preg_match('/(^|\s)href="/', $fold) === 1)
					? '<a '.self::getDeckAttributes('util-deck-chevron', $chevronAttributes).' '.$fold.'>'.\Asset::icon('chevron-down').'</a>'
					: self::getDeckChevron($chevronAttributes, $fold);
			}
			if($toggle !== NULL) {
				$h .= self::getDeckChevron($chevronAttributes);
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le chevron d'un dépliable, un bouton que Tab atteint et qu'Entrée ou Espace pressent. `$toggle` porte sa
	 * bascule, déjà encodée. Vide, le clic remonte au bloc qui l'écoute : la tête de getDeckHeadVisual(), ou
	 * celle d'un écran qui se déplie sans être un util-deck. Un chevron dans un lien reste un
	 * span.util-deck-chevron, un lien ne pouvant pas contenir de bouton.
	 */
	public static function getDeckChevron(array $attributes = [], string $toggle = ''): string {
		return '<button type="button" '.self::getDeckAttributes('util-deck-chevron', $attributes).($toggle === '' ? '' : ' '.$toggle).'>'.\Asset::icon('chevron-down').'<span class="util-icon-name">'.s("Déplier ou replier").'</span></button>';
	}

	/**
	 * Les attributs d'un élément d'un composant (la tête d'un util-deck, la racine d'un util-layout-aside, une case
	 * d'une ligne de panier), la classe du composant en tête, celle de l'appelant à sa suite. Sans classe de part ni
	 * d'autre, l'élément n'en porte pas, comme la case du montant d'une ligne de panier.
	 */
	private static function getDeckAttributes(string $class, array $attributes): string {

		if(($attributes['class'] ?? '') !== '') {
			$class = ($class === '') ? $attributes['class'] : $class.' '.$attributes['class'];
		}

		unset($attributes['class']);

		return attrs(($class === '' ? [] : ['class' => $class]) + $attributes);

	}

	/**
	 * Une tuile dont la date est l'objet, `util-tile-calendar` : la feuille, son mot au-dessus du jour et du mois, puis
	 * le corps, titre, texte et bouton, rendu par l'appelant. `$more` suit la date dans la feuille (un logo blanc en
	 * `util-tile-calendar-logo`), `$class` porte la marge ou une classe du package, jamais une classe de la tuile.
	 */
	public static function getTileCalendar(string $banner, string $date, string $body, string $more = '', string $class = ''): string {

		if(preg_match('/(?<![\w-])util-tile-calendar/', $class) === 1) {
			throw new \Exception('The tile is set by getTileCalendar(), not by $class');
		}

		$h = '<div class="util-tile-calendar'.($class === '' ? '' : ' '.$class).'">';

			$h .= '<div class="util-tile-calendar-date">';
				$h .= '<span class="util-tile-calendar-banner">'.$banner.'</span>';
				$h .= self::getTileCalendarDate($date);
				$h .= $more;
			$h .= '</div>';

			$h .= '<div class="util-tile-calendar-body">'.$body.'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le jour et le mois d'une date en toutes lettres, tels qu'une feuille de calendrier les porte, `util-tile-calendar`
	 * ou une carte qui en reprend les tailles. L'appelant les range.
	 */
	public static function getTileCalendarDate(string $date): string {

		$h = '<span class="util-tile-calendar-day">'.(int)substr($date, 8, 2).'</span>';
		$h .= '<span class="util-tile-calendar-month">'.\util\DateUi::getMonthName((int)substr($date, 5, 2)).'</span>';

		return $h;

	}

	/**
	 * Des étapes numérotées à suivre dans l'ordre, reliées par un trait, `util-procedure` : `$steps` les étapes, rendues par
	 * getProcedureStep() et mises bout à bout. `$variant` choisit le repère de chaque étape : vide, un numéro ; `check`, une
	 * coche et pas de trait, pour des critères qui ne se suivent pas ; `icon`, l'icône de l'étape à la place du numéro ;
	 * `dots`, un point sans numéro, pour des jalons datés ; `tint`, la teinte du bloc, une pastille plus grande et des
	 * numéros « 01 », « 02 ». `$start` est le premier numéro d'une suite qui reprend celle d'une autre liste, pour `tint`
	 * seulement. `$class` porte la marge ou la classe du package, `$attributes` ses data-* ; la classe
	 * des étapes ne passe jamais par là.
	 */
	public static function getProcedure(string $steps, string $variant = '', ?int $start = NULL, string $class = '', array $attributes = []): string {

		if(in_array($variant, ['', 'check', 'icon', 'dots', 'tint'], TRUE) === FALSE) {
			throw new \Exception('Unknown procedure variant');
		}

		if($start !== NULL and $variant !== 'tint') {
			throw new \Exception('Only a tinted procedure starts at a given number');
		}

		if(array_key_exists('class', $attributes) or array_key_exists('style', $attributes)) {
			throw new \Exception('The class and the style of a procedure are set by getProcedure()');
		}

		$attributes = ['class' => 'util-procedure'.($variant === '' ? '' : ' util-procedure-'.$variant).($class === '' ? '' : ' '.$class)] +
			(($variant === 'tint') ? ['style' => '--marker-size: 2.75rem; --marker-counter: decimal-leading-zero; --marker-start: '.($start ?? 1)] : []) +
			$attributes;

		return '<ol '.attrs($attributes).'>'.$steps.'</ol>';

	}

	/**
	 * Une étape d'une procédure : `$content` tout ce qui la suit, du HTML libre, rangé dans la seconde colonne sous la
	 * pastille. `$title` est le titre de l'étape, un h4 (getProcedureTitle()) ; `$icon` l'icône déjà rendue d'une procédure
	 * `icon`, posée en premier enfant, le titre et le contenu se rangeant alors ensemble dans la seconde colonne. `$tint` est
	 * la valeur CSS de la pastille d'une procédure `dots`, `$open` marque la dernière étape, celle qui reste à faire.
	 * `$attributes` passe par `attrs()` : un id, des data-*, et une `class` qui s'ajoute à celle de l'étape.
	 */
	public static function getProcedureStep(string $content, string $title = '', string $icon = '', ?string $tint = NULL, bool $open = FALSE, array $attributes = []): string {

		if($tint !== NULL and array_key_exists('style', $attributes)) {
			throw new \Exception('The tint of a step is its style');
		}

		$class = 'util-procedure-step'.($open ? ' util-procedure-step-open' : '');

		if(($attributes['class'] ?? '') !== '') {
			$class .= ' '.$attributes['class'];
		}

		unset($attributes['class']);

		$attributes = ['class' => $class] + (($tint === NULL) ? [] : ['style' => '--marker-background: '.$tint]) + $attributes;

		$body = ($title === '' ? '' : self::getProcedureTitle($title)).$content;

		if($icon !== '' and $title !== '') {
			$body = '<div>'.$body.'</div>';
		}

		return '<li '.attrs($attributes).'>'.$icon.$body.'</li>';

	}

	/**
	 * Le titre d'une étape, écrit seul quand l'étape est rendue en plusieurs morceaux (l'éditeur de blocs).
	 */
	public static function getProcedureTitle(string $title): string {
		return '<h4 class="util-procedure-title">'.$title.'</h4>';
	}

	/**
	 * Les sous-étapes d'une étape, lettrées « a. », « b. » sous son texte, `util-procedure-sub` : `$substeps` les
	 * getProcedureSubstep() mises bout à bout.
	 */
	public static function getProcedureSub(string $substeps): string {
		return '<ol class="util-procedure-sub">'.$substeps.'</ol>';
	}

	/**
	 * Une sous-étape : `$content` son texte. `$attributes` passe par `attrs()` et refuse class, que la fonction pose.
	 */
	public static function getProcedureSubstep(string $content, array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a substep is set by getProcedureSubstep()');
		}

		return '<li '.attrs(['class' => 'util-procedure-substep'] + $attributes).'>'.$content.'</li>';

	}

	/**
	 * Les pages ou les pièces d'un document en vignettes, `util-previews` : `$items` les vignettes, rendues par
	 * getPreviewsItem() et getPreviewsAdd(). `$large` agrandit les vignettes quand elles sont le seul contenu du panneau,
	 * sans page en grand à côté. `$class` porte la marge, l'état ou la marque que lit le script du package, jamais une
	 * classe des vignettes, et `$attributes` passe par `attrs()` les data-* de ce script.
	 */
	public static function getPreviews(string $items, bool $large = FALSE, string $class = '', array $attributes = []): string {

		self::checkPreviewsClass($class, $attributes);

		return '<div class="util-previews'.($large ? ' util-previews-large' : '').($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$items.'</div>';

	}

	/**
	 * Une vignette : `$preview`, l'image ou l'icône posée dans le cadre de l'aperçu, puis son libellé. `$detail` ouvre la
	 * forme sur deux lignes, le libellé en gras et `$detail` en annotation dessous, chacune coupée à la largeur de la
	 * vignette ; vide, la seconde ligne reste posée pour un gabarit qu'un script remplit. Le libellé d'une ligne n'est pas
	 * coupé, le refus que `Lime.Alert` y écrit devant se lire en entier. `$label` et `$detail` sont du HTML.
	 *
	 * `$url` fait de la vignette un lien qui ouvre le fichier dans un nouvel onglet. `$fields` porte les champs cachés que
	 * la vignette poste avec le formulaire, `$remove` sa croix, rendue par getPreviewsRemove(), que les scripts lisent en
	 * enfant direct de la vignette. `$selected` cercle la page montrée en grand à côté. `$attributes` passe par `attrs()`
	 * et refuse class, que la fonction pose.
	 */
	public static function getPreviewsItem(string $preview, string $label = '', ?string $detail = NULL, ?string $url = NULL, string $remove = '', bool $selected = FALSE, array $attributes = [], string $fields = ''): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a preview is set by getPreviewsItem()');
		}

		$attributes = ['class' => 'util-previews-item'.($selected ? ' util-previews-selected' : '')] + ($url === NULL ? [] : ['href' => $url, 'target' => '_blank']) + $attributes;
		$tag = ($url === NULL) ? 'div' : 'a';

		$h = '<'.$tag.' '.attrs($attributes).'>';

			$h .= '<div class="util-preview util-preview-photo">'.$preview.'</div>';

			if($detail !== NULL) {
				$h .= '<span class="util-text-ellipsis"><b>'.$label.'</b><br><span class="util-annotation">'.$detail.'</span></span>';
			} else if($label !== '') {
				$h .= '<span>'.$label.'</span>';
			}

			$h .= $fields;
			$h .= $remove;

		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * La vignette qui ajoute, après la dernière : `$icon` nomme l'icône de son cadre pointillé, `$label` la dit dessous.
	 * Elle porte le champ de fichier qu'elle ouvre (`$input`, la vignette est alors un label), ou mène au sélecteur d'une
	 * autre pièce (`$url`, un lien) : les scripts du package la lisent par cette balise. `$class` porte l'état ou la
	 * marque du script, jamais une classe des vignettes, `$attributes` ses data-*.
	 */
	public static function getPreviewsAdd(string $icon, string $label, string $input = '', ?string $url = NULL, string $class = '', array $attributes = []): string {

		self::checkPreviewsClass($class, $attributes);

		if($input !== '' and $url !== NULL) {
			throw new \Exception('A preview that adds either holds a file input or leads to a selector');
		}

		$attributes = ['class' => 'util-previews-item util-previews-add'.($class === '' ? '' : ' '.$class)] + ($url === NULL ? [] : ['href' => $url]) + $attributes;
		$tag = ($url === NULL) ? 'label' : 'a';

		$h = '<'.$tag.' '.attrs($attributes).'>';
			$h .= '<div class="util-preview util-preview-photo">'.\Asset::icon($icon).'</div>';
			$h .= '<span>'.$label.'</span>';
			$h .= $input;
		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * La croix qui retire une vignette, ou la ligne d'une liste de fichiers (`DropUi::getRemove()`). `$name`, du HTML, la
	 * nomme pour un lecteur d'écran et reste masqué à l'œil : une croix sans nom est un bouton muet. `$attributes` porte
	 * le geste, `data-ajax`, `onclick` ou la marque du script, et refuse class ; `$hidden` cache la croix d'un gabarit qui
	 * ne la montre qu'au refus.
	 */
	public static function getPreviewsRemove(string $name, array $attributes = [], bool $hidden = FALSE): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a remove cross is set by getPreviewsRemove()');
		}

		return '<a '.attrs(['class' => 'util-previews-remove'.($hidden ? ' hide' : '')] + $attributes).'>'.\Asset::icon('x-lg').'<span class="util-previews-remove-name">'.$name.'</span></a>';

	}

	// Une variante des vignettes passe par son argument, jamais par une classe que l'appelant recopierait
	private static function checkPreviewsClass(string $class, array $attributes): void {

		if(
			preg_match('/(?<![\w-])util-previews?(?![\w])/', $class) === 1 or
			array_key_exists('class', $attributes)
		) {
			throw new \Exception('The previews are set by their function, not by $class nor $attributes');
		}

	}

	/**
	 * L'attribut qui déplie et replie un util-deck au clic sur l'élément qui le porte. `$container`
	 * nomme la classe du bloc qui bascule, util-deck-slot pour un emplacement d'un deck à plusieurs.
	 */
	public static function getDeckToggle(string $container = 'util-deck'): string {
		return attr('onclick', 'this.closest(".'.$container.'").classList.toggle("util-deck-open")');
	}

	/**
	 * Un chiffre d'un util-deck, sous son intitulé. Ils s'alignent d'un bloc à l'autre, c'est ce qui
	 * les rend comparables : la forme est donc la même d'une liste à l'autre. Chaque ligne de
	 * `$annotations` suit la valeur en util-annotation, une précision grisée sous le chiffre.
	 */
	public static function getDeckFigure(string $key, string $value, array $annotations = []): string {

		$h = '<div class="util-deck-figure"><span class="util-deck-key">'.$key.'</span><span class="util-deck-value">'.$value.'</span>';

		foreach($annotations as $annotation) {
			$h .= '<span class="util-annotation">'.$annotation.'</span>';
		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une cellule d'une util-deck-cells : son pictogramme, son libellé en tête puis sa réponse. Sans
	 * libellé (`$label` à NULL), la réponse est un chiffre qui se lit seul et prend la tête de la cellule,
	 * en util-deck-cell-figure. `$detail` la précise sur une ligne dessous. Une cellule sans réponse
	 * n'est pas rendue : les autres prennent sa place. Les textes sont du HTML déjà encodé.
	 */
	public static function getDeckCell(?string $label, string $value, string $icon = '', string $detail = ''): string {

		if($value === '') {
			return '';
		}

		$h = '<div class="util-deck-cell'.($label === NULL ? ' util-deck-cell-figure' : '').'">';
			if($icon !== '') {
				$h .= \Asset::icon($icon);
			}
			$h .= '<div>';
				$h .= ($label === NULL) ? '<strong>'.$value.'</strong>' : '<strong>'.$label.'</strong>'.$value;
				if($detail !== '') {
					$h .= '<div class="util-annotation util-annotation-long">'.$detail.'</div>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une tuile d'un util-figures : la valeur en gros, son intitulé dessous. Avec `$url`, la tuile est un
	 * lien vers la liste qu'elle compte. `$value` et `$label` sont du HTML, déjà encodé par l'appelant, et
	 * NULL n'écrit pas l'élément : une tuile sans chiffre tant que rien n'est compté, un chiffre qui se lit
	 * seul. Une chaîne vide écrit l'élément vide, qu'un script remplit.
	 * `$tone` dit comment la tuile se lit parmi ses voisines : `muted` la fait reculer, `selected` marque
	 * celle qui filtre ce qui suit, et `todo`, `warning`, `danger` ou `order` la font ressortir dans la
	 * teinte de ce qu'elle attend. `info` la teint sans la presser : son geste attend une autre étape, comme
	 * une validation de caisse qui attend l'import de la période. `state` seul ne teint rien et fonce
	 * seulement la valeur (sous un parent accentué, il prendrait son accent) : la tuile garde sa place quand
	 * rien n'attend, et prend sa teinte par l'un des cinq quand un geste attend. `negative` ne pose que l'encre danger sur la valeur, sans
	 * fond : un solde sous zéro n'attend aucun geste.
	 * `$annotation` précise la valeur, sous elle et son intitulé. `$labelTop` pose l'intitulé au-dessus de
	 * la valeur, en util-figure-label-top, et `$sublabel`, qui ne se pose qu'avec lui, écrit un second
	 * intitulé sous la valeur. `$more` reçoit du HTML déjà rendu, posé en dernier : la variation de getFigureVariation(),
	 * une seconde annotation, une erreur de formulaire.
	 * `$attributes` se pose sur la tuile, avant sa classe ; une tuile qui ne mène que par `data-ajax` est un
	 * lien sans adresse. `$class` ajoute une classe du package ou un utilitaire, jamais une classe de la
	 * famille, qui passe par les arguments ; seule util-figure-top-plain, qu'aucun argument ne porte, y passe
	 * avec `$labelTop` : l'intitulé en tête prend la taille, la graisse, l'encre et la marge de l'intitulé ordinaire,
	 * pour une valeur qui porte seule le gras.
	 */
	public static function getFigure(?string $value, ?string $label, ?string $url = NULL, string $tone = '', string $annotation = '', bool $labelTop = FALSE, string $sublabel = '', string $more = '', array $attributes = [], string $class = ''): string {

		$tag = ($url === NULL and array_key_exists('data-ajax', $attributes) === FALSE) ? 'div' : 'a';

		return '<'.$tag.self::getFigureAttributes($url, $attributes).' class="util-figure'.self::getFigureTone($tone).($class === '' ? '' : ' '.$class).'">'.self::getFigureBody($value, $label, $annotation, $labelTop, $sublabel, $more, $tone === 'negative').'</'.$tag.'>';

	}

	/**
	 * Une tuile d'un util-figures dont la valeur se saisit sur place : `$quick`, une boîte rendue par
	 * QuickInlineUi::get(), tient la place de util-figure-value, et son intitulé, `$annotation` et
	 * `$labelTop` se lisent comme dans getFigure(). L'appelant habille sa valeur en util-figure-value dans le
	 * lien de QuickInlineUi::open(), jamais la boîte entière, pour que le champ garde la police du texte ;
	 * quand la valeur manque, util-figure-value porte un small autour de QuickInlineUi::action() (« Ajouter »).
	 * `$quick` peut aussi être un bouton qui tient lieu de valeur, dans une tuile en retrait (`$tone` à
	 * `muted`). `$tone` reprend ceux de getFigure(), sauf `negative`, qui teint une valeur que l'appelant rend ici.
	 * `$more`, `$attributes` et `$class` se lisent comme dans getFigure(), sauf `data-ajax` et `href` : la
	 * tuile porte un champ ou un bouton, et ne peut donc pas être elle-même un lien.
	 */
	public static function getFigureQuick(string $quick, string $label, string $annotation = '', bool $labelTop = FALSE, string $tone = '', string $more = '', array $attributes = [], string $class = ''): string {

		if($tone === 'negative') {
			throw new \Exception('A quick figure has no negative tone');
		}

		if(array_key_exists('data-ajax', $attributes) or array_key_exists('href', $attributes)) {
			throw new \Exception('A quick figure holds a field or a button, it is not a link');
		}

		return '<div'.self::getFigureAttributes(NULL, $attributes).' class="util-figure'.self::getFigureTone($tone).($class === '' ? '' : ' '.$class).'">'.self::getFigureLayout($quick, $label, $annotation, $labelTop, more: $more).'</div>';

	}

	/**
	 * Une tuile d'un util-figures dont le chiffre court vers un plafond, le plafond d'appels de l'API ou
	 * les envois d'une semaine : la valeur suivie du plafond (« 12 / 50 »), son intitulé, puis la jauge.
	 * Le plafond suit le chiffre plutôt que d'occuper une ligne de cible, ce qui retire une ligne à la
	 * tuile. La jauge passe à l'orange à 80 % du plafond ; une fois le plafond atteint, elle passe au
	 * rouge et `$reached` s'écrit au-dessus d'elle, précédé d'une icône, au rouge des textes posés sur un
	 * fond teinté : le rouge pur ne tient que 4,21:1 sur le fond de la tuile. `$reached` reste court
	 * (« Plafond atteint ») : ce qui arrive une fois le plafond atteint se dit dans le texte de l'écran.
	 * Comme `$label` et `$annotation`, c'est du HTML déjà encodé. `$limit` est strictement positif.
	 * `$annotation` précise la valeur, sous elle et son intitulé, au-dessus de la jauge, pour que la
	 * jauge reste la dernière ligne de la tuile. Un chiffre qui vise un objectif, qu'on est content
	 * d'atteindre, n'a pas ces couleurs : il passe par getFigureTarget().
	 */
	public static function getFigureLimit(int $value, int $limit, string $label, string $reached, string $annotation = '', bool $labelTop = FALSE): string {

		if($value >= $limit) {
			$color = 'danger';
		} else {
			$color = ($value >= $limit * 0.8) ? 'warning' : 'primary';
		}

		$display = \util\TextUi::number($value).' <small>/ '.\util\TextUi::number($limit).'</small>';

		$h = '<div class="util-figure">';
			$h .= self::getFigureBody($display, $label, $annotation, $labelTop);
			$h .= '<div class="util-figure-target'.($color === 'danger' ? ' color-danger-on-light' : '').'">';
				if($color === 'danger') {
					$h .= \Asset::icon('exclamation-triangle-fill').' '.$reached;
				}
				$h .= self::getProgress([[$value, $color]], $limit);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une tuile d'un util-figures dont le chiffre vise un objectif, qu'on est content d'atteindre : la valeur suivie de
	 * l'objectif (« 14 200 € / 20 000 € »), son intitulé, puis la jauge verte du chemin fait, que `$percent` remplit,
	 * borné entre 0 et 100. `$value` et `$target` sont du HTML déjà formaté par l'appelant, et `$label`,
	 * `$annotation` et `$labelTop` se lisent comme dans getFigureLimit(), qui rend un plafond à ne pas dépasser.
	 * Sans chemin à mesurer, `$percent` à NULL, la cible s'écrit en texte sous l'intitulé, sans jauge : « sur 40 jours
	 * saisis », « Sans plafond pour cette structure ».
	 */
	public static function getFigureTarget(string $value, string $target, ?float $percent, string $label, string $annotation = '', bool $labelTop = FALSE): string {

		if($percent === NULL) {
			return '<div class="util-figure">'.self::getFigureBody($value, $label, $annotation, $labelTop).'<div class="util-figure-target">'.$target.'</div></div>';
		}

		$h = '<div class="util-figure">';
			$h .= self::getFigureBody($value.' <small>/ '.$target.'</small>', $label, $annotation, $labelTop);
			$h .= '<div class="util-figure-target">';
				$h .= self::getProgress([[$percent, 'success']]);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les classes d'une tuile ou d'un chiffre en ligne pour leur ton. `negative` n'en pose aucune : il teint la valeur.
	 */
	private static function getFigureTone(string $tone): string {

		return match($tone) {
			'', 'negative' => '',
			'muted' => ' util-figure-muted',
			'selected' => ' util-figure-selected',
			'state' => ' util-figure-state',
			'todo' => ' util-figure-state util-deck-accent-todo',
			'warning' => ' util-figure-state util-deck-accent-warning',
			'danger' => ' util-figure-state util-deck-accent-danger',
			'order' => ' util-figure-state util-deck-accent-order',
			'info' => ' util-figure-state util-deck-accent-info',
		};

	}

	/**
	 * L'adresse et les attributs d'une tuile ou d'un chiffre en ligne, posés avant sa classe.
	 */
	private static function getFigureAttributes(?string $url, array $attributes): string {

		if(array_key_exists('class', $attributes) or array_key_exists('href', $attributes)) {
			throw new \Exception('The class of a figure goes through $class, its address through $url');
		}

		return ($url === NULL ? '' : ' '.attr('href', $url)).($attributes === [] ? '' : ' '.attrs($attributes));
	}

	private static function getFigureBody(?string $value, ?string $label, string $annotation, bool $labelTop, string $sublabel = '', string $more = '', bool $negative = FALSE): string {
		return self::getFigureLayout(($value === NULL) ? '' : '<div class="util-figure-value'.($negative ? ' color-danger' : '').'">'.$value.'</div>', $label, $annotation, $labelTop, $sublabel, $more);
	}

	/**
	 * L'intérieur d'une tuile autour de ce qui tient lieu de valeur : l'intitulé dessous, ou dessus avec
	 * `$labelTop` et alors `$sublabel` sous la valeur, puis l'annotation et `$more`.
	 */
	private static function getFigureLayout(string $valueHtml, ?string $label, string $annotation, bool $labelTop, string $sublabel = '', string $more = ''): string {

		if($sublabel !== '' and $labelTop === FALSE) {
			throw new \Exception('A sublabel goes with labelTop');
		}

		if($labelTop) {
			$h = self::getFigureLabel($label, ' util-figure-label-top').$valueHtml;
			if($sublabel !== '') {
				$h .= '<div class="util-figure-label">'.$sublabel.'</div>';
			}
		} else {
			$h = $valueHtml.self::getFigureLabel($label, '');
		}

		if($annotation !== '') {
			$h .= '<div class="util-annotation">'.$annotation.'</div>';
		}

		return $h.$more;

	}

	private static function getFigureLabel(?string $label, string $class): string {
		return ($label === NULL) ? '' : '<div class="util-figure-label'.$class.'">'.$label.'</div>';
	}

	/**
	 * La rangée util-figures autour de tuiles rendues par getFigure(). `$layout` range les tuiles : `2`
	 * ou `3` les met dans une grille de deux ou trois colonnes, `overflow` les fait défiler sur une ligne,
	 * `overflow-touch` aussi mais sans barre, accrochées au bord de chaque tuile. `$class` ne porte que ce
	 * qui n'est pas du socle, la marge ou une classe du package. `$id` pose l'id par lequel une vue
	 * remplace la rangée ou un script la lit, et `$attributes` ce qu'un script lit sur une rangée qui
	 * revient plusieurs fois dans la page, où un id ne tiendrait pas. À ne pas confondre avec
	 * PdfUi::getFigures(), qui prend des paires valeur et libellé pour un document imprimé.
	 */
	public static function getFigures(array $figures, string $class = '', string $layout = '', ?string $id = NULL, array $attributes = []): string {

		// $class reste en deuxième position : un appel qui y passe sa marge reste juste.
		$layoutClass = match($layout) {
			'' => '',
			'2' => ' util-figures-2',
			'3' => ' util-figures-3',
			'overflow' => ' util-figures-overflow',
			'overflow-touch' => ' util-figures-overflow-touch',
		};

		return '<div'.($id === NULL ? '' : ' id="'.$id.'"').self::getFigureAttributes(NULL, $attributes).' class="util-figures'.$layoutClass.($class === '' ? '' : ' '.$class).'">'.implode('', $figures).'</div>';

	}

	/**
	 * La rangée util-figures-line autour de chiffres rendus par getFiguresLineItem(). `$layout` `card` met
	 * les chiffres dans une carte blanche. `$class` ne porte que ce qui n'est pas du socle, la marge ou une
	 * classe du package, et util-block-sticked, qui colle la carte au bas de l'écran. `$id` pose l'id par
	 * lequel une vue remplace la rangée. `$annotation`, du HTML déjà encodé, écrit sous les chiffres de la
	 * carte la phrase qui les accompagne, en util-annotation ; une rangée sans carte n'en porte pas.
	 * `$annotationAttributes` passe par `attrs()` sur la phrase, pour un script qui la montre ou la cache :
	 * un id, des data-, et une classe ajoutée à util-annotation, hide quand la phrase n'a pas lieu d'être.
	 * La fonction ne rend pas les deux paires (util-figures-line-pair) de quatre chiffres : l'appelant les
	 * écrit à la main.
	 */
	public static function getFiguresLine(array $items, string $class = '', string $layout = '', ?string $id = NULL, string $annotation = '', array $annotationAttributes = []): string {

		$layoutClass = match($layout) {
			'' => '',
			'card' => ' util-figures-line-card',
		};

		if($annotation !== '' and $layout !== 'card') {
			throw new \Exception('An annotation goes in a card line only');
		}

		if($annotationAttributes !== [] and $annotation === '') {
			throw new \Exception('Annotation attributes go with an annotation');
		}

		// La carte range sa phrase sous autant de colonnes que de chiffres (component.css, --figures-line-count)
		if($annotation === '') {
			$style = '';
			$annotationHtml = '';
		} else {
			$annotationClass = 'util-annotation'.(isset($annotationAttributes['class']) ? ' '.$annotationAttributes['class'] : '');
			unset($annotationAttributes['class']);
			$style = ' style="--figures-line-count: '.count($items).'"';
			$annotationHtml = '<div '.attrs(['class' => $annotationClass] + $annotationAttributes).'>'.$annotation.'</div>';
		}

		return '<div'.($id === NULL ? '' : ' id="'.$id.'"').$style.' class="util-figures-line'.$layoutClass.($class === '' ? '' : ' '.$class).'">'.implode('', $items).$annotationHtml.'</div>';

	}

	/**
	 * Un chiffre d'un util-figures-line : la valeur, son intitulé dessous, sans le fond ni le cadre d'une
	 * tuile. Avec `$url`, le chiffre est un lien vers la liste qu'il compte. `$value` et `$label` sont du
	 * HTML, déjà encodé par l'appelant, et NULL n'écrit pas l'élément, comme dans getFigure(). `$tone`
	 * reprend ceux de getFigure(), sauf `muted`, dont le filet de tuile n'a pas de sens sans tuile, et `info` :
	 * `selected` teinte la valeur du chiffre qui filtre la liste dessous, `todo`, `warning`, `danger` ou
	 * `order` lui donnent l'encre de ce qu'il attend, `state` seul fonce la valeur sans la teinter, et
	 * `negative` pose l'encre danger sur une valeur sous zéro.
	 * `$more` reçoit du HTML déjà rendu, posé en dernier, et la fonction ne l'enveloppe pas : la variation de
	 * getFigureVariation(), ou l'util-figure-variation écrit à la main qui porte plusieurs écarts, un par span,
	 * une annotation, un util-bars sous l'intitulé.
	 * `$labelTop`, `$attributes` et `$class` se lisent comme dans getFigure().
	 */
	public static function getFiguresLineItem(?string $value, ?string $label, ?string $url = NULL, string $tone = '', string $more = '', bool $labelTop = FALSE, array $attributes = [], string $class = ''): string {

		if(in_array($tone, ['muted', 'info'], TRUE)) {
			throw new \Exception('A figure in a line has no '.$tone.' tone');
		}

		$tag = ($url === NULL and array_key_exists('data-ajax', $attributes) === FALSE) ? 'div' : 'a';

		$value = ($value === NULL) ? '' : '<div class="util-figure-value'.($tone === 'negative' ? ' color-danger' : '').'">'.$value.'</div>';

		$h = '<'.$tag.self::getFigureAttributes($url, $attributes).' class="util-figures-line-item'.self::getFigureTone($tone).($class === '' ? '' : ' '.$class).'">';
			$h .= $labelTop ? self::getFigureLabel($label, ' util-figure-label-top').$value : $value.self::getFigureLabel($label, '');
			$h .= $more;
		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * Des jours en pages de mois : une page par mois, du mois du premier jour à celui du dernier, y compris un mois
	 * vide, qui se lit comme un trou dans la saison. `$values` porte la valeur de chaque jour par date `Y-m-d`, dans
	 * l'ordre du calendrier ; `$empty` est celle des jours qui n'en ont pas. Chaque page dit combien de cases laisser
	 * avant le 1er, la semaine commençant le lundi. `getCalendarSheets()` les dessine.
	 *
	 * @return list<array{month: string, offset: int, days: array<int, mixed>}>
	 */
	public static function getCalendarMonths(array $values, mixed $empty): array {

		if($values === []) {
			return [];
		}

		$months = [];

		$month = new \DateTimeImmutable(substr(array_key_first($values), 0, 7).'-01');
		$monthLast = new \DateTimeImmutable(substr(array_key_last($values), 0, 7).'-01');

		while($month <= $monthLast) {

			$days = [];

			for($day = 1; $day <= (int)$month->format('t'); $day++) {
				$days[$day] = $values[$month->format('Y-m-').sprintf('%02d', $day)] ?? $empty;
			}

			$months[] = [
				'month' => $month->format('Y-m'),
				'offset' => (int)$month->format('N') - 1,
				'days' => $days
			];

			$month = $month->modify('+1 month');

		}

		return $months;

	}

	/**
	 * Des pages de mois découpées par `getCalendarMonths()`, la semaine commençant le lundi. `$day` reçoit le numéro
	 * de chaque jour et ce que la découpe y a posé, et rend `NULL` pour un jour sans date, sinon ce qui le distingue,
	 * que la fonction dessine : `state`, `selected`, `elsewhere`, `warning` et `attributes`, les arguments de
	 * `getCalendarSheetDay()`. `$spaced` aère les pages d'un calendrier qui tient seul la largeur de l'écran ;
	 * celui d'un formulaire garde la densité des champs.
	 *
	 * @param \Closure(int, mixed): ?array{state?: ?string, selected?: bool, elsewhere?: bool, warning?: bool, attributes?: array} $day
	 */
	public static function getCalendarSheets(array $calendar, \Closure $day, bool $spaced = FALSE): string {

		$weekdays = '';

		for($weekday = 1; $weekday <= 7; $weekday++) {
			$weekdays .= '<span class="util-calendar-sheet-weekday">'.mb_substr(\util\DateUi::getDayName($weekday), 0, 1).'</span>';
		}

		$h = '<div class="util-calendar-sheets'.($spaced ? ' util-calendar-sheets-spaced' : '').'">';

			foreach($calendar as $sheet) {

				$h .= '<div class="util-calendar-sheet">';
					$h .= '<div class="util-label">'.mb_ucfirst(\util\DateUi::textual($sheet['month'].'-01', \util\DateUi::MONTH_YEAR)).'</div>';
					$h .= '<div class="util-calendar-sheet-grid">';
						$h .= $weekdays;
						$h .= str_repeat('<span></span>', $sheet['offset']);

						foreach($sheet['days'] as $number => $value) {
							$h .= self::getCalendarSheetDay($number, ...($day($number, $value) ?? []));
						}

					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un jour d'une page de mois. Sans `$state`, le jour n'a pas de date. `held` est la date retenue, pleine ;
	 * `plain`, `out` et `postponed` en sont des formes, le chiffre seul, le contour et les hachures, et posent
	 * `held` avec elles ; `muted` est la date neutre, `skipped` la date annulée. `$selected` cerne le jour que la
	 * page montre, et la feuille ne dessine cet anneau que sur `held` et ses formes : ailleurs il est refusé.
	 * `$elsewhere` marque un autre lieu que celui par défaut, `$warning` change la teinte des états qui la lisent,
	 * `held` et ses formes ainsi que `skipped`. Des `$attributes` font du jour un lien, vers ce qu'il ouvre.
	 */
	private static function getCalendarSheetDay(int $day, ?string $state = NULL, bool $selected = FALSE, bool $elsewhere = FALSE, bool $warning = FALSE, array $attributes = []): string {

		if(isset($attributes['class'])) {
			throw new \Exception('The day is set by its state, not by a class');
		}

		if($selected and in_array($state, ['held', 'plain', 'out', 'postponed'], TRUE) === FALSE) {
			throw new \Exception('Only a held day is drawn selected');
		}

		$class = 'util-calendar-sheet-day'.self::getCalendarSheetState($state);

		if($selected) {
			$class .= ' util-calendar-sheet-selected';
		}

		if($elsewhere) {
			$class .= ' util-calendar-sheet-elsewhere';
		}

		if($warning) {
			$class .= ' util-calendar-sheet-warning';
		}

		if($attributes === []) {
			return '<span class="'.$class.'">'.$day.'</span>';
		}

		return '<a '.attrs($attributes + ['class' => $class]).'>'.$day.'</a>';

	}

	/**
	 * La marque d'un état de jour dans une `util-legend`, ronde comme le jour qu'elle nomme : `$state` et
	 * `$elsewhere` s'entendent comme pour un jour (`getCalendarSheetDay()`). La feuille n'arrondit que la marque
	 * de `held` et de ses formes qui se voient sans chiffre, `out` et `postponed` : les autres états sont refusés.
	 */
	public static function getCalendarSheetMark(string $state, bool $elsewhere = FALSE): string {

		if(in_array($state, ['held', 'out', 'postponed'], TRUE) === FALSE) {
			throw new \Exception('A legend mark has no '.$state.' state');
		}

		return self::getLegendMark(trim(self::getCalendarSheetState($state).($elsewhere ? ' util-calendar-sheet-elsewhere' : '')));

	}

	private static function getCalendarSheetState(?string $state): string {

		return match($state) {
			NULL => '',
			'held' => ' util-calendar-sheet-held',
			'plain' => ' util-calendar-sheet-held util-calendar-sheet-plain',
			'out' => ' util-calendar-sheet-held util-calendar-sheet-out',
			'postponed' => ' util-calendar-sheet-held util-calendar-sheet-postponed',
			'muted' => ' util-calendar-sheet-muted',
			'skipped' => ' util-calendar-sheet-skipped',
		};

	}

	/**
	 * La rangée des jours d'une semaine (util-days), autour de `$days`, rendus par `getDay()` et `getDayNone()`.
	 * `$layout` l'empile en semaines d'un mois (`month`), la réduit au téléphone à la pastille et à ce qui la suit
	 * (`compact`), en fait une grille de saisie (`entry`), dont `$head` nomme les rangées sous la pastille, ou le
	 * tiroir des jours d'un util-week-picker (`picker`). `$tone` à `muted` grise les jours qui ne sont qu'un choix, le
	 * jour choisi et aujourd'hui gardant leur teinte. `$class` porte une marque de package ou `hide`, et
	 * `$attributes`, qui passe par `attrs()`, la marque que lit le script de l'écran.
	 */
	public static function getDays(string $days, string $layout = '', string $tone = '', array $head = [], string $class = '', array $attributes = []): string {

		// La classe d'une rangée passe par $layout, $tone ou $class
		self::checkDayAttributes($attributes, ['class']);

		if($head !== [] and $layout !== 'entry') {
			throw new \Exception('Only an entry row of days has a head');
		}

		$classes = ['util-days'];

		if($layout !== '') {
			$classes[] = match($layout) {
				'compact' => 'util-days-compact',
				'month' => 'util-days-month',
				'entry' => 'util-days-entry',
				'picker' => 'util-week-picker-days',
			};
		}

		if($tone !== '') {
			$classes[] = match($tone) {
				'muted' => 'util-days-muted',
			};
		}

		if($class !== '') {
			$classes[] = $class;
		}

		$h = '<div class="'.implode(' ', $classes).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';

			if($head !== []) {
				$h .= '<div class="util-days-entry-head">';
					$h .= '<span></span>';
					foreach($head as $label) {
						$h .= '<span>'.$label.'</span>';
					}
				$h .= '</div>';
			}

			$h .= $days;

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un jour de `getDays()` : sa valeur, sa colonne, sa pastille de date, puis `$after`, comme les absents d'une
	 * équipe. La pastille est l'enfant direct du jour, sauf quand `$calendarLink` porte les attributs du lien qui
	 * l'enveloppe seule (util-days-entry-date), la valeur portant alors son propre geste.
	 *
	 * `$value` porte la valeur du jour : `NULL` n'en pose pas, et `['html' => …]` la pose au-dessus de la pastille, ou
	 * dessous avec `$below`, dans une rangée qui sert à choisir un jour. `form` dit comment elle se lit : en gras par
	 * défaut, en gris (`muted`) pour la valeur d'un jour qui n'est qu'un choix, ou sans graisse (`field`) quand elle
	 * porte son propre geste ou champ. `attributes` passe par `attrs()`, pour la marque que lit le script de l'écran.
	 *
	 * `$column` dessine la colonne du jour : `NULL` n'en pose pas, `[]` la pose vide, que hachurent un jour à venir
	 * et un jour d'absence, `['done' => …]` la remplit de ce qui a été fait, et `['worked' => …, 'done' => …]` y fait
	 * monter la journée, dont le bas se remplit de ce qui a été fait. Les hauteurs sont en pour cent, de la colonne
	 * pour `worked` et `done` seul, de la journée pour `done` avec elle.
	 *
	 * `$states` prend `today`, `selected`, `future`, `absent`, `disabled`, `warning` et `over`, ce dernier passant en
	 * alerte ce qui a été fait au-delà de la journée. Ils se posent sur le jour en is-*, dans l'ordre reçu, et `selected`
	 * remplit aussi la pastille. `$large` grandit la pastille et `$calendarValue` s'y
	 * écrit sous la date (`\util\DateUi::calendarWeekday()`). Le jour est un lien quand `$link` porte ses attributs
	 * (`href`, `data-ajax`, la marque d'un script), et se lit seulement sinon. `$link`, `$calendarLink` et les
	 * `attributes` de la valeur passent par `attrs()`, sans `class`, que posent les états, ni pour `$link` l'`id`,
	 * que pose `$id`. Les appelants passent par leur nom les arguments qui suivent `$states`.
	 *
	 * `$id` est l'identifiant du jour, que l'écran remplace après une saisie. `$after` suit la pastille, comme les
	 * absents d'une équipe ou la saisie d'une grille. `$calendar` à `FALSE` ôte la pastille, pour un jour en cellule de
	 * tableau sous une tête de dates commune à toutes les lignes.
	 */
	public static function getDay(string $date, ?array $value = NULL, array $states = [], ?array $column = NULL, bool $large = FALSE, ?string $calendarValue = NULL, bool $below = FALSE, string $after = '', array $link = [], string $id = '', array $calendarLink = [], bool $calendar = TRUE): string {

		self::checkDayAttributes($link, ['class', 'id']);
		self::checkDayAttributes($calendarLink, ['class']);

		if($below and $column !== NULL) {
			throw new \Exception('A day with its value below its calendar has no column');
		}

		$classes = ['util-day'];

		foreach($states as $state) {

			if(in_array($state, ['today', 'selected', 'future', 'absent', 'disabled', 'warning', 'over'], TRUE) === FALSE) {
				throw new \Exception('Unknown state of a day: '.$state);
			}

			$classes[] = 'is-'.$state;

		}

		$valueHtml = self::getDayValue($value);

		if($calendar) {

			$calendarHtml = \util\DateUi::calendarWeekday($date, in_array('selected', $states, TRUE), large: $large, value: $calendarValue);

			if($calendarLink !== []) {
				$calendarHtml = '<a '.attrs($calendarLink).' class="util-days-entry-date">'.$calendarHtml.'</a>';
			}

		} else {
			$calendarHtml = '';
		}

		if($below) {
			$content = $calendarHtml.$valueHtml;
		} else {
			$content = $valueHtml.self::getDayColumn($column).$calendarHtml;
		}

		$content .= $after;

		return self::wrapDay($content, $classes, $id, $link);

	}

	/**
	 * La pastille « Non défini » qui ouvre une rangée de jours à choisir quand le jour est facultatif
	 * (util-calendar-none) : choisie, la chose n'a pas de jour dans sa semaine. `$link` porte les attributs du lien,
	 * comme celui de `getDay()`.
	 */
	public static function getDayNone(bool $selected, array $link = []): string {

		self::checkDayAttributes($link, ['class', 'id']);

		$content = '<div class="util-calendar util-calendar-none'.($selected ? ' util-calendar-selected' : '').'">';
			$content .= '<span class="util-calendar-month">'.s("Non défini").'</span>';
		$content .= '</div>';

		return self::wrapDay($content, $selected ? ['util-day', 'is-selected'] : ['util-day'], '', $link);

	}

	private static function getDayValue(?array $value): string {

		if($value === NULL) {
			return '';
		}

		if(isset($value['html']) === FALSE or array_diff(array_keys($value), ['html', 'form', 'attributes']) !== []) {
			throw new \Exception('The value of a day takes html, and may take form and attributes');
		}

		$value['attributes'] ??= [];
		self::checkDayAttributes($value['attributes'], ['class']);

		$attributes = ($value['attributes'] === [] ? '' : ' '.attrs($value['attributes']));

		return match($value['form'] ?? '') {
			'' => '<b class="util-day-value"'.$attributes.'>'.$value['html'].'</b>',
			'muted' => '<div class="util-day-value color-muted"'.$attributes.'>'.$value['html'].'</div>',
			'field' => '<div class="util-day-value"'.$attributes.'>'.$value['html'].'</div>',
		};

	}

	private static function getDayColumn(?array $column): string {

		if($column === NULL) {
			return '';
		}

		if(array_diff(array_keys($column), ['worked', 'done']) !== [] or (isset($column['worked']) and isset($column['done']) === FALSE)) {
			throw new \Exception('The column of a day takes done, or worked and done');
		}

		if(isset($column['worked'])) {
			$content = '<span class="util-day-worked" style="height: '.$column['worked'].'%">';
				$content .= '<span class="util-day-done" style="height: '.$column['done'].'%"></span>';
			$content .= '</span>';
		} else if(isset($column['done'])) {
			$content = '<span class="util-day-done" style="height: '.$column['done'].'%"></span>';
		} else {
			$content = '';
		}

		return '<span class="util-day-column">'.$content.'</span>';

	}

	private static function wrapDay(string $content, array $classes, string $id, array $link): string {

		$attributes = ($id === '' ? '' : 'id="'.$id.'" ').'class="'.implode(' ', $classes).'"';

		if($link === []) {
			return '<div '.$attributes.'>'.$content.'</div>';
		} else {
			return '<a '.$attributes.' '.attrs($link).'>'.$content.'</a>';
		}

	}

	/**
	 * Refuse dans `$attributes` ceux que le composant écrit lui-même (`$reserved`), qu'un second attribut du même nom
	 * contredirait. Un attribut sans nom passe tel quel par `attrs()` : les noms s'y lisent un à un, les valeurs entre
	 * guillemets sautées.
	 */
	private static function checkDayAttributes(array $attributes, array $reserved): void {

		$names = [];

		foreach($attributes as $name => $value) {

			if(is_int($name)) {
				preg_match_all('/([^\s=]+)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\']+))?/', (string)$value, $matches);
				array_push($names, ...$matches[1]);
			} else {
				$names[] = $name;
			}

		}

		foreach($names as $name) {

			if(in_array(strtolower($name), $reserved, TRUE)) {
				throw new \Exception('The attribute '.strtolower($name).' of a day is written by the component');
			}

		}

	}

	/**
	 * Une note ou un message d'une ligne, dans le flux d'un formulaire ou d'une liste. `$tone` dit lequel :
	 * `info` pose une note, une spirale devant un texte sans fond ni bordure, qui n'est pas un encadré ;
	 * `success`, `todo`, `warning` et `danger` posent un message dans le fond et l'encre de leur teinte. L'icône
	 * de la teinte vient de la feuille, jamais du balisage, et la fonction ne prend ni titre ni action : un
	 * titre ou un bouton s'écrit dans `$content`. `$content`, déjà encodé, tient dans un div : un texte nu,
	 * ou des paragraphes `p`. `$class` porte la marge (`mt-1`), le masquage (`hide`) ou une classe du package,
	 * `$attributes` l'identifiant et le comportement, jamais une classe de la famille.
	 */
	public static function getCallout(string $tone, string $content, string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a callout goes through $class');
		}

		$classes = match($tone) {
			'info' => 'util-info',
			'success' => 'util-success',
			'todo' => 'util-todo',
			'warning' => 'util-warning',
			'danger' => 'util-danger',
		};

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<div class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$content.'</div>';

	}

	/**
	 * Une rangée qui pose à gauche ce qu'elle nomme et à droite ses gestes : un titre et ses boutons, un état et
	 * son geste, les boutons du pied d'un formulaire. `$start` et `$end` arrivent rendus et se suivent sans
	 * enveloppe, dans l'ordre de lecture ; la rangée les écarte aux deux bords et passe à la ligne quand la place
	 * manque. Sans `$end`, la fonction n'ajoute rien après `$start`, pli compris. `$fold` replie la rangée d'un titre
	 * de page long (`util-action-fold`) : `$start` entre dans un div, qui garde au moins la moitié de la rangée, et
	 * `$end` dans `util-action-fold-aside` ; l'en-tête d'un écran neuf prend plutôt `getPageHeader()`. `$class` porte la
	 * marge ou le composant posé sur le même div (`util-block`, `dropdown-block`), `$attributes` l'identifiant et
	 * le comportement, jamais la classe.
	 */
	public static function getActionBar(string $start, string $end = '', string $class = '', array $attributes = [], bool $fold = FALSE): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of an action bar goes through $class');
		}

		$classes = 'util-action';

		if($fold) {
			$classes .= ' util-action-fold';
			$start = '<div>'.$start.'</div>';
			if($end !== '') {
				$end = '<div class="util-action-fold-aside">'.$end.'</div>';
			}
		}

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<div class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$start.$end.'</div>';

	}

	/**
	 * Le titre d'une section et ce qui le suit sur sa rangée : un compteur, ses gestes, ses filtres. `$tag` nomme le
	 * niveau du titre, de h1 à h6, et n'a pas de défaut, puisque ce niveau porte le plan de la page ; `$title` arrive
	 * rendu et entre dans cette balise. Quand `$tag` vaut NULL, `$title` se pose tel quel en premier enfant : un titre
	 * qui porte une classe ou un identifiant, un titre dans un div, un texte qui n'est pas un titre. `$end` suit sans
	 * enveloppe, et un enfant seul après le titre reste au bord droit quand la rangée passe à la ligne. `$nowrap` garde
	 * la rangée sur une ligne (`util-title-nowrap`) : le premier enfant rétrécit, ce qui le suit garde sa largeur.
	 * `$class` porte la marge ou une classe du package, `$attributes` l'identifiant et le comportement, jamais la
	 * classe. Une rangée qui écarte un nom de ses gestes sans marge dessous est `getActionBar()`.
	 */
	public static function getTitle(?string $tag, string $title, string $end = '', string $class = '', array $attributes = [], bool $nowrap = FALSE): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a title goes through $class');
		}

		$heading = match($tag) {
			'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => '<'.$tag.'>'.$title.'</'.$tag.'>',
			NULL => $title,
		};

		$classes = 'util-title';

		if($nowrap) {
			$classes .= ' util-title-nowrap';
		}

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<div class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$heading.$end.'</div>';

	}

	/**
	 * Le compteur util-counter, le nombre qui suit un libellé dans un titre, un onglet, un bouton ou une entrée de
	 * menu. Il est toujours un span, et `$count` arrive rendu et s'y pose tel quel. `$tone` le remplit : à 'solid' sur
	 * un fond qui bouge, à 'danger' quand ce qu'il compte presse ; toute autre valeur lève. L'espace qui le sépare de
	 * son libellé et la condition qui le retire à zéro restent à l'appelant. `$class` porte une classe du package ou
	 * un état, `$attributes` l'identifiant et le comportement, jamais la classe.
	 */
	public static function getCounter(int|string $count, string $tone = '', string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a counter goes through $class');
		}

		$classes = match($tone) {
			'' => 'util-counter',
			'solid' => 'util-counter util-counter-solid',
			'danger' => 'util-counter util-counter-danger',
		};

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<span class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$count.'</span>';

	}

	/**
	 * La fiche util-record en branches, autour de `$content` : HTML déjà encodé, sa tête util-record-main
	 * s'il y en a une, sa liste util-record-list de getRecordItem(), puis son pied ou son côté.
	 * `$layout` `plain` retire la carte d'une fiche sans tête, `stub` pose la fiche en talon, la tête à
	 * gauche, sans geste, puisqu'elle résume l'objet et mène à sa page, les informations à droite. `$fit`
	 * ajuste la fiche à son contenu : la colonne des libellés longs s'élargit (`wide`), ou un pied de chiffres
	 * courts reste étroit (`narrow`, `wide-narrow`).
	 * `$attributes` porte le comportement et l'identifiant, `$class` la marge ou une classe du package,
	 * jamais une classe de la famille.
	 */
	public static function getRecord(string $content, string $layout = 'branches', string $fit = '', array $attributes = [], string $class = ''): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a record goes through $class');
		}

		$classes = ($layout === 'stub') ? 'util-record util-record-stub' : 'util-record util-record-branches';

		$classes .= match($fit) {
			'' => '',
			'wide' => ' util-record-label-wide',
			'narrow' => ' util-record-foot-narrow',
			'wide-narrow' => ' util-record-label-wide util-record-foot-narrow',
		};

		$classes .= match($layout) {
			'branches', 'stub' => '',
			'plain' => ' util-record-plain',
		};

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<div class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$content.'</div>';

	}

	/**
	 * Une information d'une fiche util-record : son libellé, sa valeur et, s'il en a un, son geste.
	 * `$class` porte une déclinaison de l'item, util-record-item-todo ou util-record-item-wide.
	 *
	 * `$fold` en fait une rangée qui se déplie entière (util-record-item-fold) : son geste est la tête du pli,
	 * le chevron seul, qui couvre la rangée, et `$value` porte sous ce qu'elle montre repliée son
	 * util-fold-content. Une rangée qui se déplie n'a pas d'autre geste.
	 */
	public static function getRecordItem(string $label, string $value, string $action = '', string $class = '', bool $fold = FALSE): string {

		if($fold) {

			if($action !== '') {
				throw new \Exception('A folding record item has no other action than its fold head');
			}

			$action = self::getFoldHead('');
			$class = 'util-record-item-open util-record-item-fold util-fold'.($class === '' ? '' : ' '.$class);

		}

		$h = '<li class="util-record-item'.($class === '' ? '' : ' '.$class).'">';
			$h .= '<div class="util-record-label">'.$label.'</div>';
			$h .= '<div class="util-record-value">'.$value.'</div>';
			if($action !== '') {
				$h .= '<div class="util-record-action">'.$action.'</div>';
			}
		$h .= '</li>';

		return $h;

	}

	/**
	 * Une liste de rangs util-rows, un objet par rang, son libellé à gauche et sa valeur à droite, sans le châssis
	 * d'un tableau. `$rows` arrive rendu : les rangs de getRow(), un intitulé util-label, un rang d'intitulés
	 * util-table-header ou un hr, que l'écran bâtit souvent en boucle. `$layout` nomme le modificateur de la liste :
	 * 'flush' sans marge ni filet aux bords, 'nav' en rubriques d'une navigation, 'truncate' un rang par ligne, le
	 * libellé coupé d'une ellipse, 'columns' les cellules alignées en colonnes d'un rang à l'autre ; toute autre
	 * valeur lève. `$class` porte la marge ou une classe du package, `$attributes` l'identifiant, le style et le
	 * comportement, jamais la classe.
	 */
	public static function getRows(string $rows, string $layout = '', string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of rows goes through $class');
		}

		$classes = match($layout) {
			'' => 'util-rows',
			'flush' => 'util-rows util-rows-flush',
			'nav' => 'util-rows util-rows-nav',
			'truncate' => 'util-rows util-rows-truncate',
			'columns' => 'util-rows util-rows-columns',
		};

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<div class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$rows.'</div>';

	}

	/**
	 * Un rang util-row d'une liste getRows(). `$cells` arrive rendu, ses cellules dans l'ordre : la première prend
	 * la place qui reste, la dernière se range à droite. `$tag` n'a pas de défaut, puisque la balise porte un
	 * comportement : 'div' pour un rang qu'on lit, 'a' pour un rang qui ouvre ce qu'il nomme, son href dans
	 * `$attributes`, 'summary' pour la tête d'un details, 'label' pour un rang qui coche sa case ; toute autre valeur
	 * lève. `$selected` pose util-row-selected, la rubrique ouverte d'une liste 'nav' ou le rang choisi. `$class`
	 * porte un état ou une classe du package, `$attributes` l'identifiant et le comportement, jamais la classe.
	 */
	public static function getRow(string $tag, string $cells, string $class = '', array $attributes = [], bool $selected = FALSE): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a row goes through $class');
		}

		$tag = match($tag) {
			'div', 'a', 'summary', 'label' => $tag,
		};

		$classes = 'util-row';

		if($selected) {
			$classes .= ' util-row-selected';
		}

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<'.$tag.' class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$cells.'</'.$tag.'>';

	}

	/**
	 * Une image à gauche et son texte à droite, util-vignette : l'image se cale en haut, et le texte se centre sur elle
	 * quand elle est la plus haute. Les getVignette() des autres Ui rendent l'image seule, une photo, un logo ou des
	 * initiales, et celle-ci compose cette image avec son texte. `$tag` n'a pas de défaut, puisque le parent décide de la
	 * balise : 'div' pour un bloc, 'span' là où le parent n'admet que du texte, 'a' pour une vignette qui ouvre ce
	 * qu'elle nomme, son href dans `$attributes`, 'b' pour un nom que le gras porte, 'label' pour une vignette qui coche
	 * sa case, 'h2' ou 'h3' pour un titre ; toute autre valeur lève. `$image` arrive rendue et se pose en premier enfant,
	 * celui que la feuille cale ; vide, la vignette n'a pas d'image. `$content` arrive rendu et la suit : le texte, ou
	 * dans une cellule plusieurs paires d'une image et d'un texte, que la grille range chacune sur son rang. `$truncate`
	 * tient le texte sur sa ligne et le coupe d'une ellipse (util-vignette-truncate), l'image centrée sur lui. `$class`
	 * porte la marge, une classe du package ou util-card, `$attributes` l'identifiant et le comportement, jamais la
	 * classe.
	 */
	public static function getVignette(string $tag, string $image, string $content, string $class = '', array $attributes = [], bool $truncate = FALSE): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a vignette goes through $class');
		}

		$tag = match($tag) {
			'div', 'span', 'a', 'b', 'label', 'h2', 'h3' => $tag,
		};

		$classes = 'util-vignette';

		if($truncate) {
			$classes .= ' util-vignette-truncate';
		}

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<'.$tag.' class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$image.$content.'</'.$tag.'>';

	}

	/**
	 * Une grille de tuiles util-tiles : autant de pistes de 15rem que la place en loge, les tuiles calées en haut.
	 * `$tiles` arrive rendu et entre sans enveloppe : des util-tile, les tuiles-liens de getTileLink(), une
	 * util-tile-wide, une util-note. `$layout` liste les modificateurs de la grille, que la fonction pose toujours dans
	 * le même ordre : '1', '2', '3' ou '4' compte les pistes, un seul à la fois ; 'columns' lit les tuiles en trois
	 * colonnes de haut en bas et tient lieu de compte de pistes ; la fonction le refuse avec '1', '2', '3', '4' ou
	 * 'touch' ; 'links' resserre les pistes de tuiles-liens ; 'touch' passe aux cases au doigt, que
	 * 'touch-equal' garde égales et 'touch-large' élargit, tous deux avec 'touch' ; 'even' égalise une rangée, avec
	 * '2', '3' ou '4'. Une autre valeur, un doublon ou une combinaison hors de ces règles lèvent. `$class` porte la
	 * marge, une classe du package ou util-tile-wide sur une grille imbriquée, `$attributes` l'identifiant, le style
	 * et le comportement, jamais la classe.
	 */
	public static function getTiles(string $tiles, array $layout = [], string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of tiles goes through $class');
		}

		$modifiers = ['1', '2', '3', '4', 'columns', 'links', 'touch', 'touch-equal', 'touch-large', 'even'];

		foreach($layout as $modifier) {
			if(in_array($modifier, $modifiers, TRUE) === FALSE) {
				throw new \Exception('Unknown tiles modifier');
			}
		}

		$tracks = array_intersect(['1', '2', '3', '4'], $layout);

		if(
			count(array_unique($layout)) !== count($layout) or
			count($tracks) > 1 or
			(array_intersect(['touch-equal', 'touch-large'], $layout) !== [] and in_array('touch', $layout, TRUE) === FALSE) or
			(in_array('columns', $layout, TRUE) and ($tracks !== [] or in_array('touch', $layout, TRUE))) or
			(in_array('even', $layout, TRUE) and array_intersect(['2', '3', '4'], $tracks) === [])
		) {
			throw new \Exception('Invalid tiles layout');
		}

		$classes = 'util-tiles';

		foreach($modifiers as $modifier) {
			if(in_array($modifier, $layout, TRUE)) {
				$classes .= ' util-tiles-'.$modifier;
			}
		}

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<div class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$tiles.'</div>';

	}

	/**
	 * Une tuile-lien util-tile-link, posée dans getTiles() : une case qui ouvre ou déclenche ce qu'elle nomme. `$tag`
	 * n'a pas de défaut, puisque la balise porte le comportement : 'a' pour un lien ou un geste, son href ou ses data-
	 * dans `$attributes`, 'label' pour une case qui ouvre le sélecteur de fichier de son input ; toute autre valeur
	 * lève. `$content` arrive rendu et entre sans enveloppe : l'icône ou l'image, le libellé, nu ou dans un div, sa
	 * précision dans un span, puis l'input d'un label. `$add` en fait la tuile qui ajoute (util-tile-link-add),
	 * `$selected` la tuile choisie, `$disabled` la case grisée. `$class` porte un état comme hide ou is-done, ou une
	 * classe du package, `$attributes` l'identifiant et le comportement, jamais la classe.
	 */
	public static function getTileLink(string $tag, string $content, string $class = '', array $attributes = [], bool $selected = FALSE, bool $disabled = FALSE, bool $add = FALSE): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a tile link goes through $class');
		}

		$tag = match($tag) {
			'a', 'label' => $tag,
		};

		$classes = 'util-tile util-tile-link';

		if($add) {
			$classes .= ' util-tile-link-add';
		}

		if($selected) {
			$classes .= ' selected';
		}

		if($disabled) {
			$classes .= ' disabled';
		}

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<'.$tag.' class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$content.'</'.$tag.'>';

	}

	/**
	 * Une tuile d'un choix de parcours, rendue par le `callbackRadioContent` ou le `callbackCheckboxContent`
	 * d'un `$form->radios()` ou d'un `$form->checkboxes()` posé dans `onboarding-tiles` : son titre, la phrase
	 * qui dit ce que le choix engage et, quand ce choix seul en demande, ses champs, que la feuille n'affiche
	 * que dans la tuile cochée. `$visual`, une illustration du choix déjà rendue, se pose avant le texte ;
	 * aucun emploi ne la combine avec `$fields`, dont la feuille aligne le retrait sur la seule case.
	 */
	public static function getOnboardingTile(string $title, ?string $description = NULL, ?string $fields = NULL, ?string $visual = NULL): string {

		$h = '<div class="onboarding-tile">';
			$h .= $visual;
			$h .= '<div class="onboarding-tile-text">';
				$h .= '<div class="onboarding-tile-title">'.$title.'</div>';
				if($description !== NULL) {
					$h .= '<div class="onboarding-tile-desc">'.$description.'</div>';
				}
				if($fields !== NULL) {
					$h .= '<div class="onboarding-tile-fields">'.$fields.'</div>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une liste de rangs `util-table-stack` sans colonnes de bureau, qui garde donc sa forme de carte à toutes
	 * les largeurs (`util-table-stack-flat`). `$rows` vient de `getStackRow()` et `getStackGroup()`, dont la
	 * tête vaut aussi dans une table à colonnes, hors de cette liste. Elle rend la liste plate seule ; un tableau
	 * à colonnes qui passe en cartes pose `util-table-stack` et `util-list-cards` sur son table ou sa util-table.
	 */
	public static function getStack(string $rows, string $class = ''): string {
		return '<div class="util-table util-table-stack util-table-stack-flat'.($class === '' ? '' : ' '.$class).'">'.$rows.'</div>';
	}

	/**
	 * Un rang d'une liste `getStack()`. `$title` est rendu, encodé par l'appelant, et `$value` se pose à sa
	 * droite, `$sub` dessous. `$mark`, le repère du rang (la période d'une personne), ouvre la ligne de `$sub` au
	 * corps et au ton du texte. `$lead`, une image de `--util-table-stack-lead`, se pose à gauche du titre, et
	 * les lignes suivantes partent du bord du titre. `$content` reçoit des valeurs rendues, dont le rang
	 * montre les trois premières puis le nombre des autres, `$contentEmpty` quand il n'y en a aucune.
	 *
	 * Avec `$url`, le rang entier ouvre la fiche de l'objet et finit sur son chevron au téléphone, ou sur un crayon
	 * à toutes les largeurs avec `$edit` quand il ouvre le formulaire de modification de l'objet plutôt qu'une
	 * page. Sans, il porte `$end` à son bout, un geste qu'un lien ne peut pas contenir. Le rang d'un groupe qui se
	 * replie (`getStackGroup()`) reçoit par `$class` `util-table-group-sub`, et `hide` quand le groupe se rend
	 * replié.
	 *
	 * `$answer` reçoit les boutons qui répondent à ce qu'attend l'état du rang (valider, refuser), posés sur sa
	 * dernière rangée. Un lien ne pouvant pas contenir de bouton, le rang qui ouvre aussi sa fiche reste un div,
	 * dont le lien du chevron ou du crayon couvre le rang sous les boutons (`util-table-row-open`).
	 */
	public static function getStackRow(string $title, string $sub = '', string $lead = '', string $end = '', string $url = '', string $value = '', array $content = [], string $contentEmpty = '', string $class = '', string $mark = '', bool $edit = FALSE, string $answer = ''): string {

		$covered = ($url !== '' and $answer !== '');
		$tag = ($url === '' or $covered) ? 'div' : 'a';

		$h = '<'.$tag.($tag === 'a' ? ' href="'.$url.'"' : '').' class="util-table-row'.($covered ? ' util-table-row-open' : '').($lead === '' ? '' : ' util-table-stack-lead').($class === '' ? '' : ' '.$class).'">';

			if($lead === '') {
				$h .= '<div><strong>'.$title.'</strong></div>';
			} else {
				$h .= self::getVignette('div', $lead, '<strong>'.$title.'</strong>');
			}

			if($mark !== '' or $sub !== '') {
				$h .= '<div class="util-annotation">';
					$h .= ($mark === '') ? '' : '<span class="util-table-stack-mark">'.$mark.'</span>'.($sub === '' ? '' : ' · ');
					$h .= $sub;
				$h .= '</div>';
			}

			if($content !== [] or $contentEmpty !== '') {

				$h .= '<div class="util-annotation">';
					$h .= ($content === [] ? $contentEmpty : implode(', ', array_slice($content, 0, 3)));
					if(count($content) > 3) {
						$h .= ' <strong>+'.(count($content) - 3).'</strong>';
					}
				$h .= '</div>';

			}

			if($answer !== '') {
				$h .= '<div class="util-table-stack-answer">'.$answer.'</div>';
			}

			if($covered) {
				$h .= '<div class="util-table-stack-action"><a href="'.$url.'">'.($value === '' ? '' : '<strong>'.$value.'</strong> ').\Asset::icon($edit ? 'pencil' : 'chevron-right').'</a></div>';
			} else if($url !== '') {
				$h .= '<div class="util-table-stack-action">'.($value === '' ? '' : '<strong>'.$value.'</strong> ').\Asset::icon($edit ? 'pencil' : 'chevron-right').'</div>';
			} else if($end !== '' or $value !== '') {
				$h .= '<div class="util-table-stack-action">'.($value === '' ? '' : '<strong>'.$value.'</strong> ').$end.'</div>';
			}

		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * La case qu'une zone entière coche, util-checkbox : le conteneur centre la case, et dans une cellule de util-table,
	 * son label prend toute la cellule, au moins --touch-target dans les deux sens. `$tag` n'a pas de défaut, puisque la
	 * balise porte le clic : 'div' quand `$content` porte le label et sa case, 'label' pour un conteneur qui coche lui-même,
	 * dans une cellule, dans util-deck-aside ou en tête d'une util-deck-row ; toute autre valeur lève. `$content`
	 * arrive rendu et entre sans enveloppe : la case de FormUi, un label et sa case, ou rien quand le rang garde la place
	 * d'une case qu'il ne peut pas cocher. `$class` porte les classes du package et celles du socle qui placent la case
	 * dans son hôte, comme util-table-header ou hide, jamais un ton ni une taille. `$attributes` porte l'identifiant et
	 * le comportement, jamais la classe.
	 */
	public static function getCheckbox(string $tag, string $content, string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a checkbox goes through $class');
		}

		$tag = match($tag) {
			'div', 'label' => $tag,
		};

		return '<'.$tag.' class="util-checkbox'.($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$content.'</'.$tag.'>';

	}

	/**
	 * La tête d'un groupe de rangs `getStack()`, son compte et, quand le groupe se replie, son geste
	 * (`MainTableGroup`, `tableGroup.js`). Les rangs qui la suivent portent `util-table-group-sub`, et `hide`
	 * quand `$open` est faux. `$open` à NULL rend une tête qui ne se replie pas. `$annotation`, rendue par
	 * l'appelant, se pose en texte discret avant le compte (un sous-total).
	 *
	 * La tête vaut aussi hors de `getStack()`, dans une `util-table` à colonnes, `util-table-stack-compact
	 * util-list-cards` comprise, dont l'appelant écrit lui-même les rangs `util-table-group-sub` : elle y couvre
	 * la ligne sans élargir aucune piste (`util-table-group-full`, reboot.css).
	 *
	 * `$layout` à `title` la rend en intertitre (`util-table-title util-table-group`), quand les groupes sont les
	 * sections de la liste : le libellé, le geste et le compte en enfants directs, sans annotation. Un compte à NULL
	 * n'écrit rien. `$class` porte une classe du package, jamais une classe du groupe, et `$attributes` le
	 * comportement et l'identifiant, jamais la classe.
	 */
	public static function getStackGroup(string $label, ?int $count, ?bool $open = NULL, string $annotation = '', string $layout = 'row', string $class = '', array $attributes = []): string {

		if(in_array($layout, ['row', 'title'], TRUE) === FALSE) {
			throw new \Exception('Unknown layout '.$layout);
		}

		if(preg_match('/(?<![\w-])util-table-group/', $class) === 1 or array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a group head goes through $class, never a class of the group');
		}

		$tagEnd = ($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes));

		if($open !== NULL) {
			\Asset::js('main', 'tableGroup.js');
		}

		if($layout === 'title') {

			if($annotation !== '') {
				throw new \Exception('A group head in title layout has no annotation');
			}

			$h = '<div class="util-table-title util-table-group'.($open === NULL ? '' : ' util-table-group-fold'.($open ? ' util-table-group-open' : '')).$tagEnd.'>';
				$h .= ($open === NULL) ? $label : '<a class="util-table-group-toggle">'.$label.self::getFoldChevron().'</a>';
				$h .= ($count === NULL) ? '' : ' '.self::getCounter($count);
			$h .= '</div>';

			return $h;

		}

		$counter = ($count === NULL) ? '' : self::getCounter($count);

		if($open === NULL) {
			$h = '<div class="util-table-row util-table-group util-table-group-full'.$tagEnd.'>';
				$h .= '<div>'.$label.'</div>';
		} else {
			$h = '<div class="util-table-row util-table-group util-table-group-full util-table-group-fold'.($open ? ' util-table-group-open' : '').$tagEnd.'>';
				$h .= '<div><a class="util-table-group-toggle">'.$label.self::getFoldChevron().'</a></div>';
		}

			$h .= '<div class="util-table-stack-action">'.($annotation === '' ? '' : '<span class="util-annotation">'.$annotation.'</span>').$counter.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête d'un panier ou d'un récapitulatif (util-basket-head) : `$icon`, rendu, dans sa case, vide si l'objet n'en a
	 * pas, puis `$title`. Sans `$sub`, le titre est un h3, celui d'une section. Avec, c'est le nom d'un ticket, en gras,
	 * et `$sub` se lit dessous en atténué quand il n'est pas vide. Le titre et le sous-titre arrivent rendus et encodés.
	 */
	public static function getBasketHead(string $title, string $icon = '', ?string $sub = NULL): string {

		$h = '<div class="util-basket-row util-basket-head">';
			$h .= '<span class="util-basket-icon">'.$icon.'</span>';
			if($sub === NULL) {
				$h .= '<h3>'.$title.'</h3>';
			} else {
				$h .= '<span><b>'.$title.'</b>'.($sub === '' ? '' : '<br/><span class="color-muted">'.$sub.'</span>').'</span>';
			}
			$h .= '<span></span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de panier (util-basket-row), sur trois pistes : l'icône, le libellé, puis le montant aligné à droite,
	 * dont la case reste vide sans `$value`. `$label` et `$value` arrivent rendus et encodés. `$icon`, rendu, se pose
	 * dans sa case (util-basket-icon) : une chaîne vide laisse la case vide, qui donne à la ligne la hauteur de ses
	 * voisines à icône, et NULL laisse la piste vide, sans la case util-basket-icon : la ligne garde la hauteur de son
	 * texte. `$sub`, rendu, se lit sous le libellé en atténué. `$annotation`
	 * écrit le libellé en annotation (util-annotation), une précision posée entre les lignes.
	 *
	 * `$total` en fait un total (util-basket-total), que `getBasketTotals()` groupe avec ses voisins. `$tone` à 'muted'
	 * atténue une ligne secondaire et la resserre sous son total, la TVA sous le total HT (util-basket-row-muted), et à
	 * 'danger' teinte une ligne qui alerte (util-basket-row-danger). `$link` fait de la ligne un lien
	 * (util-basket-row-link), dont le geste vient de `$attributes` : un href, ou la marque que lit le script de l'écran.
	 * `$attributes` passe par `attrs()` et ne porte jamais la classe. `$class` s'ajoute après les classes du composant,
	 * pour la marque que lisent la feuille ou le script d'un écran, jamais pour une variante. Seule la page du design
	 * system y pose util-basket-row-open, l'état que le script de l'écran donne à la ligne ouverte, pour le montrer.
	 *
	 * La ligne qui s'ouvre au doigt pour se modifier, celle du bon de l'étal, porte son geste sur ses cases et non sur
	 * elle-même, puisque son pli se touche aussi. `$labelLink` fait du libellé un lien, le nom de ce qu'elle ouvre, dans
	 * une ligne qui n'est pas elle-même un lien. `$iconAttributes`, `$labelAttributes` et `$valueAttributes` passent par
	 * `attrs()` sur la case de l'icône, du libellé et du montant, leur clé `class` s'ajoutant à celle du composant : le
	 * montant peut ainsi porter, à côté de sa valeur, ce qui dit que la ligne se modifie. `$fold`, rendu, suit les trois
	 * cases : le pli util-basket-row-fold de la ligne, que le script de l'écran ouvre par util-basket-row-open, puis les
	 * champs cachés qui le suivent.
	 */
	public static function getBasketRow(string $label, string $value = '', ?string $icon = NULL, string $sub = '', bool $annotation = FALSE, bool $total = FALSE, string $tone = '', bool $link = FALSE, array $attributes = [], string $class = '', bool $labelLink = FALSE, array $iconAttributes = [], array $labelAttributes = [], array $valueAttributes = [], string $fold = ''): string {

		if(in_array($tone, ['', 'muted', 'danger'], TRUE) === FALSE) {
			throw new \Exception('Unknown tone '.$tone);
		}

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a basket row goes through $total, $tone, $link and $class');
		}

		// Un lien ne se pose pas dans un lien, ni des champs
		if($link and ($labelLink or $fold !== '')) {
			throw new \Exception('A basket row link has no label link and no fold');
		}

		if($icon === NULL and $iconAttributes !== []) {
			throw new \Exception('A basket row without icon cell has no icon attributes');
		}

		$tag = $link ? 'a' : 'div';
		$labelTag = $labelLink ? 'a' : 'span';

		$labelCell = self::getDeckAttributes($annotation ? 'util-annotation' : '', $labelAttributes);
		$valueCell = self::getDeckAttributes('', $valueAttributes);

		$h = '<'.$tag.' class="util-basket-row'.($total ? ' util-basket-total' : '').($tone === '' ? '' : ' util-basket-row-'.$tone).($link ? ' util-basket-row-link' : '').($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';
			$h .= ($icon === NULL) ? '<span></span>' : '<span '.self::getDeckAttributes('util-basket-icon', $iconAttributes).'>'.$icon.'</span>';
			$h .= '<'.$labelTag.($labelCell === '' ? '' : ' '.$labelCell).'>'.$label.($sub === '' ? '' : '<br/><span class="color-muted">'.$sub.'</span>').'</'.$labelTag.'>';
			$h .= '<span'.($valueCell === '' ? '' : ' '.$valueCell).'>'.$value.'</span>';
			$h .= $fold;
		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * Les totaux d'un panier, sous ses lignes (util-basket-totals) : un filet les sépare des lignes, aucun entre eux.
	 * `$rows` vient de `getBasketRow()`. `$class` s'ajoute après util-basket-totals, pour la marque d'un écran qui place
	 * le bloc, jamais pour une variante.
	 */
	public static function getBasketTotals(string $rows, string $class = ''): string {
		return '<div class="util-basket-totals'.($class === '' ? '' : ' '.$class).'">'.$rows.'</div>';
	}

	/**
	 * Le lien qui finit une `util-table` (util-table-add) : il y ajoute un rang, ou montre ceux qu'elle ne rend pas
	 * encore. `$label`, du HTML, suit `$icon`. `$attributes` passe par `attrs()` et porte le geste, `data-ajax`,
	 * `data-dropdown` ou la marque que lit le script de l'écran. `$class` s'ajoute après util-table-add, pour une marque
	 * de package ou `hide`. La saisie que le geste ouvre à sa place, util-table-add-entry, s'écrit à l'écran : ses champs
	 * suivent les colonnes de la table.
	 */
	public static function getTableAdd(string $label, string $icon, array $attributes = [], string $class = ''): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a table add link goes through $class');
		}

		$h = '<a class="util-table-row util-table-add'.($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';
			$h .= '<div><span class="util-table-add-icon">'.\Asset::icon($icon).'</span><span>'.$label.'</span></div>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le chevron d'un pli, qui tourne quand le pli s'ouvre. Il ne charge aucun geste : celui-ci suit la classe du pli
	 * qui en a besoin (`getFoldLinks()`, `getFoldRow()`). `$class` s'ajoute après util-fold-chevron et `$attributes`
	 * passe par `attrs()`, pour un écran dont la feuille ou le geste lisent le chevron par sa propre marque. `$class`
	 * à 'util-fold-chevron-deep' le fait tourner avec un pli ouvert ou un `<details>` ouvert posé plus loin que la
	 * tête de pli, quand ce qui le déplie n'est pas un util-fold-head.
	 */
	public static function getFoldChevron(string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a fold chevron goes through $class');
		}

		return '<span class="util-fold-chevron'.($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.\Asset::icon('chevron-down').'</span>';

	}

	/**
	 * La tête d'un pli (`getFold()`), un bouton que Tab atteint, son libellé suivi du chevron. `$onclick` à NULL
	 * bascule `util-fold-open` sur le pli qui l'enveloppe ; à '', la tête n'a pas de geste à elle, l'écran la tient
	 * par son script. `$class` s'ajoute après util-fold-head, `$attributes` passe par `attrs()`. `$tag` à 'a' la
	 * rend en balise `a` sans `href`, que Tab n'atteint pas, seulement quand son libellé porte un bloc (un `div`, un titre)
	 * qu'un bouton ne peut pas contenir.
	 */
	public static function getFoldHead(string $label, ?string $onclick = NULL, string $class = '', array $attributes = [], string $tag = 'button'): string {

		if(array_key_exists('class', $attributes) or array_key_exists('onclick', $attributes)) {
			throw new \Exception('The class and the gesture of a fold head go through $class and $onclick');
		}

		$onclick ??= 'this.closest(".util-fold").classList.toggle("util-fold-open")';

		$open = match($tag) {
			'button' => '<button type="button"',
			'a' => '<a'
		};

		return $open.' class="util-fold-head'.($class === '' ? '' : ' '.$class).'"'.($onclick === '' ? '' : ' '.attr('onclick', $onclick)).($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$label.self::getFoldChevron().'</'.$tag.'>';

	}

	/**
	 * Une section repliée par sa tête : le pli, `$head` tel quel, puis le contenu dans util-fold-content. La tête se
	 * rend par `getFoldHead()` et se pose où l'écran la veut : nue, dans le titre qui garde sa balise
	 * (`<h3>`), ou dans un util-title à côté de ce qui l'accompagne ; un résumé util-fold-summary la suit dans
	 * `$head`. `$open` ouvre le pli d'office. `$class` s'ajoute au pli, `$attributes` passe par `attrs()`, et
	 * `$contentClass` s'ajoute au contenu.
	 */
	public static function getFold(string $head, string $content, bool $open = FALSE, string $class = '', array $attributes = [], string $contentClass = ''): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a fold goes through $class');
		}

		$h = '<div class="util-fold'.($open ? ' util-fold-open' : '').($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';
			$h .= $head;
			$h .= '<div class="util-fold-content'.($contentClass === '' ? '' : ' '.$contentClass).'">'.$content.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un champ de formulaire replié sur sa valeur, dans la colonne du champ d'un `$form->group()` : la valeur se
	 * lit comme celle d'un champ, suivie du chevron, et un clic la remplace par le champ. Il ne se replie plus,
	 * la valeur ne disant plus ce que le champ porte dès qu'on y touche. Ouvert d'office (`$open`), c'est à
	 * l'écran de le replier, sur la valeur qu'il y écrit.
	 */
	public static function getFoldField(string $value, string $field, bool $open = FALSE): string {

		$h = '<div class="util-fold util-fold-field'.($open ? ' util-fold-open' : '').'">';
			$h .= '<a class="util-fold-head" '.attr('onclick', 'this.closest(".util-fold").classList.add("util-fold-open")').'>';
				$h .= '<span>'.$value.'</span>';
				$h .= self::getFoldChevron();
			$h .= '</a>';
			$h .= '<div class="util-fold-content">'.$field.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de liens util-fold-links, chacun pliant un groupe de formulaire rendu plus bas par
	 * `getFoldLinked()`, quand ce groupe reste le plus souvent vide. Un lien peut venir enveloppé, masqué
	 * avec ce qui l'enveloppe, et la ligne part quand plus aucun ne s'y montre. Le geste est celui de
	 * `MainFold` (`fold.js`).
	 */
	public static function getFoldLinks(string ...$links): string {

		\Asset::js('main', 'fold.js');

		return '<div class="util-fold-links">'.implode('', $links).'</div>';

	}

	/**
	 * Un lien de util-fold-links, qui déplie le groupe `$name` du formulaire.
	 */
	public static function getFoldLink(string $name, string $label): string {

		$h = '<a class="util-fold-head" data-fold="'.$name.'">';
			$h .= '<span>'.$label.'</span>';
			$h .= self::getFoldChevron();
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le groupe de formulaire que plie le lien `$name` de util-fold-links. Ouvert d'office (`$open`) quand il porte
	 * déjà une valeur, c'est à l'écran de ne pas poser son lien.
	 */
	public static function getFoldLinked(string $name, string $content, bool $open = FALSE): string {
		return '<div class="util-fold'.($open ? ' util-fold-open' : '').'" data-fold="'.$name.'"><div class="util-fold-content">'.$content.'</div></div>';
	}

	/**
	 * Un rang de grille de saisie (`util-table-row`) replié sur sa tête sous 768 px, `util-fold-row`, quand on ne
	 * remplit que quelques rangs d'une longue liste. `$head` est le libellé, posé dans un seul enfant avant le
	 * chevron, et chaque élément de `$contents` une cellule qui se replie, dont les champs sont des `input` : le
	 * geste ne regarde qu'eux pour savoir si un rang est vide et pour l'ouvrir au clavier. `$open` ouvre d'office
	 * un rang déjà rempli. Une cellule qui porte un message pose `data-fold-hold` sur son élément : le rang ne se
	 * replie pas tant qu'il porte un texte, ni tant qu'une erreur est posée sur un champ. Le geste est celui de
	 * `MainFoldEntry` (`fold.js`), qui lit la même classe que la feuille : c'est ici seulement qu'elle s'écrit, pour
	 * qu'un rang replié ne se rende jamais sans le geste qui l'ouvre.
	 */
	public static function getFoldRow(string $head, array $contents, bool $open = FALSE, string $class = '', string $headClass = '', string $contentClass = ''): string {

		\Asset::js('main', 'fold.js');

		$h = '<div class="util-table-row util-fold util-fold-row'.($open ? ' util-fold-open' : '').($class === '' ? '' : ' '.$class).'">';

			$h .= '<div class="util-fold-head'.($headClass === '' ? '' : ' '.$headClass).'">';
				$h .= '<span>'.$head.'</span>';
				$h .= self::getFoldChevron();
			$h .= '</div>';

			foreach($contents as $content) {
				$h .= '<div class="util-fold-content'.($contentClass === '' ? '' : ' '.$contentClass).'">'.$content.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un carrousel util-carousel, une diapositive à la fois ou plusieurs cartes en rangée, démarré par `MainCarousel`
	 * (`carousel.js`), qu'elle charge. C'est ici seulement que s'écrit le balisage que le script lit : la piste, les
	 * diapositives, les points ou les chevrons.
	 *
	 * Chaque diapositive est un tableau : `content`, son HTML déjà encodé ; `label`, son nom en texte brut, encodé ici ;
	 * `current`, la diapositive montrée d'abord ; `class`, ce qui fait d'elle une carte (`util-card`) ou la met en page
	 * dans son package ; `attributes`, posés par `attrs()`, une variable de mise en page comprise.
	 *
	 * `$nav` remplace les points par deux chevrons autour du nom de la diapositive montrée, d'abord celle qui porte
	 * `current`, à défaut la première : chaque diapositive porte alors un nom. Sans chevrons, les points ne se posent
	 * qu'à partir de deux diapositives. `$layout` vaut '' pour une diapositive à la fois, `cards` pour des cartes en
	 * rangée, `spread` pour toutes les diapositives côte à côte quand la place le permet. `$key` garde la diapositive
	 * regardée quand le carrousel est redessiné sous la même clé. `$class` porte la mise en page du contenu, propre au
	 * package, jamais une variante du carrousel.
	 *
	 * @param array<int, array{content: string, label?: string, current?: bool, class?: string, attributes?: array}> $slides
	 */
	public static function getCarousel(array $slides, bool $nav = FALSE, string $layout = '', ?string $key = NULL, string $class = ''): string {

		if($slides === []) {
			throw new \Exception('A carousel has at least one slide');
		}

		$current = NULL;

		foreach($slides as $slide) {

			if(array_key_exists('class', $slide['attributes'] ?? [])) {
				throw new \Exception('The class of a slide goes through its class key');
			}

			if($nav and ($slide['label'] ?? NULL) === NULL) {
				throw new \Exception('Each slide of a carousel with a nav has a label');
			}

			if($current === NULL and ($slide['current'] ?? FALSE)) {
				$current = $slide;
			}

		}

		\Asset::js('main', 'carousel.js');

		$classes = 'util-carousel'.match($layout) {
			'' => '',
			'cards' => ' util-carousel-cards',
			'spread' => ' util-carousel-spread',
		};

		$h = '<div class="'.$classes.($class === '' ? '' : ' '.$class).'"'.($key === NULL ? '' : ' '.attr('data-carousel-key', $key)).' onrender="MainCarousel.start(this)">';

			if($nav) {

				$h .= '<div class="util-carousel-nav">';
					$h .= '<button type="button" class="btn btn-only-icon btn-xs btn-outline-secondary" data-carousel-step="-1">'.\Asset::icon('chevron-left').'<span class="util-icon-name">'.s("Précédent").'</span></button>';
					$h .= '<span class="util-carousel-label">'.encode(($current ?? reset($slides))['label']).'</span>';
					$h .= '<button type="button" class="btn btn-only-icon btn-xs btn-outline-secondary" data-carousel-step="1">'.\Asset::icon('chevron-right').'<span class="util-icon-name">'.s("Suivant").'</span></button>';
				$h .= '</div>';

			}

			$h .= '<div class="util-carousel-track">';

				foreach($slides as $slide) {

					$attributes = $slide['attributes'] ?? [];

					$h .= '<div class="util-carousel-slide'.(($slide['class'] ?? '') === '' ? '' : ' '.$slide['class']).'"';
					$h .= ($attributes === [] ? '' : ' '.attrs($attributes));
					$h .= (($slide['label'] ?? NULL) === NULL ? '' : ' '.attr('data-carousel-label', $slide['label']));
					$h .= (($slide['current'] ?? FALSE) ? ' data-carousel-current' : '').'>';
						$h .= $slide['content'];
					$h .= '</div>';

				}

			$h .= '</div>';

			if($nav === FALSE and count($slides) > 1) {

				$h .= '<div class="util-carousel-dots">';
					$h .= str_repeat('<button type="button"></button>', count($slides));
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La poignée est un bouton pour se prendre au clavier : focalisée, les flèches haut et bas déplacent son élément
	 * d'un rang dans sa liste, et le dépôt s'enregistre comme celui de la souris (`dragHandle.js`). Son nom, masqué à
	 * l'œil, dit ce geste.
	 */
	public static function getDragHandle(): string {

		\Asset::js('main', 'dragHandle.js');

		return '<button type="button" class="util-drag-handle">'.\Asset::icon('grip-vertical').'<span class="util-icon-name">'.s("Déplacer avec les flèches haut et bas").'</span></button>';

	}

	/**
	 * Le picto du SIREN, une carte d'identité d'entreprise, à la taille d'une icône agrandie : Bootstrap Icons
	 * n'a de carte que pour une personne (`person-vcard`), d'où un symbole du dépôt que `\Asset::icon()`, qui
	 * ne lit que leur sprite, ne sert pas.
	 */
	public static function getSirenIcon(): string {

		return '<svg class="asset-icon asset-icon-siren asset-icon-lg" fill="currentColor"><use xlink:href="'.\Asset::getPath('main', 'siren.svg', 'image').'#siren"/></svg>';

	}

	/**
	 * Un SIREN et son picto, qui ne se séparent pas au retour à la ligne. `NULL` est un SIREN dont la
	 * lecture n'est pas sûre : il se montre « ? », comme une valeur absente.
	 */
	public static function getSiren(?string $siren): string {

		return '<span class="util-unit">'.self::getSirenIcon().'&nbsp;'.(($siren === NULL) ? '<span class="util-empty">?</span>' : encode($siren)).'</span>';

	}

	/**
	 * Un nom suivi du logo, pour ce qui est sur Ouvretaferme : un membre d'un groupe, une ferme rattachée. Le dernier
	 * mot et le logo ne se séparent pas au retour à la ligne. Le logo est dans un disque `util-circle-inline`, dont la
	 * marge tient lieu d'espace : une espace serait soulignée avec le nom dans un lien, la marge ne l'est pas.
	 * Le nom arrive échappé, comme le rend `\user\User::getName()` : une entité ne porte pas d'espace, la coupe ne
	 * tombe pas dedans.
	 */
	public static function getOtfName(string $encoded): string {

		$position = mb_strrpos($encoded, ' ');

		$head = ($position === FALSE) ? '' : mb_substr($encoded, 0, $position + 1);
		$last = ($position === FALSE) ? $encoded : mb_substr($encoded, $position + 1);

		return $head.'<span class="util-unit">'.$last.'<span class="util-circle util-circle-inline">'.\Asset::svg('main', 'svg/logo-otf.svg').'</span></span>';

	}

	/**
	 * `$badgeClass` s'ajoute à la seule marque : une pastille simple qui porte une taille par sa classe
	 * (`.payment-status`) la garde quand elle devient chiffrée.
	 */
	public static function getSplitBadge(string $label, string $value, string $class, string $badgeClass = ''): string {

		$h = '<span class="badge-split color-'.$class.'">';
			$h .= '<span class="badge '.self::getBadgeTint($class).($badgeClass === '' ? '' : ' '.$badgeClass).'">'.$label.'</span>';
			$h .= '<span class="badge-split-detail">'.$value.'</span>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * La teinte de marque qui répond à une couleur d'utilitaire, pour un appel qui sert la même couleur
	 * à un `color-*` et à une marque. Les deux échelles ne portent pas les mêmes noms : `secondary` et
	 * `muted` n'ont pas de `badge-*`, leur teinte de marque est `badge-info` et `badge-neutral`.
	 */
	public static function getBadgeTint(string $class): string {

		return match($class) {
			'secondary' => 'badge-info',
			'muted' => 'badge-neutral',
			default => 'badge-'.$class
		};

	}

	/**
	 * Une pastille de variation (util-variation), dans un flux dense : une ligne de tableau, un prix. `$text` arrive
	 * écrit en HTML, signe, flèche ou icône compris, et l'appelant pose l'espace qui la sépare de ce qui la précède. `$tone` dit ce
	 * que vaut l'écart pour qui lit, et non le signe du nombre, une baisse de charges étant une bonne nouvelle : 'good'
	 * (util-variation-up), 'bad' (util-variation-down), 'neutral', 'above' et 'below' (une position par rapport à une
	 * référence, ni bonne ni mauvaise, aux teintes que l'écran pose dans --variation-above et --variation-below), ''
	 * pour le châssis nu de l'écart nul, « = », et du « nouveau » d'un prix qui apparaît. `$attributes` se pose sur la pastille, sa clé
	 * `class` s'ajoutant à celle du composant.
	 */
	public static function getVariation(string $text, string $tone = '', array $attributes = []): string {

		$class = match($tone) {
			'' => 'util-variation',
			'good' => 'util-variation util-variation-up',
			'bad' => 'util-variation util-variation-down',
			'neutral' => 'util-variation util-variation-neutral',
			'above' => 'util-variation util-variation-above',
			'below' => 'util-variation util-variation-below',
		};

		if(($attributes['class'] ?? '') !== '') {
			$class .= ' '.$attributes['class'];
		}

		unset($attributes['class']);

		return '<span '.attrs(['class' => $class] + $attributes).'>'.$text.'</span>';

	}

	/**
	 * Une variation sous un chiffre clé (util-figure-variation), passée dans le `$more` de getFigure() ou de
	 * getFiguresLineItem(). `$text` arrive écrit en HTML, signe compris. `$tone` dit ce que vaut l'écart pour qui
	 * lit, et non le signe du nombre, comme dans getVariation() : 'good' (util-figure-variation-up), 'bad'
	 * (util-figure-variation-down), '' pour le gris d'un écart qui ne dit ni mieux ni moins bien. `$compared`, la
	 * référence de l'écart (une période, une année), suit le texte hors de sa teinte ; sans lui, la teinte prend toute
	 * la ligne. Un util-figures-line-item passe chaque span à la ligne : l'appelant y met l'écart et sa référence
	 * ensemble dans `$text`. Plusieurs écarts sous le même chiffre, un par span, restent écrits à la main.
	 */
	public static function getFigureVariation(string $text, string $tone = '', string $compared = ''): string {

		$class = match($tone) {
			'' => '',
			'good' => 'util-figure-variation-up',
			'bad' => 'util-figure-variation-down',
		};

		if($compared === '') {
			return '<div class="util-figure-variation'.($class === '' ? '' : ' '.$class).'">'.$text.'</div>';
		}

		return '<div class="util-figure-variation">'.($class === '' ? $text : '<span class="'.$class.'">'.$text.'</span>').' '.$compared.'</div>';

	}

	/**
	 * Un fond de courbes de niveau qui ne décrit aucun lieu, tiré d'un bruit de valeur.
	 *
	 * Il sert là où une carte manque : un dessin plutôt qu'un vide, sans jamais suggérer une
	 * position. La graine est l'identifiant de la structure, donc **le même fond à chaque visite
	 * et un fond par ferme** — tiré au hasard à l'affichage, il changerait de décor d'une page à
	 * l'autre, ce qui se lirait comme un défaut.
	 *
	 * ⚠️ Portage à l'identique d'une référence JS du chantier INRAE,
	 * et la fidélité est **prouvée octet pour octet** sur les cinq SVG de référence livrés avec
	 * elle. Ce n'est pas du zèle : le piège est l'arithmétique. `Math.imul` et `>>> 0` sont des
	 * opérations 32 bits, et la multiplication naïve en PHP déborde l'entier 64 bits vers un
	 * flottant — PHP le signale par « Implicit conversion from float 9.86E+18 loses precision »,
	 * et le dessin change entièrement. D'où `getMultiply32()`, qui multiplie par demi-mots.
	 *
	 * Le contrôle sait diverger : un seul bit changé dans le générateur décale la sortie dès le
	 * 156e octet.
	 */
	public static function getNoiseContours(int $seed, int $width, int $height, int $step = 8, ?string $background = '#EAF7EE', string $stroke = '#B9C4B2', string $strokeOpacity = '.9'): string {

		$levels = [0.3, 0.42, 0.54, 0.66, 0.78];
		$cells = [$width / 50, $height / 45];

		$random = self::getRandom32($seed);
		$noise = self::getNoise($random, (int)ceil($cells[0]) + 1, (int)ceil($cells[1]) + 1);

		$countX = (int)ceil($width / $step);
		$countY = (int)ceil($height / $step);

		$values = [];

		for($y = 0; $y <= $countY; $y++) {

			$values[$y] = [];

			for($x = 0; $x <= $countX; $x++) {
				$values[$y][] = $noise($x / $countX * $cells[0], $y / $countY * $cells[1]);
			}

		}

		$h = '';

		foreach($levels as $level) {
			$h .= '<path d="'.self::getContour($values, $level, $countX, $countY, $step).'" fill="none" stroke="'.$stroke.'" stroke-width="0.9" stroke-linecap="round" opacity="'.$strokeOpacity.'"/>';
		}

		// Un fond nul laisse voir la page à travers les courbes : le bandeau d'une fiche n'en pose
		// aucun, la scène garde le sien.
		$rectangle = ($background === NULL) ? '' : '<rect width="'.$width.'" height="'.$height.'" fill="'.$background.'"/>';

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$width.' '.$height.'" preserveAspectRatio="xMidYMid slice">'
			.$rectangle.$h.'</svg>';

	}

	/**
	 * Les segments d'une courbe de niveau, par marching squares.
	 *
	 * Les seize cas de la table disent, pour chaque configuration des quatre coins d'une cellule,
	 * quels côtés la courbe traverse. Deux cas en donnent deux : la courbe passe deux fois.
	 */
	private static function getContour(array $values, float $level, int $countX, int $countY, int $step): string {

		$segments = [
			[], [[2, 3]], [[1, 2]], [[1, 3]], [[0, 1]], [[0, 3], [1, 2]], [[0, 2]], [[0, 3]],
			[[0, 3]], [[0, 2]], [[0, 1], [2, 3]], [[0, 1]], [[1, 3]], [[1, 2]], [[2, 3]], []
		];

		$d = '';

		for($y = 0; $y < $countY; $y++) {

			for($x = 0; $x < $countX; $x++) {

				$topLeft = $values[$y][$x];
				$topRight = $values[$y][$x + 1];
				$bottomRight = $values[$y + 1][$x + 1];
				$bottomLeft = $values[$y + 1][$x];

				$left = $x * $step;
				$top = $y * $step;

				$cross = fn(float $from, float $to): float => ($level - $from) / ($to - $from);

				$edges = [
					[$left + $cross($topLeft, $topRight) * $step, $top],
					[$left + $step, $top + $cross($topRight, $bottomRight) * $step],
					[$left + $cross($bottomLeft, $bottomRight) * $step, $top + $step],
					[$left, $top + $cross($topLeft, $bottomLeft) * $step]
				];

				$index = ($topLeft > $level ? 8 : 0) | ($topRight > $level ? 4 : 0)
					| ($bottomRight > $level ? 2 : 0) | ($bottomLeft > $level ? 1 : 0);

				foreach($segments[$index] as [$from, $to]) {
					$d .= 'M'.self::getDecimal($edges[$from][0]).' '.self::getDecimal($edges[$from][1])
						.'L'.self::getDecimal($edges[$to][0]).' '.self::getDecimal($edges[$to][1]);
				}

			}

		}

		return $d;

	}

	/**
	 * Le bruit de valeur : un treillis de valeurs tirées, interpolées en douceur entre elles.
	 *
	 * ⚠️ Le treillis se tire **ligne par ligne**, et l'ordre des tirages fait partie du dessin :
	 * le générateur est une suite, la parcourir autrement rend un autre relief.
	 */
	private static function getNoise(\Closure $random, int $countX, int $countY): \Closure {

		$grid = [];

		for($y = 0; $y <= $countY; $y++) {

			$grid[$y] = [];

			for($x = 0; $x <= $countX; $x++) {
				$grid[$y][] = $random();
			}

		}

		return function(float $x, float $y) use ($grid, $countX, $countY): float {

			$cellX = (int)floor($x);
			$cellY = (int)floor($y);

			$offsetX = $x - $cellX;
			$offsetY = $y - $cellY;

			$gridX = min($cellX, $countX - 1);
			$gridY = min($cellY, $countY - 1);

			// Lissage aux bords de cellule : sans lui, les courbes cassent en lignes droites à
			// chaque frontière du treillis.
			$smooth = fn(float $t): float => $t * $t * (3 - 2 * $t);

			$topLeft = $grid[$gridY][$gridX];
			$topRight = $grid[$gridY][$gridX + 1];
			$bottomLeft = $grid[$gridY + 1][$gridX];
			$bottomRight = $grid[$gridY + 1][$gridX + 1];

			return $topLeft
				+ ($topRight - $topLeft) * $smooth($offsetX)
				+ ($bottomLeft - $topLeft) * $smooth($offsetY)
				+ ($topLeft - $topRight - $bottomLeft + $bottomRight) * $smooth($offsetX) * $smooth($offsetY);

		};

	}

	/** Le générateur mulberry32 : une graine, une suite de valeurs entre 0 et 1, toujours la même. */
	private static function getRandom32(int $seed): \Closure {

		$state = ($seed * 2654435761) & 0xFFFFFFFF;

		return function() use (&$state): float {

			$state = ($state + 0x6D2B79F5) & 0xFFFFFFFF;

			$value = $state;
			$value = self::getMultiply32($value ^ ($value >> 15), $value | 1);
			$value = ($value ^ ($value + self::getMultiply32($value ^ ($value >> 7), $value | 61))) & 0xFFFFFFFF;

			return (($value ^ ($value >> 14)) & 0xFFFFFFFF) / 4294967296;

		};

	}

	/**
	 * Une multiplication 32 bits, par demi-mots.
	 *
	 * ⚠️ `$a * $b` déborderait : deux facteurs de 32 bits font jusqu'à 64, et PHP bascule alors
	 * l'entier en flottant en perdant les bits de poids faible — ceux, précisément, dont le
	 * générateur a besoin. Le produit se fait donc en deux moitiés, comme `Math.imul`.
	 */
	private static function getMultiply32(int $a, int $b): int {

		$a &= 0xFFFFFFFF;
		$b &= 0xFFFFFFFF;

		$highA = ($a >> 16) & 0xFFFF;
		$lowA = $a & 0xFFFF;
		$highB = ($b >> 16) & 0xFFFF;
		$lowB = $b & 0xFFFF;

		return (($lowA * $lowB) + ((($highA * $lowB + $lowA * $highB) & 0xFFFF) << 16)) & 0xFFFFFFFF;

	}

	/**
	 * Une décimale, comme JavaScript l'écrit.
	 *
	 * ⚠️ `round()` de PHP arrondit la moitié en s'éloignant de zéro, `Math.round` de JS l'arrondit
	 * vers le haut. Les coordonnées d'une courbe sont positives, donc les deux coïncident ici —
	 * mais la forme explicite dit laquelle des deux règles le portage suit.
	 */
	private static function getDecimal(float $value): string {
		return (string)(floor($value * 10 + 0.5) / 10);
	}


	/**
	 * Une piste découpée en parts (util-progress), dans l'ordre des parts : de ce qui est fait à ce qui reste.
	 * Chaque part est [valeur, couleur] ou [valeur, couleur, attributs] : la couleur est un jeton (success, done,
	 * accounting…), 'missing' pour la part hachurée qui manque, ou ['color' => '#…'] pour une couleur de donnée, comme
	 * celle d'une action, posée en --util-progress-color. Les attributs passent par `attrs()`, pour le data-* qu'un script
	 * lit. Avec `$total`, une valeur est rapportée au total ; sans, elle est déjà en pour cent. Chaque largeur s'arrondit
	 * à une décimale, bornée entre 0 et 100, et une part nulle ne s'écrit pas, sauf si elle porte des attributs : un
	 * script la remplit ensuite. `$marker`, dans l'unité des parts, pose util-progress-marked et son repère ; `$strong`
	 * donne à la piste la teinte des bordures. `$attributes` va sur l'élément extérieur, l'enveloppe quand il y a un
	 * repère : sa classe s'ajoute après celle du socle, pour une marge ou une place dans la ligne. Tout est en span, pour
	 * se poser aussi dans une ligne de texte. Une part sans couleur lève une exception, comme une classe ou un style posés
	 * dans ses attributs : elle rendrait une classe bg- vide et une part transparente. Une piste sans part reste permise.
	 */
	public static function getProgress(array $parts, ?float $total = NULL, ?float $marker = NULL, bool $strong = FALSE, array $attributes = []): string {

		$class = $attributes['class'] ?? '';
		unset($attributes['class']);

		if(str_contains(' '.$class, ' util-')) {
			throw new \Exception('A variant of util-progress goes through the arguments of getProgress()');
		}

		$percent = fn(float $value): float => ($total === NULL) ? self::getProgressWidth($value) : self::getProgressWidth(($total > 0) ? $value / $total * 100 : 0.0);

		$track = '';

		foreach($parts as $part) {

			$color = $part[1] ?? NULL;

			if($color === NULL or $color === '' or (is_array($color) and ($color['color'] ?? '') === '')) {
				throw new \Exception('Each part of getProgress() carries its color');
			}

			[$value, $color, $partAttributes] = $part + [2 => []];

			if(array_key_exists('class', $partAttributes) or array_key_exists('style', $partAttributes)) {
				throw new \Exception('The color and the width of a part go through getProgress()');
			}

			$width = $percent((float)$value);

			if($width === 0.0 and $partAttributes === []) {
				continue;
			}

			if(is_array($color)) {
				$partClass = 'util-progress-part';
				$style = '--util-progress-color: '.$color['color'].'; width: '.$width.'%';
			} else {
				$partClass = 'util-progress-part '.($color === 'missing' ? 'util-progress-part-missing' : 'bg-'.$color);
				$style = 'width: '.$width.'%';
			}

			$track .= '<span '.attrs(['class' => $partClass, 'style' => $style] + $partAttributes).'></span>';

		}

		$trackClass = 'util-progress'.($strong ? ' util-progress-strong' : '');

		if($marker === NULL) {
			return '<span '.attrs(['class' => trim($trackClass.' '.$class)] + $attributes).'>'.$track.'</span>';
		}

		$h = '<span '.attrs(['class' => trim('util-progress-marked '.$class)] + $attributes).'>';
			$h .= '<span class="'.$trackClass.'">'.$track.'</span>';
			$h .= '<span class="util-progress-marker" style="left: '.$percent($marker).'%"></span>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * La largeur d'une part ou la place d'un repère, en pour cent de la piste : une décimale, bornée entre 0 et 100.
	 */
	private static function getProgressWidth(float $value): float {
		return max(0.0, min(100.0, round($value, 1)));
	}

	/**
	 * Anneau de répartition : une part par segment, dans l'ordre donné.
	 *
	 * Les parts sont des couples [pourcentage, classe de couleur]. Les bornes du dégradé se
	 * calculent ici et non en CSS : un `conic-gradient` ne sait pas additionner ses propres
	 * segments, chacun doit recevoir son angle de début et de fin.
	 *
	 * L'anneau donne la répartition d'un coup d'œil, il ne donne pas les valeurs : il
	 * s'accompagne toujours de badges scindés ou d'une légende chiffrée.
	 *
	 * `$hollow` découpe le trou (util-ring-hollow) pour un anneau posé ailleurs que sur le fond de la page.
	 */
	public static function getRing(array $parts, string $size = '7rem', bool $hollow = FALSE): string {

		$stops = [];
		$start = 0;

		foreach($parts as [$value, $class]) {

			$stop = $start + $value;
			$stops[] = 'var(--'.$class.') '.$start.'% '.$stop.'%';
			$start = $stop;

		}

		if($stops === []) {
			return '';
		}

		return '<div class="util-ring'.($hollow ? ' util-ring-hollow' : '').'" style="width: '.$size.'; background-image: conic-gradient('.implode(', ', $stops).')"></div>';

	}

	/**
	 * Une répartition (util-share) : des rangées comparées sur une même échelle, rendues par getShareRow(), puis la
	 * phrase de getShareRest() ou le total de getShareTotal(). `$rows` arrive rendu, un titre de carte compris.
	 * `$inline` pose chaque barre sur la ligne de son libellé (util-share-inline), `$thin` laisse les barres à la
	 * hauteur d'une util-progress, pour une barre qui illustre la valeur sans peser plus qu'elle (util-share-thin).
	 * `$class` ne reçoit que l'enveloppe (util-card, util-block bg-background) et une marge, jamais une variante ;
	 * `$attributes` porte l'identifiant, jamais la classe.
	 */
	public static function getShare(string $rows, bool $inline = FALSE, bool $thin = FALSE, string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a share goes through $class');
		}

		$class = 'util-share'.($inline ? ' util-share-inline' : '').($thin ? ' util-share-thin' : '').($class === '' ? '' : ' '.$class);

		return '<div '.attrs(['class' => $class] + $attributes).'>'.$rows.'</div>';

	}

	/**
	 * Une rangée de getShare() : le libellé et son détail, la valeur et le sien, puis la barre et sa légende. Les textes
	 * arrivent rendus et encodés. `$parts` et `$total` se lisent comme dans getProgress(), sur une échelle commune à
	 * toutes les rangées de la répartition, et une rangée sans part n'a pas de barre. `$legend`, à clés égales avec
	 * `$parts`, nomme les parts sous la barre : une clé sans part garde sa ligne sans pastille, et l'appelant décide de
	 * la légende en la donnant ou non. `$lead` se pose devant le libellé, dans la première piste (une vignette, une
	 * case). `$tone` teint la valeur (primary, danger, muted). `$tag` et `$attributes` font d'une rangée un label qu'on
	 * choisit ; une classe y passe pour le package, jamais une classe du socle.
	 */
	public static function getShareRow(string $label, string $value, string $detail = '', array $parts = [], ?float $total = NULL, array $legend = [], string $valueDetail = '', string $lead = '', string $tone = '', string $tag = 'div', array $attributes = []): string {

		if(str_contains(' '.($attributes['class'] ?? ''), ' util-')) {
			throw new \Exception('A variant of util-share goes through the arguments of getShare() and getShareRow()');
		}

		$labelBlock = '<div class="util-share-label">'.$label.($detail === '' ? '' : ' <span class="util-share-detail">'.$detail.'</span>').'</div>';

		$h = '<'.$tag.' '.attrs(['class' => trim('util-share-row '.($attributes['class'] ?? ''))] + $attributes).'>';

			$h .= ($lead === '') ? $labelBlock : self::getVignette('div', $lead, $labelBlock);
			$h .= '<div class="util-share-value'.self::getShareTone($tone).'">'.$value.($valueDetail === '' ? '' : '<span class="util-share-detail">'.$valueDetail.'</span>').'</div>';

			if($parts !== []) {
				$h .= self::getProgress($parts, $total);
			}

			if($legend !== []) {

				$entries = [];

				foreach($legend as $key => $text) {
					$entries[] = self::getLegendItem($text, array_key_exists($key, $parts) ? self::getShareMark($parts[$key][1]) : '');
				}

				$h .= self::getLegend($entries, class: 'util-share-legend');

			}

		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * La clé des couleurs d'un graphique ou d'une grille (util-legend). `$items` prend des entrées déjà rendues par
	 * getLegendItem(), dans l'ordre où elles se lisent ; `$column` en met une par ligne, à côté d'un anneau. La classe d'un
	 * écran (`$class`, un espacement, une règle de placement) et ses attributs (`id`, `data-*`) se posent sur la légende.
	 * Sans entrée, la légende reste là pour un script qui la remplit.
	 */
	public static function getLegend(array $items, bool $column = FALSE, string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a legend goes through $class');
		}

		return '<div '.attrs(['class' => trim('util-legend'.($column ? ' util-legend-column' : '').' '.$class)] + $attributes).'>'.implode('', $items).'</div>';

	}

	/**
	 * Une entrée de légende : sa marque, puis son libellé. `$mark` vient de getLegendMark(), ou d'une fonction qui bâtit une
	 * marque à sa forme (getCalendarSheetMark(), getRing(), getLockedBar()). `$class` s'ajoute à la classe de l'entrée, comme
	 * pour getLegend().
	 */
	public static function getLegendItem(string $label, string $mark = '', string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a legend item goes through $class');
		}

		return '<span '.attrs(['class' => trim('util-legend-item '.$class)] + $attributes).'>'.$mark.$label.'</span>';

	}

	/**
	 * La pastille d'une entrée : `$class` donne sa teinte (`bg-<jeton>`, `util-legend-mark-absent`, la classe d'un écran qui
	 * pose sa couleur), `$style` une couleur de donnée ou une variable CSS que seule la donnée connaît.
	 */
	public static function getLegendMark(string $class = '', string $style = ''): string {

		return '<i '.attrs(['class' => trim('util-legend-mark '.$class), 'style' => ($style === '') ? NULL : $style]).'></i>';

	}

	/**
	 * La pastille de légende d'une part, dans la couleur que getProgress() lui donne : un jeton, la part hachurée qui
	 * manque, ou une couleur de donnée.
	 */
	private static function getShareMark(string|array $color): string {

		if(is_array($color)) {
			return self::getLegendMark(style: '--util-progress-color: '.$color['color']);
		}

		return self::getLegendMark($color === 'missing' ? 'util-progress-part-missing' : 'bg-'.$color);

	}

	/**
	 * La rangée du total d'une répartition, le trait d'addition sous le seul montant. Le signe égal s'écrit par
	 * l'appelant dans `$value`, une valeur qui n'est pas un montant n'en porte pas. `$tone` se lit comme dans
	 * getShareRow().
	 */
	public static function getShareTotal(string $label, string $value, string $tone = ''): string {

		$h = '<div class="util-share-total">';
			$h .= '<div class="util-share-label">'.$label.'</div>';
			$h .= '<div class="util-share-value'.self::getShareTone($tone).'">'.$value.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La phrase qui conclut une répartition en disant ce qui reste. `$tone` se lit comme dans getShareRow().
	 */
	public static function getShareRest(string $text, string $tone = ''): string {
		return '<p class="util-share-rest'.self::getShareTone($tone).'">'.$text.'</p>';
	}

	private static function getShareTone(string $tone): string {

		return match($tone) {
			'' => '',
			'primary' => ' color-primary',
			'danger' => ' color-danger-on-light',
			'muted' => ' color-muted',
		};

	}

	/**
	 * Un rail gradué (util-rail) : des plages et un repère sur un axe de `$axis` pas, que la fonction place en pour cent
	 * de l'axe par getRailRange().
	 *
	 * Une plage est [début, fin] en pas de l'axe, ou [début, fin, options] : 'light' à TRUE en fait une plage d'appoint
	 * (util-rail-range-light), 'color' lui donne un jeton d'encre à elle, 'class' une classe de l'écran qui la désigne
	 * à sa feuille (le survol de Teammate), 'content' est du HTML déjà rendu qu'elle rogne,
	 * 'after' du HTML posé juste après elle dans l'axe, un lien qui la suit. `$marker` pose util-rail-marker, en pas de
	 * l'axe : un repère qui désigne une case de la graduation se pose à son milieu, n + 0,5.
	 *
	 * `$color` est le jeton de l'encre des plages, posé en color-<jeton> sur le rail, et `$flat` pose util-rail-flat. Ce
	 * que l'écran dessine lui-même dans l'axe, les éléments d'un éditeur, passe par `$track`, après les plages ; ce qu'il
	 * pose sous l'axe, les semaines de getRailMarks(), par `$content`, avant `$graduation`, que rend getGraduation().
	 */
	public static function getRail(float $axis, array $ranges, ?float $marker = NULL, string $graduation = '', string $color = '', bool $flat = FALSE, string $class = '', array $attributes = [], string $track = '', string $content = ''): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a rail goes through $class');
		}

		$classes = 'util-rail'.($flat ? ' util-rail-flat' : '').($color === '' ? '' : ' color-'.$color).($class === '' ? '' : ' '.$class);

		$h = '<div class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';

			$h .= '<div class="util-rail-track">';

				foreach($ranges as $range) {

					[$start, $stop, $options] = $range + [2 => []];
					[$left, $width] = self::getRailRange($axis, $start, $stop);

					$rangeClass = 'util-rail-range'.(($options['light'] ?? FALSE) ? ' util-rail-range-light' : '').(isset($options['color']) ? ' color-'.$options['color'] : '').(isset($options['class']) ? ' '.$options['class'] : '');

					$h .= '<i class="'.$rangeClass.'" style="left: '.$left.'%; width: '.$width.'%">'.($options['content'] ?? '').'</i>';
					$h .= $options['after'] ?? '';

				}

				if($marker !== NULL) {
					$h .= '<i class="util-rail-marker" style="left: '.self::getRailPosition($axis, $marker).'%"></i>';
				}

				$h .= $track;

			$h .= '</div>';

			$h .= $content;
			$h .= $graduation;

		$h .= '</div>';

		return $h;

	}

	/**
	 * La place d'une plage de `$start` à `$stop` sur un axe de `$axis` pas, en pour cent : [gauche, largeur], à trois
	 * décimales. La plage est rognée aux bords de l'axe : ce qui commence avant lui part de 0, ce qui finit après lui
	 * s'arrête à 100. Une plage courte garde un pour cent de l'axe, sans quoi elle ne se verrait pas, et reste dans
	 * l'axe quand elle le finit. Un écran qui pose un lien sur l'étendue dessinée d'une plage la lit ici.
	 */
	public static function getRailRange(float $axis, float $start, float $stop): array {

		$from = min(max($start, 0.0), $axis);
		$to = min(max($stop, 0.0), $axis);

		$width = round(max(($to - $from) / $axis * 100, 1.0), 3);
		$left = round(min($from / $axis * 100, 100 - $width), 3);

		return [$left, $width];

	}

	/** La place d'un point à `$at` sur un axe de `$axis` pas, en pour cent, à trois décimales. */
	private static function getRailPosition(float $axis, float $at): float {
		return round($at / $axis * 100, 3);
	}

	/**
	 * Une graduation en cases égales (util-graduation), une case par pas. Un repère est son HTML rendu, vide pour une
	 * case muette, ou [HTML rendu, clé, classes] : la clé le passe en util-graduation-mark-key, et les classes s'y ajoutent, celle
	 * de getGraduationClass() ou celle d'un écran qui le lit. Seule, sans axe au-dessus, comme la tête d'une frise, elle
	 * se pose dans un util-rail-trackless (`$alone`).
	 */
	public static function getGraduation(array $marks, bool $alone = FALSE, string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a graduation goes through $class');
		}

		$h = '<div class="util-graduation'.($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';

			foreach($marks as $mark) {

				[$text, $key, $markClass] = is_array($mark) ? $mark + [1 => FALSE, 2 => ''] : [$mark, FALSE, ''];
				$markClass = trim($markClass);

				$h .= '<span class="util-graduation-mark'.($key ? ' util-graduation-mark-key' : '').($markClass === '' ? '' : ' '.$markClass).'">'.$text.'</span>';

			}

		$h .= '</div>';

		if($alone) {
			return '<div class="util-rail util-rail-trackless">'.$h.'</div>';
		}

		return $h;

	}

	/**
	 * La classe de densité d'un repère de semaines, précédée d'une espace : les multiples de dix, ceux de cinq, et les
	 * bornes (`$bound`), qui survivent quand la place manque, ou rien. L'appelant juge la borne sur la semaine ISO
	 * entière : un axe de plusieurs années revoit le même numéro de semaine.
	 */
	public static function getGraduationClass(int $week, bool $bound = FALSE): string {

		if($week % 10 === 0) {
			return ' util-graduation-mark-decade';
		}

		if($week % 5 === 0) {
			return ' util-graduation-mark-five';
		}

		if($bound) {
			return ' util-graduation-mark-bound';
		}

		return '';

	}

	/**
	 * Les semaines des étapes d'une frise (util-rail-marks), à poser dans le util-rail sous son util-rail-track. Chaque
	 * repère est un couple [position en pourcentage de l'axe, semaine ISO « 2026-W14 »], et un troisième membre à TRUE
	 * dit le bout d'une période : sa position est le bord droit de la période, son numéro celui de sa dernière semaine,
	 * et l'écart qui y mène compte cette semaine. Ce qui tient dans la place se décide à l'écran (MainRailMarks).
	 */
	public static function getRailMarks(array $marks): string {

		\Asset::js('main', 'railMarks.js');

		$points = [];

		foreach($marks as $mark) {

			[$at, $week, $end] = $mark + [2 => FALSE];
			$monday = strtotime($week);

			$points[] = [
				'at' => $at,
				'ts' => $end ? $monday + 7 * 86400 : $monday,
				'label' => s("s{value}", week_number($week)),
			];

		}

		return '<div class="util-rail-marks" data-marks="'.encode(json_encode($points)).'" data-delay="'.encode(s("{value}\u{00A0}sem.", ['value' => '{value}'])).'" onrender="MainRailMarks.start(this)"></div>';

	}

	public static function getCelebrateBits(int $number): string {

		$bits = [
			['top: 12%; left: 18%; --from-x: 520%; --from-y: 200%; --turn: -40deg', 'graine-corail'],
			['top: 42%; left: 12%; --from-x: 700%; --from-y: 40%; --turn: 25deg', 'graine-corail-2'],
			['top: 84%; left: 5%; --from-x: 480%; --from-y: -120%; --turn: 70deg', 'graine-corail-3'],
			['top: 10%; right: 18%; --from-x: -520%; --from-y: 200%; --turn: 30deg', 'graine-corail-4'],
			['top: 40%; right: 12%; --from-x: -700%; --from-y: 40%; --turn: -55deg', 'graine-corail'],
			['top: 84%; right: 5%; --from-x: -480%; --from-y: -120%; --turn: 15deg', 'graine-corail-2'],
		];

		$h = '';

		foreach(array_slice($bits, 0, $number) as [$style, $friend]) {
			$h .= '<span class="util-celebrate-bit" style="'.$style.'">'.\Asset::svg('main', 'friends/'.$friend.'.svg').'</span>';
		}

		return $h;

	}

	/**
	 * Le logo en ligne, et non en image, pour que ses quatre feuilles battent l'une après l'autre.
	 */
	public static function getLogoWait(): string {
		return '<div class="util-logo-wait">'.\Asset::svg('main', 'svg/logo-otf.svg').'</div>';
	}

	public static function getRating(float $value, ?int $count = NULL, bool $compact = FALSE, bool $large = FALSE, ?string $url = NULL): string {

		$number = \util\TextUi::number($value, 1);

		$tag = ($url === NULL) ? 'span' : 'a';

		$h = '<'.$tag.($url === NULL ? '' : ' href="'.$url.'"').' class="util-rating'.($large ? ' util-rating-lg' : '').'">';

			if($large) {
				$h .= '<span class="util-rating-value">'.$number.'</span>';
			}

			if($compact) {
				$h .= \Asset::icon('star-fill');
			} else {
				$h .= self::getRatingStars($value);
			}

			if($count !== NULL) {

				if($large === FALSE) {
					$h .= '<b>'.$number.'</b>';
				}

				$h .= '<span class="util-annotation">'.p("{value} avis", "{value} avis", $count, ['value' => \util\TextUi::number($count)]).'</span>';

			}

		$h .= '</'.$tag.'>';

		return $h;

	}

	private static function getRatingStars(float $value): string {

		$h = '<span class="util-rating-stars">';

			for($star = 1; $star <= 5; $star++) {

				if($value >= $star) {
					$h .= \Asset::icon('star-fill');
				} else if($value >= $star - 0.5) {
					$h .= \Asset::icon('star-half');
				} else {
					$h .= '<span class="util-rating-off">'.\Asset::icon('star-fill').'</span>';
				}

			}

		$h .= '</span>';

		return $h;

	}

	/**
	 * Les radios vont de 1 à 5, dans l'ordre où on lit les étoiles et où les flèches du clavier les
	 * parcourent. Le sélecteur `~` n'atteint que ce qui suit : l'allumage part donc de toutes les
	 * étoiles et éteint celles qui suivent la note cochée (`util-rating-input`, component.css).
	 * `:has()` laisserait la croix en dernier, et Tab entrerait sur 1 dans un champ sans note, mais il
	 * est écarté depuis le premier dessin du champ (2026-09-29) pour son coût sur Firefox.
	 *
	 * `clearable` ajoute un radio de valeur vide, rendu en croix : « sans avis ». Il vient en tête,
	 * pour qu'une fois coché il précède toutes les étoiles et les éteigne, et son `order` le replace à
	 * droite des étoiles. Il n'est jamais coché au rendu : une note vide ne poste rien.
	 * Choisi, il poste une chaîne vide, que `build()` ne rend NULL que sur une propriété nullable.
	 * `small` réduit les étoiles au bureau, pour une ligne de liste.
	 */
	public static function getRatingField(\util\FormUi $form, string $name, ?int $value, bool $clearable = FALSE, bool $small = FALSE): string {

		$h = '<div class="util-rating-input'.($small ? ' util-rating-input-sm' : '').'">';

			if($clearable) {
				$h .= $form->inputRadio($name, '', attributes: ['id' => $name.'None', 'checked' => FALSE]);
				$h .= '<label for="'.$name.'None" class="util-rating-clear">'.\Asset::icon('x-lg').'</label>';
			}

			for($star = 1; $star <= 5; $star++) {

				$h .= $form->inputRadio($name, $star, selectedValue: $value);
				$h .= '<label for="'.$name.$star.'">'.\Asset::icon('star-fill').'</label>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une suite de mois à lire, chacun par son initiale (`util-months`) : `$months` donne, pour chaque
	 * case, le numéro du mois (`month`) et son état (`status`), NULL pour un mois vide, `done` pour un
	 * mois plein et `expected` pour un mois attendu. Douze colonnes par défaut, autant que de mois
	 * sinon, pour qu'une saison à cheval sur deux années s'aligne sur la grille de l'année entière.
	 */
	public static function getMonths(array $months): string {

		$labels = \util\DateUi::months(type: 'letter');

		$h = self::getMonthsOpen($months, 'util-months');

			foreach($months as ['month' => $month, 'status' => $status]) {

				$h .= '<label class="util-month">';
					if($status !== NULL) {
						$h .= '<span class="'.match($status) {
							'done' => 'util-month-done',
							'expected' => 'util-month-expected',
						}.'"></span>';
					}
					$h .= '<div>'.$labels[$month].'</div>';
				$h .= '</label>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les mêmes mois, à cocher : `$months` donne, pour chaque valeur postée, le numéro du mois
	 * (`month`) et s'il est coché (`checked`). `$postEmpty` poste une valeur vide avant les cases,
	 * comme `FormUi::checkboxes()` : sans elle, un champ dont aucun mois n'est coché n'est pas posté,
	 * et `build()` le prend pour un champ absent au lieu de le refuser. `$expected` dessine le mois
	 * coché comme un mois attendu de `getMonths()`, pour un champ qui saisit une prévision.
	 */
	public static function getMonthsField(\util\FormUi $form, string $name, array $months, bool $postEmpty = FALSE, bool $expected = FALSE): string {

		$labels = \util\DateUi::months(type: 'letter');

		$h = self::getMonthsOpen($months, $expected ? 'util-months util-months-form util-months-form-expected' : 'util-months util-months-form');

			if($postEmpty) {
				$h .= $form->hidden($name.'[]', '');
			}

			foreach($months as $value => ['month' => $month, 'checked' => $checked]) {

				$h .= '<label class="util-month">';
					$h .= $form->inputCheckbox($name.'[]', $value, ['checked' => $checked]);
					$h .= '<div>'.$labels[$month].'</div>';
				$h .= '</label>';

			}

		$h .= '</div>';

		return $h;

	}

	private static function getMonthsOpen(array $months, string $class): string {

		$count = count($months);

		return '<div class="'.$class.'"'.($count === 12 ? '' : ' style="--months: '.$count.'"').'>';

	}

	/**
	 * Les flèches de la période précédente et de la suivante autour de la période affichée, à la suite du titre
	 * de section qu'elles font changer (util-title-main). Une flèche sans période voisine reste éteinte à sa
	 * place : la période affichée ne se déplace pas quand on arrive au bout. `$current` est du HTML, déjà
	 * encodé par l'appelant : la période en libellé, ou le bouton du menu qui ouvre les autres.
	 */
	public static function getPeriodSteps(?string $urlBefore, string $current, ?string $urlAfter): string {

		$h = '<div class="util-period-steps">';
			$h .= self::getPeriodStep($urlBefore, 'chevron-left');
			$h .= $current;
			$h .= self::getPeriodStep($urlAfter, 'chevron-right');
		$h .= '</div>';

		return $h;

	}

	private static function getPeriodStep(?string $url, string $icon): string {

		if($url === NULL) {
			return '<a class="btn btn-sm btn-only-icon btn-outline-primary disabled">'.\Asset::icon($icon).'</a>';
		}

		return '<a href="'.$url.'" class="btn btn-sm btn-only-icon btn-outline-primary">'.\Asset::icon($icon).'</a>';

	}

	/**
	 * Le bloc qui tient la place d'une liste, d'un panneau ou d'une recherche vides, ou d'un écran qui
	 * attend un préalable, pose son titre, puis sa phrase et son geste s'il y en a. Un titre vide ne pose
	 * pas de h3, pour un vide qu'une phrase seule suffit à dire. Une liste vide garde util-block-empty,
	 * geste d'ajout compris. `$cta` passe en util-block-cta l'écran qui attend un préalable à régler sur
	 * une autre page, et le geste du bloc mène à cette page (critère du 2026-12-08).
	 *
	 * `$text` en tableau pose un paragraphe par entrée. `$attributes` se pose sur le bloc, l'id ou le
	 * data-* par lequel un script le trouve, et sa clé `class` s'ajoute à celle du bloc. `$after` se pose
	 * dans le bloc après le geste, pour ce qui n'est ni une phrase ni un bouton (un FormUi::info()).
	 * Les textes sont du HTML, déjà encodé par l'appelant.
	 */
	public static function getBlockEmpty(string $title, string|array $text = '', string $buttons = '', bool $cta = FALSE, array $attributes = [], string $after = ''): string {

		$class = $cta ? 'util-block-cta' : 'util-block-empty';

		if(($attributes['class'] ?? '') !== '') {
			$class .= ' '.$attributes['class'];
		}

		unset($attributes['class']);

		$h = '<div '.attrs(['class' => $class] + $attributes).'>';
			if($title !== '') {
				$h .= '<h3>'.$title.'</h3>';
			}
			foreach((array)$text as $paragraph) {
				if($paragraph !== '') {
					$h .= '<p>'.$paragraph.'</p>';
				}
			}
			if($buttons !== '') {
				$h .= '<div class="util-buttons">'.$buttons.'</div>';
			}
			$h .= $after;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne par offre, son nom puis son coût, telle que le pied d'offre de l'affiche la pose.
	 * `$friend`, un svg déjà rendu, se pose devant le nom de la première offre.
	 */
	private static function getOfferCosts(array $costs, string $friend = ''): string {

		$h = '';

		foreach($costs as $offer => $cost) {
			$h .= '<div class="util-offer-footer">';
				$h .= '<div class="util-offer-footer-name">'.$friend.'<div class="util-seed-name">'.$offer.'</div></div>';
				$friend = '';
				$h .= '<div class="util-offer-footer-price">'.$cost.'</div>';
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * Le voile d'une fonctionnalité réservée : la carte `$panel` (en général `getStartPoster()`) posée sur la forme de
	 * l'écran qu'elle ferme, `$above` au-dessus d'elle et `$below` qui continue dessous, que la carte couvre en partie.
	 * Les formes se composent avec `getLockedLegend()`, `getLockedChart()` et `getLockedLabel()`. Une forme propre à
	 * l'écran se dessine dans sa feuille, rendue ici pour hériter des deux jetons de `.util-locked` qu'elle lit,
	 * `--util-locked-shade` et `--util-locked-label`. Les formes montrent ce qu'est l'écran, jamais la donnée qu'il
	 * tient fermée.
	 */
	public static function getLocked(string $above, string $panel, string $below = ''): string {

		\Asset::css('main', 'lock.css');

		$h = '<div class="util-locked">';
			$h .= $above;
			$h .= '<div class="util-locked-panel">'.$panel.'</div>';
			$h .= $below;
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'affiche `$poster` (en général `getStartPoster()`) posée sur la forme de l'écran qu'elle ouvre, réduite et
	 * centrée : la forme se voit au-dessus d'elle et de chaque côté, puis s'éteint en fondu. `$shapes` sont les cartes
	 * de la forme, dessinées dans la feuille de l'écran, que `.util-locked-poster-shapes` range sur deux colonnes
	 * derrière l'affiche, ou sur `--util-locked-poster-columns` quand la feuille de l'écran le règle. L'appelant en
	 * donne assez pour descendre au-delà du fondu à toute largeur, et
	 * `.util-locked-poster-shapes` rogne le surplus.
	 */
	public static function getLockedPoster(string $shapes, string $poster): string {

		$h = '<div class="util-locked-poster">';
			$h .= self::getLocked('<div class="util-locked-poster-shapes">'.$shapes.'</div>', '<div class="util-locked-poster-body">'.$poster.'</div>');
		$h .= '</div>';

		return $h;

	}

	/**
	 * La barre de titre d'une forme, plus haute qu'une barre de texte, de `$width` rem.
	 */
	public static function getLockedTitle(float $width): string {
		return self::getLockedBar($width, 'util-locked-title');
	}

	/**
	 * Une rangée de barres neutres, une par largeur en rem : la légende d'un graphique.
	 */
	public static function getLockedLegend(array $widths): string {
		return '<div class="util-locked-legend">'.implode('', array_map(self::getLockedBar(...), $widths)).'</div>';
	}

	/**
	 * Le libellé d'une rangée, en barres neutres empilées, une par largeur en rem.
	 */
	public static function getLockedLabel(array $widths): string {
		return '<div class="util-locked-label">'.implode('', array_map(self::getLockedBar(...), $widths)).'</div>';
	}

	/**
	 * Des courbes sur l'axe des mois, une rangée par chemin svg tracé dans une boîte de 100 sur 40. Seul l'axe est écrit.
	 */
	public static function getLockedChart(array $curves): string {

		$h = '<div class="util-locked-chart">';

			foreach($curves as $curve) {
				$h .= self::getLockedLabel([5.5, 4]);
				$h .= '<svg class="util-locked-curve" viewBox="0 0 100 40" preserveAspectRatio="none"><path d="'.$curve.'"/></svg>';
			}

			$h .= '<div class="util-locked-axis-gap"></div>';
			$h .= '<div class="util-locked-axis">';
				foreach(\util\DateUi::months('short') as $name) {
					$h .= '<span>'.$name.'</span>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une petite courbe dans une ligne de tableau (`util-curve`), à l'échelle de sa ligne. `$values` porte une valeur par
	 * pas de l'axe, NULL pour un pas à venir : la courbe s'arrête, l'axe continue. `$limits` sont des repères
	 * horizontaux, `[['value' => float, 'dashed' => bool, 'icon' => ?string], …]`. L'échelle va de zéro au plus grand des
	 * repères et des valeurs, plus 8 %. L'appelant passe ses valeurs telles qu'il veut les voir, cumulées ou non.
	 * `icon`, facultatif, est le HTML d'une icône qui nomme son repère : elle paraît au survol, à la hauteur de son trait,
	 * contre le début de la courbe. Les icônes de tous les repères sont dans cette même colonne, quitte à se chevaucher
	 * quand leurs traits sont proches. Le cadre réserve la place de la colonne, pour qu'elle ne déborde pas de la cellule.
	 * `$frame` pose ce cadre même sans icône : dans une colonne où certaines courbes ont des icônes et d'autres non,
	 * toutes partent ainsi du même bord.
	 * Une valeur négative est posée sur l'axe, à zéro. Une seule valeur avant le premier NULL ne trace rien : il faut
	 * deux pas pour un trait.
	 */
	public static function getCurve(array $values, array $limits = [], bool $frame = FALSE): string {

		$width = 100;
		$height = 40;

		$drawn = array_filter($values, fn(?float $value) => $value !== NULL);
		$max = max([0.0, ...$drawn, ...array_column($limits, 'value')]) * 1.08;

		$getY = fn(float $value) => round($height - (($max > 0) ? max(0.0, $value) / $max * $height : 0.0), 2);
		$step = (count($values) > 1) ? $width / (count($values) - 1) : 0.0;

		$icons = [];

		$h = '<svg class="util-curve" viewBox="0 0 '.$width.' '.$height.'" preserveAspectRatio="none">';
			$h .= '<line class="util-curve-axis" x1="0" y1="'.$height.'" x2="'.$width.'" y2="'.$height.'"/>';

			foreach($limits as $limit) {

				$y = $getY($limit['value']);
				$h .= '<line class="util-curve-limit'.($limit['dashed'] ? ' util-curve-limit-dashed' : '').'" x1="0" y1="'.$y.'" x2="'.$width.'" y2="'.$y.'"/>';

				if(($limit['icon'] ?? NULL) !== NULL) {
					$icons[] = '<span class="util-curve-limit-icon" '.attr('style', '--curve-limit-y: '.round($y / $height * 100, 2).'%').'>'.$limit['icon'].'</span>';
				}

			}

			$points = [];

			foreach(array_values($values) as $position => $value) {

				if($value === NULL) {
					break;
				}

				$points[] = round($position * $step, 2).','.$getY($value);

			}

			if(count($points) > 1) {
				$h .= '<polyline class="util-curve-line" points="'.implode(' ', $points).'"/>';
			}

		$h .= '</svg>';

		if($icons === [] and $frame === FALSE) {
			return $h;
		}

		return '<span class="util-curve-frame">'.$h.implode('', $icons).'</span>';

	}

	/**
	 * Une barre neutre de `$width` rem, que `$class` habille pour la forme d'un écran voilé.
	 */
	public static function getLockedBar(float $width, string $class = ''): string {
		return '<i class="util-locked-bar'.($class === '' ? '' : ' '.$class).'" '.attr('style', 'width: '.$width.'rem').'></i>';
	}

	/**
	 * Le solde d'un compte en util-balance, posé en tête de sa page ou de la liste de ses opérations comme le
	 * bandeau d'un relevé : c'est le chiffre qu'on vient vérifier. `$label` et `$value` sont du HTML, déjà encodé
	 * par l'appelant.
	 */
	public static function getBalance(string $label, string $value): string {

		$h = '<div class="util-balance">';
			$h .= '<div>'.$label.'</div>';
			$h .= '<div class="util-balance-value">'.$value.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le constat d'une carte qui garde son cadre et son titre, comme « Aucune récolte ». `$text` en chaîne se pose
	 * dans le bloc tel quel, et en tableau pose un paragraphe par entrée. `$buttons` se pose à la suite du texte, sans
	 * conteneur : un lien ou un bouton en ligne. `$attributes` se pose sur le bloc, l'id ou le data-* par lequel un
	 * script le trouve, et sa clé `class` s'ajoute à celle du bloc. Les textes sont du HTML, déjà encodé par l'appelant.
	 *
	 * Une liste, un panneau ou une recherche entièrement vides prennent `getBlockEmpty()`, le mot qui dit pourquoi
	 * une valeur manque `getEmptyValue()`, et le lecteur sans droit d'écriture `getEmptyRead()`.
	 */
	public static function getEmpty(string|array $text, string $buttons = '', array $attributes = []): string {

		$class = 'util-empty';

		if(($attributes['class'] ?? '') !== '') {
			$class .= ' '.$attributes['class'];
		}

		unset($attributes['class']);

		$h = '<div '.attrs(['class' => $class] + $attributes).'>';
			if(is_array($text)) {
				foreach($text as $paragraph) {
					$h .= '<p>'.$paragraph.'</p>';
				}
			} else {
				$h .= $text;
			}
			$h .= $buttons;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le mot qui dit pourquoi une valeur manque, au fil d'un texte ou dans une cellule, en ligne et sans silhouette.
	 * Une cellule sans valeur ni mot prend `\util\TextUi::none()`. `$text` est du HTML, déjà encodé par l'appelant.
	 */
	public static function getEmptyValue(string $text): string {

		return '<span class="util-empty">'.$text.'</span>';

	}

	/**
	 * L'état vide d'un écran que ce lecteur ne peut pas remplir.
	 *
	 * ⚠️ **Un écran vide propose un geste, et un geste suppose un droit.** Servi à qui ne peut
	 * pas écrire, un `util-start` avec son bouton propose une action que la route refusera, et
	 * son texte au possessif — « le plan de culture de **votre** ferme » — parle d'une ferme qui
	 * n'est pas la sienne. Relevé le 12/09/2026 : six écrans de production sur huit le faisaient.
	 *
	 * ⚠️ **Deux lecteurs sans droit d'écriture, et non un.** Un **membre** de la ferme lit la
	 * raison — il peut demander ce droit, elle le concerne. Un **visiteur** venu d'un groupe n'a
	 * aucune raison de vouloir agir : lui expliquer pourquoi il ne peut pas l'invite à chercher un
	 * droit dont il n'a que faire, et fait du vide un refus. La bascule est donc `isMember()` et
	 * jamais le droit d'écriture, qui ne distingue pas les deux.
	 *
	 * ⚠️ **Le lien est facultatif et ne se reconduit pas par principe** : il ne se pose que s'il
	 * mène là où ce lecteur-là peut aller, sinon il déplace le refus d'un cran.
	 */
	public static function getEmptyRead(\structure\Structure $eStructure, string $member, string $visitor, string $link = ''): string {

		return self::getEmpty([$eStructure->isMember() ? $member : $visitor], $link);

	}

	/**
	 * Le libellé d'un geste : son icône, puis son texte, qui disparaît sous 576 px quand l'icône se
	 * comprend seule. Le geste d'action d'une tête garde son mot, par `getActionLabel()`.
	 * `$label` est du HTML.
	 */
	public static function getGestureLabel(string $icon, string $label): string {
		return \Asset::icon($icon).'<span class="hide-xs-down"> '.$label.'</span>';
	}

	/**
	 * Le libellé du geste d'action d'une tête : son icône, puis son mot, à toutes les largeurs. Une
	 * icône seule ne dit pas un geste que l'utilisateur rencontre pour la première fois. `$label` est
	 * du HTML.
	 */
	public static function getActionLabel(string $icon, string $label): string {
		return \Asset::icon($icon).' '.$label;
	}

	/**
	 * L'étiquette d'un jeton util-date : le jour de la semaine abrégé et le numéro du jour, puis
	 * l'icône qui dit pourquoi la date est verrouillée, annulée ou livrée. `$weekday` va de 1 (lundi)
	 * à 7, comme `date('N')`.
	 */
	public static function getDateLabel(int $weekday, int $day, ?string $icon = NULL): string {

		$h = '<b>'.\util\DateUi::getDayNameShort($weekday).' '.$day.'</b>';

		if($icon !== NULL) {
			$h .= \Asset::icon($icon);
		}

		return $h;

	}

	/**
	 * Le geste principal d'un écran quand c'est une création, celui que reçoit l'argument `create` de
	 * `getPageHeader()`, ou son rappel sous une longue liste. Il garde son mot à toutes les largeurs
	 * (`getActionLabel()`).
	 * Une classe passée dans `$attributes` s'ajoute à `btn btn-secondary`. `$label` est du HTML.
	 */
	public static function getCreateButton(string $url, string $label, string $icon = 'plus-circle', array $attributes = []): string {
		return self::getActionButton($label, $icon, ['href' => $url] + $attributes);
	}

	/**
	 * Le geste principal d'un écran quand ce n'est pas une création (déposer, signer, envoyer, prendre),
	 * sous la même forme que `getCreateButton()`. `$attributes` porte le geste, `href` ou `data-ajax` et
	 * ses `post-*` ; une classe s'y ajoute à `btn btn-secondary`. `$label` est du HTML.
	 */
	public static function getActionButton(string $label, string $icon, array $attributes): string {

		$attributes['class'] = 'btn btn-secondary '.($attributes['class'] ?? '');

		return '<a '.attrs($attributes).'>'.self::getActionLabel($icon, $label).'</a>';

	}

	/**
	 * Un geste d'un objet en disque légendé (util-disc-link) : l'icône dans un util-circle, puis le libellé, du HTML.
	 * `$attributes` porte le lien, `href` ou `data-ajax` et ses `post-*`, sans `class` : le geste n'a qu'une forme.
	 * `$quick` ouvre une saisie rapide à la place d'un lien : la chaîne d'attributs que rend déjà assemblée
	 * `Element::getQuickAttributes()`, que `attrs()` échapperait une seconde fois.
	 * `$disabled` éteint un geste impossible à sa place, sans lien : `$label` dit alors ce qui manque.
	 */
	public static function getDiscLink(string $label, string $icon, array $attributes, ?string $quick = NULL, bool $disabled = FALSE): string {

		return '<a '.attrs($attributes + ['class' => 'util-disc-link'.($disabled ? ' disabled' : '')]).(($quick === NULL) ? '' : ' '.$quick).'>'.self::getDiscLabel($label, $icon).'</a>';

	}

	/**
	 * Le contenu d'un disque, pour un lien qu'un autre composant écrit, comme celui qui ouvre le choix d'une photo
	 * (`\media\MediaUi::getUploadLink()`) : il prend alors la classe util-disc-link. `$label` est du HTML.
	 */
	public static function getDiscLabel(string $label, string $icon): string {
		return '<span class="util-circle">'.\Asset::icon($icon).'</span><span>'.$label.'</span>';
	}

	/**
	 * Le dernier disque d'une fiche, « Plus d'actions », qui ouvre la liste de ses gestes rares puis, sous un trait, de
	 * ceux qui la défont. Il sert à une fiche qui peut avoir plusieurs gestes rares, même quand l'état de l'objet n'en
	 * laisse qu'un. Une fiche qui n'en a jamais qu'un, suppression comprise, le pose en `getDiscLink()` direct. L'écran
	 * choisit, la méthode ne compte pas ses entrées. `$items` et `$danger` arrivent rendus, en dropdown-item. Sans aucun
	 * geste, le disque n'est pas posé.
	 *
	 * ⚠️ La liste suit le disque sans enveloppe, comme dans `getButtonMenu()`.
	 */
	public static function getDiscMore(string $items, string $danger = ''): string {

		if($items === '' and $danger === '') {
			return '';
		}

		$h = self::getDiscLink(s("Plus d'actions"), 'three-dots-vertical', ['data-dropdown' => 'bottom-start']);

		$h .= '<div class="dropdown-list">';
			$h .= $items;
			if($items !== '' and $danger !== '') {
				$h .= '<div class="dropdown-divider"></div>';
			}
			$h .= $danger;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le cadenas qui bascule une valeur entre celle reprise de sa source (`$locked`) et une valeur
	 * propre (util-padlock). Le survol montre l'icône de l'état où le clic mène.
	 * `$attributes` porte le geste, `data-ajax`, ses `post-*` et `data-confirm`, sans `class` : le
	 * cadenas n'a qu'une forme.
	 */
	public static function getPadlock(bool $locked, array $attributes): string {

		return '<a '.attrs($attributes + ['class' => 'util-padlock '.($locked ? 'is-locked' : 'is-unlocked')]).'>'.\Asset::icon('lock').\Asset::icon('unlock').'</a>';

	}

	/**
	 * Un champ de formulaire et son cadenas à droite, sur la ligne du champ (util-padlock-line).
	 * Posé à la suite du champ, le cadenas passerait sous ce que le champ range sous lui, loin de
	 * la valeur qu'il commande.
	 */
	public static function getPadlockLine(string $field, string $padlock): string {

		return '<div class="util-padlock-line"><div>'.$field.'</div><div class="util-padlock-line-aside">'.$padlock.'</div></div>';

	}

	/**
	 * Une valeur de cellule et son cadenas dans une colonne à lui (util-padlock-cell), au même endroit
	 * quelle que soit la hauteur de la valeur. `$padlock` peut être vide : la colonne garde alors sa
	 * largeur, et les cadenas des lignes voisines restent alignés.
	 *
	 * La colonne vit dans la cellule et non dans le tableau : une colonne de plus décalerait ce que
	 * l'appelant compte en cellules, comme l'indentation des sous-lignes.
	 */
	public static function getPadlockCell(string $value, string $padlock): string {

		return '<div class="util-padlock-cell"><div>'.$value.'</div><div class="util-padlock-cell-aside">'.$padlock.'</div></div>';

	}

	/**
	 * La roue d'une ligne ou d'un écran, et le menu qu'elle ouvre. `$items` arrive rendu, en
	 * dropdown-item et dropdown-divider ; `$title`, du HTML comme `$items`, ouvre le menu quand il
	 * n'est pas vide. `$class` s'ajoute au bouton, pour une roue réduite en btn-sm.
	 *
	 * `$listClass` s'ajoute à la liste, `$placement` dit où elle s'ouvre (`bottom-start` la cale sur le
	 * bord gauche de la roue), et `$attributes` se pose sur le bouton, comme le `data-*` par lequel un
	 * script retrouve la roue qu'il ouvre, sa clé `class` s'ajoutant à celles du bouton. `$onDark` pose la
	 * roue en `btn-transparent-light` sur un fond sombre, où la couleur primaire se perdrait.
	 */
	public static function getGear(string $items, string $title = '', string $class = '', string $listClass = '', string $placement = 'bottom-end', array $attributes = [], bool $onDark = FALSE): string {

		$buttonClass = 'btn '.($onDark ? 'btn-transparent-light' : 'btn-color-primary').' dropdown-toggle'.($class === '' ? '' : ' '.$class).(isset($attributes['class']) ? ' '.$attributes['class'] : '');
		unset($attributes['class']);

		$button = '<button type="button" '.($attributes === [] ? '' : attrs($attributes).' ').attr('data-dropdown', $placement).' class="'.$buttonClass.'">'.\Asset::icon('gear-fill').'</button>';

		return self::getButtonMenu($button, $items, $title, $listClass);

	}

	/**
	 * La place d'une roue absente, sans liste à ouvrir : une ligne sans geste, parmi des lignes qui en ont,
	 * reste aussi haute que ses voisines.
	 */
	public static function getGearPlaceholder(): string {
		return '<span class="btn btn-color-primary dropdown-toggle not-visible">'.\Asset::icon('gear-fill').'</span>';
	}

	/**
	 * Les actions complémentaires de la tête d'un écran, celles qui ne méritent pas un bouton à elles
	 * (importer, exporter, ouvrir une page voisine), derrière les trois points verticaux (décidé le
	 * 2026-12-01) : `getPageHeader()` le reçoit par `settings`. Le réglage de l'écran y entre aussi,
	 * sous un `dropdown-divider` : une tête n'a qu'un menu. La roue est l'ancienne forme de ce menu,
	 * qui reste dans les têtes jusqu'à leur reprise ; la roue d'une ligne reste celle de `getGear()`.
	 *
	 * Le bouton porte le contour de l'univers, `btn-outline-secondary`, celui de la loupe sans sa teinte : il
	 * est un outil de la tête comme elle, et non le réglage blanc d'une ligne (décidé le 2026-12-02). Il n'a pas
	 * la flèche de la roue, le `:after` de `dropdown-toggle` : les trois points disent déjà qu'ils ouvrent un menu,
	 * que `Lime.Dropdown` ouvre sur `data-dropdown`. Sans flèche, le bouton est une icône seule, d'où `btn-only-icon`.
	 */
	public static function getMoreActions(string $items, string $title = ''): string {
		return self::getButtonMenu('<button type="button" data-dropdown="bottom-end" class="btn btn-only-icon btn-outline-secondary">'.\Asset::icon('three-dots-vertical').'</button>', $items, $title);
	}

	/**
	 * Le bouton de `getGear()` ou de `getMoreActions()`, rendu, suivi du menu qu'il ouvre. Chacun écrit
	 * son bouton en entier, pour que sa classe se lise d'un bloc : la roue porte `dropdown-toggle` et sa
	 * flèche, les trois points `btn-only-icon`.
	 *
	 * ⚠️ La liste suit le bouton sans enveloppe : `Lime.Dropdown.getListFromButton()` la cherche en
	 * `nextElementSibling`.
	 *
	 * Les deux boutons sont des `button` et non des `a` : un lien sans `href` n'entre pas dans l'ordre de
	 * tabulation, et Entrée ou Espace ne s'y changent pas en clic, seul geste que `Lime.Dropdown` écoute. Leur
	 * `type="button"` les garde de soumettre le formulaire qui les contiendrait, sans dépendre du
	 * `preventDefault()` que `Lime.Dropdown` pose sur ce clic.
	 */
	private static function getButtonMenu(string $button, string $items, string $title, string $listClass = ''): string {

		$h = $button;
		$h .= '<div class="dropdown-list'.($listClass === '' ? '' : ' '.$listClass).'">';
			if($title !== '') {
				$h .= '<div class="dropdown-title">'.$title.'</div>';
			}
			$h .= $items;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le plateau qu'un glissé vers la gauche découvre sous une carte de `util-list-cards`, au téléphone : la cellule
	 * de rang qui porte `$buttons`, des gestes rendus par `getListSwipeAction()`, et le geste de `MainListSwipe`
	 * (`listSwipe.js`). Il est, sous 768 px, la place des gestes que la roue du rang porte au bureau (skill ui,
	 * règle 6) : le rang qui le reçoit cache sa roue en `hide-sm-down`, et ne garde qu'une place par largeur. Dans
	 * une table `util-table-stack-md-down`, il le reste tant que la liste est en cartes, et la roue y part en
	 * `util-table-stack-table-only` : la feuille du socle cache la cellule au bureau, à la largeur qui décide pour la
	 * liste. Sans bouton, la cellule n'est pas rendue et le rang ne glisse pas. `$tag` vaut `div` pour un rang en
	 * `div` d'une `util-table`, où une cellule `td` hors d'un tableau serait retirée par le navigateur.
	 */
	public static function getListSwipe(string $buttons, string $tag = 'td'): string {

		if($buttons === '') {
			return '';
		}

		if(in_array($tag, ['td', 'div']) === FALSE) {
			throw new \Exception('Unknown tag '.$tag);
		}

		\Asset::js('main', 'listSwipe.js');

		// Le second rendu des gestes de la roue : un menu qui s'ouvre au-dessus de la page ne devient pas, par le
		// CSS, une rangée de boutons découverte sous la carte.
		return '<'.$tag.' class="util-list-swipe">'.$buttons.'</'.$tag.'>';

	}

	/**
	 * L'attribut qui donne l'appui long aux rangs d'une liste à cases, au téléphone, et le geste de `MainListPress`
	 * (`listPress.js`) : il se pose sur l'élément dont les enfants sont les rangs, le `div` d'une util-table ou le
	 * `tbody` d'une table, et la case d'un rang est son `batch[]`. Tenu 500 ms, l'appui coche la case du rang, puis
	 * tant qu'une case du groupe de la barre (`data-batch`) est cochée, un toucher sur un rang bascule la sienne au
	 * lieu de l'ouvrir ; une table groupée en plusieurs `tbody` pose l'attribut sur chacun. Un rang sans case active
	 * refuse l'appui, et le mode ouvert le toucher, d'un tremblement. La feuille du socle retire aux rangs la sélection du texte et le menu du
	 * navigateur, qui prendraient l'appui, et dit le mode sans case : la carte cochée prend le fond d'un rang retenu,
	 * un rang sans case active s'atténue, et la case `batch-all` du titre d'un groupe ne se montre que le mode ouvert.
	 * Une liste sans titre de groupe met sa case de tête dans la barre, comme les justificatifs (`ProofUi::getBatch()`).
	 *
	 * `$mode` sert la liste qui a déjà son propre mode de sélection, comme le mode « Modifier » du Plan de culture :
	 * l'appui long émet `listpress` sur le rang, où la liste ouvre son mode, puis coche la case du rang. Dans cette
	 * liste, listPress ne prend aucun toucher et ne refuse aucun rang : les gestes du mode restent les siens.
	 */

	public static function getListPress(bool $mode = FALSE): string {

		\Asset::js('main', 'listPress.js');

		return $mode ? 'data-list-press="mode"' : 'data-list-press';

	}

	/**
	 * Un geste du plateau de `getListSwipe()` : un aplat de la hauteur de la carte, l'icône au-dessus du mot. La teinte
	 * dit le geste avant le mot : `primary` pour éteindre (désactiver, mettre hors ligne), `success` pour allumer
	 * (activer, mettre en ligne), `secondary` pour modifier, `danger` pour supprimer, geste que l'appelant fait
	 * confirmer par `data-confirm`. `$attributes` porte le lien et ce que le geste envoie (`href`, `data-ajax`, `post-*`,
	 * `data-confirm`, `id`).
	 */
	public static function getListSwipeAction(string $icon, string $label, string $tone, string $attributes): string {

		if(in_array($tone, ['primary', 'success', 'secondary', 'danger']) === FALSE) {
			throw new \Exception('Unknown tone '.$tone);
		}

		return '<a class="util-list-swipe-action bg-'.$tone.'" '.$attributes.'>'.\Asset::icon($icon).'<span>'.$label.'</span></a>';

	}

	/**
	 * Un onglet d'une rangée `tabs`, qui ouvre le `tab-panel` de même `data-tab`. `$label` est du
	 * HTML, une icône en tab-item-icon peut le précéder.
	 *
	 * `$id` nomme l'onglet pour la réponse qui récrit son libellé, comme le compte qu'il porte, et
	 * `$onSelect` est le geste qui suit son choix, après `Lime.Tab.select()`.
	 */
	public static function getTabItem(string $tab, string $label, bool $selected = FALSE, string $class = '', ?string $id = NULL, string $onSelect = ''): string {
		return '<a class="tab-item'.($selected ? ' selected' : '').($class === '' ? '' : ' '.$class).'"'.($id === NULL ? '' : ' '.attr('id', $id)).' '.attr('data-tab', $tab).' onclick="Lime.Tab.select(this)'.($onSelect === '' ? '' : '; '.encode($onSelect)).'">'.$label.'</a>';
	}

	/**
	 * Un jeton util-chip qui ouvre la liste de ses valeurs. `$options` porte une ligne par valeur,
	 * `[adresse, libellé, choisie]`, le libellé déjà encodé ; `$title` coiffe la liste, `$state` ajoute
	 * au jeton une forme, is-solid, is-inverted ou is-inline. `is-active` dit qu'une valeur est choisie.
	 *
	 * Une valeur qui s'enregistre au lieu de filtrer porte un quatrième élément, ce qu'elle poste : elle
	 * part alors en ajax vers son adresse, une écriture ne passant jamais par un lien.
	 *
	 * `$clear` est l'adresse de la liste sans ce filtre : un jeton actif la porte en pied de liste,
	 * sous « Retirer le filtre », et la valeur qui mène à la même adresse (« Tout », « Tous ») quitte
	 * alors la liste, où le même geste figurerait deux fois. Un jeton qui n'a pas d'état sans valeur
	 * (une saison, une période, un tri, la cible d'une comparaison) ne la passe pas, ni un jeton dont
	 * les valeurs s'enregistrent : ce qu'il enregistre est un réglage, qui garde toujours une valeur.
	 * Un jeton à deux valeurs dont l'autre est l'état sans filtre (les jetons bio des outils) ne la
	 * passe pas non plus : le retrait y remplacerait cette valeur sous un libellé moins clair.
	 *
	 * `$more` porte des gestes qui ne sont pas des valeurs, posés sous un filet en pied de liste : les autres réglages
	 * d'un jeton qui en enregistre un, comme le délai des Rotations, ou les saisons qu'on ajoute. Chacun s'écrit
	 * `[adresse, libellé, attributs]`, les attributs facultatifs. Un geste sans adresse (`NULL`) agit par ses
	 * attributs, `data-ajax` et `post-*`, et la clé `class` s'ajoute à `dropdown-item`. Un geste que l'utilisateur ne
	 * peut pas jouer n'a pas d'entrée : un menu ne montre pas de geste éteint (`#convention-geste-impossible`).
	 *
	 * `$before` reçoit un contenu déjà rendu, posé sous le titre avant les valeurs : le champ qui cherche ce que la
	 * liste ne propose pas reste ainsi en vue à l'ouverture quand la liste est longue et défile.
	 *
	 * Une ligne `NULL` de `$options` pose un filet, qui sépare deux natures de valeurs, comme les portées closes
	 * des ouvertes. Une valeur prend en cinquième élément les attributs de son item : sa clé `class` s'ajoute à
	 * `dropdown-item`, et une valeur sans adresse (`NULL`) choisit par le `onclick` qu'elle y porte, dans la page,
	 * sans recharger.
	 *
	 * `$placement` dit où s'ouvre la liste, et `$attributes` se pose sur le jeton, sa clé `class` s'ajoutant à
	 * `util-chip` : l'`id` par lequel le client récrit le libellé, une classe de l'écran.
	 *
	 * ⚠️ La liste suit le jeton sans enveloppe : `Lime.Dropdown.getListFromButton()` la cherche en
	 * `nextElementSibling`.
	 */
	public static function getChipDropdown(string $label, array $options, bool $active = FALSE, string $title = '', string $state = '', string $clear = '', array $more = [], string $placement = 'bottom-start', array $attributes = [], string $before = ''): string {

		$h = '';

		if($title !== '') {
			$h .= '<div class="dropdown-title">'.$title.'</div>';
		}

		$h .= $before;

		$withClear = ($active and $clear !== '');

		foreach($options as $option) {

			if($option === NULL) {
				$h .= '<div class="dropdown-divider"></div>';
				continue;
			}

			[$url, $optionLabel, $selected] = $option;
			$post = $option[3] ?? NULL;
			$optionAttributes = $option[4] ?? [];

			if($withClear and $url === $clear) {
				continue;
			}

			if($url === NULL) {
				$target = '';
			} else if($post !== NULL) {
				$target = attr('data-ajax', $url).' '.attr('data-ajax-body', json_encode($post)).' ';
			} else {
				$target = attr('href', $url).' ';
			}

			$optionClass = 'dropdown-item'.($selected ? ' selected' : '').(isset($optionAttributes['class']) ? ' '.$optionAttributes['class'] : '');
			unset($optionAttributes['class']);

			$h .= '<a '.$target.'class="'.$optionClass.'"'.($optionAttributes === [] ? '' : ' '.attrs($optionAttributes)).'>'.$optionLabel.'</a>';

		}

		if($withClear) {
			$h .= '<div class="dropdown-divider"></div>';
			$h .= '<a '.attr('href', $clear).' class="dropdown-item">'.s("Retirer le filtre").'</a>';
		}

		if($more !== []) {

			$h .= '<div class="dropdown-divider"></div>';

			foreach($more as $moreItem) {

				[$url, $moreLabel] = $moreItem;
				$moreAttributes = $moreItem[2] ?? [];

				$moreClass = 'dropdown-item'.(isset($moreAttributes['class']) ? ' '.$moreAttributes['class'] : '');
				unset($moreAttributes['class']);

				$h .= '<a '.($url === NULL ? '' : attr('href', $url).' ').'class="'.$moreClass.'"'.($moreAttributes === [] ? '' : ' '.attrs($moreAttributes)).'>'.$moreLabel.'</a>';

			}

		}

		if($state !== '') {
			$attributes['class'] = $state.(isset($attributes['class']) ? ' '.$attributes['class'] : '');
		}

		return self::getChipPanel($label, $h, $active, $placement, $attributes);

	}

	/**
	 * Un jeton util-chip qui ouvre un petit panneau de réglages plutôt qu'une liste de valeurs : un calendrier, des
	 * choix d'affichage. `$content` arrive rendu par l'appelant, qui tient ce que le panneau propose ;
	 * `getChipDropdown()` y passe pour une liste de valeurs.
	 *
	 * `is-active` dit qu'un réglage est choisi. La clé `class` de `$attributes` s'ajoute à `util-chip`, celle de
	 * `$listAttributes` à `dropdown-list` : la classe par laquelle le script de l'écran reconnaît son panneau, ou
	 * `dropdown-list-unstyled` pour un panneau sans les marges d'une liste.
	 *
	 * ⚠️ La liste suit le jeton sans enveloppe : `Lime.Dropdown.getListFromButton()` la cherche en
	 * `nextElementSibling`.
	 */
	public static function getChipPanel(string $label, string $content, bool $active = FALSE, string $placement = 'bottom-start', array $attributes = [], array $listAttributes = []): string {

		$chipClass = 'util-chip'.($active ? ' is-active' : '').(isset($attributes['class']) ? ' '.$attributes['class'] : '');
		unset($attributes['class']);

		$listClass = 'dropdown-list'.(isset($listAttributes['class']) ? ' '.$listAttributes['class'] : '');
		unset($listAttributes['class']);

		$h = '<a class="'.$chipClass.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).' '.attr('data-dropdown', $placement).'>'.$label.'</a>';
		$h .= '<div class="'.$listClass.'"'.($listAttributes === [] ? '' : ' '.attrs($listAttributes)).'>'.$content.'</div>';

		return $h;

	}

	/**
	 * Une rangée de jetons util-chips, qui passe à la ligne : la barre des filtres, l'omnibox en tête puis un jeton
	 * par critère, ou une rangée de jetons is-link qui filtrent ou mènent à un écran. `$chips` arrive rendu et entre
	 * sans enveloppe : les jetons de getChip(), de getChipDropdown() ou de getChipPanel(), l'omnibox, un libellé ou un
	 * lien qui retire le filtre. `$layout` nomme le modificateur de la rangée : 'lg' agrandit ses jetons is-link,
	 * 'scroll' la garde sur une ligne qui défile sous 992 px, avec le fondu qui dit qu'il y a une suite ; toute autre
	 * valeur lève. `$class` porte la marge ou une classe du package.
	 */
	public static function getChips(string $chips, string $layout = '', string $class = ''): string {

		$classes = match($layout) {
			'' => 'util-chips',
			'lg' => 'util-chips util-chips-lg',
			'scroll' => 'util-chips util-chips-scroll-md-down util-scroll-fade-md-down',
		};

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<div class="'.$classes.'">'.$chips.'</div>';

	}

	/**
	 * Un jeton util-chip qui ne déplie rien : il mène à un écran, filtre d'un clic ou dit une valeur. Le jeton qui
	 * déplie une liste est getChipDropdown(), celui qui ouvre un panneau getChipPanel(). `$tag` n'a pas de défaut,
	 * puisque la balise porte le comportement : 'a' pour un lien ou un filtre, son href ou ses data- dans
	 * `$attributes`, 'button' pour un geste du formulaire ou du script, 'span' pour un jeton qu'on lit ; toute autre
	 * valeur lève. `$label` arrive rendu et entre sans enveloppe : l'icône, le libellé, son compteur. `$active` pose
	 * is-active, le jeton choisi. `$states` liste les autres états sans leur préfixe is- : 'link' sans chevron, 'off'
	 * éteint, 'shrink' qui ne dépasse pas sa rangée, 'solid' plein, 'inverted' sur un fond sombre, 'inline' dans une
	 * phrase ; la fonction les pose toujours dans cet ordre, is-active après is-off, et une autre valeur ou un doublon
	 * lèvent. `$class` porte un état de l'écran comme hide-sm-down, ou une classe du package, `$attributes`
	 * l'identifiant et le comportement, jamais la classe.
	 */
	public static function getChip(string $tag, string $label, bool $active = FALSE, array $states = [], string $class = '', array $attributes = []): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a chip goes through $class');
		}

		$tag = match($tag) {
			'a', 'button', 'span' => $tag,
		};

		foreach($states as $state) {
			if(in_array($state, ['link', 'off', 'shrink', 'solid', 'inverted', 'inline'], TRUE) === FALSE) {
				throw new \Exception('Unknown chip state');
			}
		}

		if(count(array_unique($states)) !== count($states)) {
			throw new \Exception('Duplicate chip state');
		}

		if($active) {
			$states[] = 'active';
		}

		$classes = 'util-chip';

		foreach(['link', 'off', 'active', 'shrink', 'solid', 'inverted', 'inline'] as $state) {
			if(in_array($state, $states, TRUE)) {
				$classes .= ' is-'.$state;
			}
		}

		if($class !== '') {
			$classes .= ' '.$class;
		}

		return '<'.$tag.' class="'.$classes.'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$label.'</'.$tag.'>';

	}

	/**
	 * Une liste cochée, util-check-list : quelques points courts, chacun sous une coche, puis ce qui est exclu, chacun
	 * sous la croix de util-check-list-no. `$points` et `$excluded` listent des points rendus, qui entrent sans
	 * enveloppe : l'appelant encode ce qui vient d'une saisie. Les croix suivent toujours les coches, et une liste sans
	 * point ni croix ne rend rien. `$layout` à 'columns' fait couler une longue liste en colonnes d'au moins 20 rem
	 * (util-check-list-columns) ; toute autre valeur que '' lève. `$class` porte la marge ou une classe du package.
	 */
	public static function getCheckList(array $points, array $excluded = [], string $layout = '', string $class = ''): string {

		$classes = match($layout) {
			'' => 'util-check-list',
			'columns' => 'util-check-list util-check-list-columns',
		};

		if($points === [] and $excluded === []) {
			return '';
		}

		if($class !== '') {
			$classes .= ' '.$class;
		}

		$h = '<ul class="'.$classes.'">';

			foreach($points as $point) {
				$h .= '<li>'.$point.'</li>';
			}

			foreach($excluded as $point) {
				$h .= '<li class="util-check-list-no">'.$point.'</li>';
			}

		$h .= '</ul>';

		return $h;

	}

	/**
	 * La bande des filtres d'une page d'analyse (util-filters) : les filtres rendus par `getFilter()`, ceux qui
	 * changent l'échantillon avant ceux qui le découpent. `$class` s'ajoute après util-filters, pour une marge ou une
	 * marque de package, et `$attributes` passe par `attrs()`. `$tag` à 'form' fait de la bande le formulaire de ses
	 * filtres, qui porte alors dans `$attributes` ce que `FormUi::openAjax()` aurait posé : `method`, `action` et
	 * `data-ajax-form`.
	 */
	public static function getFilters(string $filters, string $class = '', array $attributes = [], string $tag = 'div'): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a filters band goes through $class');
		}

		if(in_array($tag, ['div', 'form'], TRUE) === FALSE) {
			throw new \Exception('A filters band is a div or a form');
		}

		return '<'.$tag.' class="util-filters'.($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$filters.'</'.$tag.'>';

	}

	/**
	 * Un filtre (util-filter) : son libellé, puis sa valeur rendue, un rail de `getFilterOptions()`, un jeton de
	 * `getChipDropdown()` dans son `<div>`, un `select`, un interrupteur ou une omnibox.
	 *
	 * Sans libellé, le filtre est sa valeur seule, qui porte elle-même sa marge : l'enveloppe ne servirait à rien.
	 * Seul `$grow` la garde, pour que le filtre prenne la place qui reste sur sa bande, comme une recherche à côté de
	 * rails. `$inline` pose le libellé sur la ligne de sa valeur, au-dessus quand la ligne ne les tient pas, comme le
	 * filtre d'un écran posé sous sa tête (`MastheadTemplate::getMainFilter()`).
	 *
	 * `$labelAttributes` fait du libellé un lien, qui porte les mêmes attributs que l'interrupteur qu'il nomme, pour
	 * que son nom bascule aussi le réglage. `$class` s'ajoute après util-filter, pour une marge ou une marque de
	 * package, et `$attributes` passe par `attrs()`.
	 */
	public static function getFilter(?string $label, string $value, bool $inline = FALSE, bool $grow = FALSE, string $class = '', array $attributes = [], array $labelAttributes = []): string {

		if(array_key_exists('class', $attributes) or array_key_exists('class', $labelAttributes)) {
			throw new \Exception('The class of a filter goes through $class');
		}

		if($label === NULL and $grow === FALSE) {

			if($inline or $class !== '' or $attributes !== [] or $labelAttributes !== []) {
				throw new \Exception('A filter without label is its value alone, which carries its own class');
			}

			return $value;

		}

		$h = '<div class="util-filter'.($inline ? ' util-filter-inline' : '').($grow ? ' util-filter-grow' : '').($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';

			if($label !== NULL) {

				if($labelAttributes === []) {
					$h .= '<div class="util-filter-label">'.$label.'</div>';
				} else {
					$h .= '<a '.attrs($labelAttributes).' class="util-filter-label">'.$label.'</a>';
				}

			}

			$h .= $value;

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le rail d'un filtre (util-filter-options) : ses options rendues par `getFilterOption()`, dans l'ordre. `$class`
	 * s'ajoute après util-filter-options, pour une marge, une largeur d'affichage ou une marque de package, et
	 * `$attributes` passe par `attrs()`.
	 *
	 * `$fold` replie le rail posé seul au-dessus de la liste qu'il filtre quand il ne tient pas sur sa ligne
	 * (util-filter-options-fold, que tient `Lime.FilterFold`) : la première option, l'option choisie et celles qui
	 * tiennent à leur suite restent, les autres passent dans une dernière option. `$fold` donne le libellé traduit de
	 * celle-ci, pour une option rangée puis pour plusieurs, où `{value}` prend leur nombre.
	 *
	 * @param array{0: string, 1: string}|null $fold [libellé pour une option rangée, libellé pour plusieurs]
	 */
	public static function getFilterOptions(string $options, string $class = '', array $attributes = [], ?array $fold = NULL): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a filter rail goes through $class');
		}

		if($fold !== NULL) {

			if(array_is_list($fold) === FALSE or count($fold) !== 2) {
				throw new \Exception('A folded filter rail takes the label of one folded option, then of several');
			}

			$class = 'util-filter-options-fold'.($class === '' ? '' : ' '.$class);
			$attributes = ['data-fold-singular' => $fold[0], 'data-fold-plural' => $fold[1]] + $attributes;

		}

		return '<div class="util-filter-options'.($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.$options.'</div>';

	}

	/**
	 * Une option du rail (util-filter-option), `is-selected` quand elle est retenue. `$label`, du HTML, se rend tel
	 * quel. `$attributes` passe par `attrs()` et porte ce qui mène quelque part : `href`, `data-ajax` et ses `post-*`,
	 * `onclick`, ou la marque que lit le script de l'écran ; aucun quand un script tient l'option.
	 *
	 * `$count` est le compteur, rendu dans util-counter après une espace, que `$countTone` à 'solid' remplit. À
	 * 'warning', le nombre compte ce qui est en retard et quitte le compteur pour un b util-text-state
	 * util-deck-accent-warning, en gras à l'encre d'alerte, qu'il garde quand l'option est retenue.
	 * `$class` s'ajoute après les classes de l'option, pour une largeur d'affichage ou une marque de package.
	 *
	 * `$disabled` rend une option qui ne mène encore nulle part, en `<span>` grisé, comme la leçon d'une formation qui
	 * n'est pas ouverte : elle ne prend ni `href`, ni `data-ajax`, ni `onclick`, et n'est jamais retenue.
	 */
	public static function getFilterOption(string $label, array $attributes = [], bool $selected = FALSE, ?string $count = NULL, string $countTone = '', string $class = '', bool $disabled = FALSE): string {

		if(array_key_exists('class', $attributes)) {
			throw new \Exception('The class of a filter option goes through $class');
		}

		if(
			$disabled and
			($selected or array_intersect_key($attributes, ['href' => TRUE, 'data-ajax' => TRUE, 'onclick' => TRUE]) !== [])
		) {
			throw new \Exception('A disabled filter option leads nowhere and is never selected');
		}

		$tag = $disabled ? 'span' : 'a';

		$h = '<'.$tag.' '.($attributes === [] ? '' : attrs($attributes).' ').'class="util-filter-option'.($selected ? ' is-selected' : '').($disabled ? ' color-muted' : '').($class === '' ? '' : ' '.$class).'">';

			$h .= $label;

			if($count !== NULL) {

				$h .= ' '.match($countTone) {
					'' => self::getCounter($count),
					'solid' => self::getCounter($count, 'solid'),
					'warning' => '<b class="util-text-state util-deck-accent-warning">'.$count.'</b>',
				};

			}

		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * La colonne de navigation d'un filtre (util-filter-options-column et util-filter-options-nav) : ses options
	 * rendues par `getFilterOption()`, rangées sous les intitulés de `getFilterNavTitle()`.
	 *
	 * `$layout` dit comment la colonne se tient. À 'menu' (util-filter-options-menu), elle reste une colonne à toutes
	 * les largeurs : le menu d'une page de lecture, que la page replie elle-même dans un panneau au téléphone, ou une
	 * navigation courte dont on compare les chiffres, qu'une rangée qui défile couperait. Aux autres, la colonne passe
	 * sous 992 px au-dessus du contenu : à 'veil', elle se pose au bureau sur un voile blanc flouté, pour la bande d'une
	 * leçon qui passe derrière elle, et devient une rangée qui défile, dont un fondu efface le bord du côté de sa suite
	 * (util-filter-options-veil, util-scroll-fade-md-down) ; à 'wrap', ses options passent à la ligne au lieu de
	 * défiler, et toutes se voient sans geste de côté (util-filter-options-wrap-md-down). `$class` s'ajoute après les
	 * classes de la colonne, pour une marge ou une marque de package, et `$attributes` passe par `attrs()`.
	 */
	public static function getFilterNav(string $options, string $layout, string $class = '', array $attributes = []): string {

		$layoutClass = match($layout) {
			'menu' => 'util-filter-options-menu',
			'veil' => 'util-filter-options-veil util-scroll-fade-md-down',
			'wrap' => 'util-filter-options-wrap-md-down',
		};

		return self::getFilterOptions($options, 'util-filter-options-column util-filter-options-nav '.$layoutClass.($class === '' ? '' : ' '.$class), $attributes);

	}

	/**
	 * L'intitulé d'un groupe d'options dans une colonne de navigation (util-filter-options-title), à la forme d'un
	 * util-filter-label. `$label`, du HTML, se rend tel quel. Le menu d'une formation a trois niveaux : la section garde
	 * l'intitulé, `$kind` à 'subject' nomme le sujet de la page au corps et à l'encre des entrées, et à 'group' un
	 * groupe qu'on ne vient pas chercher, grisé. `$class` s'ajoute après les classes de l'intitulé, pour une marque de
	 * package.
	 */
	public static function getFilterNavTitle(string $label, string $kind = '', string $class = ''): string {

		$kindClass = match($kind) {
			'' => '',
			'subject' => ' util-filter-options-title-subject',
			'group' => ' util-filter-options-title-group',
		};

		return '<div class="util-filter-options-title'.$kindClass.($class === '' ? '' : ' '.$class).'">'.$label.'</div>';

	}

	/**
	 * L'en-tête d'un écran, posé dans sa bande (`util-page-band`) : le retour, le titre et sa
	 * marque d'état, ce qui situe l'écran, les gestes, et le logo de l'objet regardé quand il en a un.
	 * C'est ce composant qu'on prend pour un écran neuf, et non `util-action-fold`, qui fait la même
	 * chose mais ne vaut que sous un gabarit déclarant `--h1-size` et ne sait pas porter de logo.
	 *
	 * Tout arrive rendu : `$title` reçoit le contenu du titre et jamais sa balise, le poseur émettant
	 * le `<h1>` lui-même, et jamais une flèche de retour, qui passe par `$back`. Un appelant qui a un
	 * logo le rend comme il l'entend (`\structure\StructureUi::getLogo()`,
	 * `\shop\ShopLogoUi::getCamera()`), y compris sa taille, que le socle ne fixe pas.
	 *
	 * `$back` est l'adresse où mène le disque de retour, qui ne porte pas de `title`, qu'un écran
	 * tactile n'affiche pas : la flèche se comprend seule. `NULL` rend un retour par l'historique, pour
	 * les écrans qui n'ont pas d'adresse parente unique, et la chaîne vide n'en rend aucun.
	 *
	 * Les gestes s'écrivent dans trois arguments, que la méthode range toujours dans le même ordre :
	 * `$tools` (les outils, en `btn-outline-secondary`), `$create` (le geste principal de l'écran, en
	 * `btn-secondary`, le plus souvent une création, import compris, sinon le geste qui fait avancer
	 * l'écran, comme publier, signer ou terminer ; un écran n'en a qu'un ; sous 768 px, dans la tête
	 * d'une structure, il passe en contour, libellé gardé), `$settings` (la roue crantée de `getGear()`, ou
	 * les trois points de `getMoreActions()`, qui la remplacent). La pastille d'aide
	 * (`\learning\HelpUi::getButton()`) ferme toujours la rangée, après la roue ou les trois points (décidé le
	 * 2026-11-28), quel que soit l'argument où l'appelant l'a posée : la méthode l'en retire et la pose
	 * en dernier (`extractHelp()`). Pour cacher l'aide de la tête à une largeur, on l'enveloppe d'un
	 * `<span>` ou d'un `<div>` à la seule classe `hide-*`, et elle garde cette enveloppe dans la tête.
	 * Aucun outil ne porte de `title`, qu'un écran tactile n'affiche pas :
	 * un outil garde l'icône seule quand elle se comprend sans texte (loupe, chevrons, calendrier, ⓧ),
	 * prend un libellé en `hide-xs-down` quand l'icône reste lisible seule sous 576 px (PDF,
	 * téléverser, sélectionner), et un libellé visible à toutes les largeurs dès que l'icône est
	 * ambiguë, la pastille d'aide exceptée.
	 *
	 * `$pages` est le menu des pages voisines, rendu par `getPages()`. Il suit le titre, compteur
	 * compris, et précède `$state`, sans entrer dans le `<h1>`. Le titre et lui partagent une rangée
	 * qui ne passe pas à la ligne : c'est le titre qui s'enroule à côté du disque, et le disque ne
	 * tombe jamais seul sous un nom long.
	 *
	 * `$season` est la saison de l'écran, en jeton rendu par `getSeason()`, que
	 * `\structure\StructureUi::getSeason()` garnit sur les écrans de la production, ou en texte quand il
	 * n'y a qu'une saison. Elle se choisit dans la rangée du titre, après `$pages`, dont le disque reste
	 * contre le titre qu'il remplace : `$context` dit où l'on est, la saison est un réglage de ce qu'on regarde.
	 *
	 * Deux décisions vivent ici plutôt que chez les appelants. La colonne du logo n'existe que si un
	 * logo est passé : créée à vide, elle laisserait sa gouttière et décalerait le titre. Et le logo,
	 * le contexte et les gestes n'ouvrent leur boîte que s'ils ont du contenu, pour la même raison,
	 * mesurée à une quarantaine de pixels de bande blanche sur la fiche contrat de l'AMAP. `$state`
	 * n'a pas de boîte à lui, il se concatène dans celle du titre, donc rien ne paraît quand il est
	 * vide sans qu'aucune garde ait à l'écarter.
	 *
	 * `$state` porte la marque d'état de l'objet regardé, ou la vue ouverte d'une rubrique quand une
	 * pastille la nomme (les ventes Professionnels et Particuliers). Il se pose à côté du titre,
	 * jamais dedans : une pastille est insécable (`.badge` porte `white-space: nowrap`), donc
	 * placée dans `$title` elle devient un mot de plus que la piste du titre ne peut pas couper.
	 *
	 * `$search` reçoit la recherche de l'écran, une omnibox rendue (`\main\OmniboxUi::get()`), qui se
	 * pose entre le titre et les gestes et passe sous le titre en dessous de 768 px. C'est l'appelant
	 * qui décide si l'écran a de quoi chercher : la chaîne vide n'ouvre aucune boîte, et l'en-tête reste
	 * alors celui d'un écran sans recherche, la grille qui fait la place au champ ne s'appliquant qu'en
	 * sa présence.
	 *
	 * `$searchAside` est ce que le téléphone pose à droite du champ, sur sa rangée, à la place du décompte
	 * de la recherche : une action de la liste, ou ce qui la date. Il ne paraît que sous 768 px, et avec une
	 * recherche ; au bureau, l'appelant le porte ailleurs, dans les gestes ou leur menu.
	 *
	 * `$backLabel` nomme l'écran où mène le retour. Il ne paraît que dans la tête d'un écran de groupe
	 * (`getMasthead()`) ou la bande d'un réseau ou d'une AMAP (`getPageMasthead()`), où le retour
	 * porte le surtitre « Formations » sur une rangée au-dessus du titre, à côté de son disque, ou en
	 * flèche nue sous `util-masthead-back-plain`, que pose le gabarit d'un collectif ; partout ailleurs,
	 * le disque reste seul.
	 *
	 * `$back` sans titre pose le disque seul dans la rangée, à la place du titre, pour une tête dont le
	 * nom vient d'ailleurs, comme le bandeau d'une fiche de ferme.
	 *
	 * Le disque du retour ouvre la tête, logo compris : avec un `$logo`, il se pose devant lui, dans sa
	 * colonne, et non entre l'image et le titre (décidé le 2026-11-05). Un retour nommé reste dans le
	 * titre, où il porte le surtitre d'une tête de groupe : avec un `$logo`, `$backLabel` ne se passe
	 * donc que sous un gabarit de groupe, ailleurs le surtitre ne paraît pas et le disque reviendrait
	 * après le logo.
	 *
	 * `$level` est le rang du titre. Le `h1` de l'écran est le sien, sauf sous un gabarit qui porte
	 * déjà sa propre tête, celle d'un groupe ou d'une AMAP : la tête de l'écran descend alors dans le
	 * contenu, et son titre passe en `h2`.
	 *
	 * `$display` grossit le titre en titre d'affiche, gras et serré comme la date de l'accueil, pour un écran dont
	 * la tête porte le titre d'une affiche posée dessous (`getStartPoster(bare: TRUE)`).
	 *
	 * `$kicker` est la rangée posée au-dessus du titre, une marque et ce qu'elle situe : la nature de
	 * l'objet en pastille, puis qui le porte ou d'où il vient. La pastille vient en premier et le texte
	 * dans un élément à lui (un `<span>`), qui passe à la ligne sous elle quand il ne tient pas. Elle va
	 * dans `$kicker`, jamais dans `$title`, pour la même raison que `$state`. Elle forme sa propre
	 * rangée au-dessus de la tête, à partir du bord du titre, et rien dans la tête ne bouge. Dans la
	 * tête d'une structure ou d'un groupe, elle passe entre le retour et le titre quand le retour forme
	 * sa propre rangée (retour nommé, flèche d'un collectif), et au-dessus de la vignette et des gestes
	 * sinon. Sous la flèche d'un collectif, au-dessus de 767 px, elle tient une ligne et coupe son
	 * texte : les gestes y descendent de la flèche au titre d'une hauteur fixe. À côté d'un `$logo` ou
	 * d'une vignette, dont la feuille ne connaît pas toujours la largeur, elle part du bord de la tête,
	 * au-dessus d'eux, et non du bord du titre. La flèche d'un collectif qui porte un `$logo` se pose dans
	 * la colonne du logo, sur le rang du titre, et ne forme plus de rangée : la ligne passe alors au-dessus
	 * de la tête.
	 */
	public static function getPageHeader(
		string $title,
		string $context = '',
		string $logo = '',
		string $state = '',
		?string $back = '',
		string $tools = '',
		string $create = '',
		string $pages = '',
		string $settings = '',
		string $season = '',
		string $search = '',
		string $backLabel = '',
		int $level = 1,
		bool $display = FALSE,
		string $kicker = '',
		string $searchAside = ''
	): string {

		[$tools, $create, $settings, $help] = self::extractHelp($tools, $create, $settings);

		$gestures = $tools.$create.$settings.$help;

		$h = '<div class="util-page-band">';

			// La ligne forme sa propre rangée, au-dessus de la tête, pour que rien de la tête n'ait à
			// connaître sa hauteur. Le commentaire la borne pour `getMasthead()` et `getPageMasthead()`,
			// têtes de structure, de groupe, de réseau ou d'AMAP, qui la déplacent (`getMastheadKicker()`).
			if($kicker !== '') {
				$h .= '<!--util-page-header-kicker--><div class="util-page-header-kicker">'.$kicker.'</div><!--/util-page-header-kicker-->';
			}

			$h .= '<div class="util-page-header'.($logo === '' ? '' : ' util-page-header-identity').($display ? ' util-page-header-display' : '').'">';

				$backFirst = ($logo !== '' and $back !== '' and $backLabel === '');

				// La grille de la tête n'a pas d'aire pour le retour (`.util-page-header-identity`,
				// component.css) : il se pose dans la colonne du logo et sur le rang du titre, devant la
				// case du logo, qui lui réserve sa place et y centre le logo.
				if($logo !== '') {
					$h .= ($backFirst ? self::getPageBack($back) : '').'<div class="util-page-header-logo'.($backFirst ? ' flex-align-center' : '').'">'.$logo.'</div>';
				}

				$backAlone = ($backFirst === FALSE and $back !== '' and $title === '');

				$h .= '<div class="util-page-header-main'.(($backFirst === FALSE and $back !== '') ? ' util-page-header-main-back' : '').($backAlone ? ' util-page-header-main-back-only' : '').'">';

					if($backFirst === FALSE) {
						$h .= self::getPageBack($back, $backLabel);
					}

					$heading = self::getHeading($title, $level);

					if($season !== '' or $pages !== '') {

						$heading = '<div class="util-page-header-title'.(($pages !== '' and $season !== '') ? ' util-page-header-title-season' : '').'">'.$heading;

							if($pages !== '') {
								$heading .= '<div class="util-page-header-pages">'.$pages.'</div>';
							}

							if($season !== '') {
								$heading .= '<div class="util-page-header-season">'.$season.'</div>';
							}

						$heading .= '</div>';

					}

					$h .= $heading;
					$h .= $state;

				$h .= '</div>';

				if($context !== '') {
					$h .= '<div class="util-page-header-context">'.$context.'</div>';
				}

				if($search !== '') {
					$h .= '<div class="util-page-header-search">'.$search.'</div>';

					if($searchAside !== '') {
						$h .= '<div class="util-page-header-search-aside">'.$searchAside.'</div>';
					}

				}

				if($gestures !== '') {

					$h .= '<div class="util-page-header-aside">';

						// Chaque emplacement est borné par un commentaire, que la tête d'un groupe et la
						// bande d'un réseau ou d'une AMAP lisent pour regrouper les gestes
						// (`getMastheadGestures()`). Un commentaire et
						// non une boîte : les règles de la tête comptent les gestes parmi les enfants
						// de la boîte des gestes (`component.css`, sous 768 px), et une boîte par
						// emplacement fausserait ce compte sur tous les écrans.
						foreach(['tools' => $tools, 'create' => $create, 'settings' => $settings, 'help' => $help] as $slot => $content) {
							$h .= '<!--util-page-header-'.$slot.'-->'.$content.'<!--/util-page-header-'.$slot.'-->';
						}

					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La bande qui ouvre une page publique, hors d'une structure : les tutoriels, une FAQ, et le tableau
	 * de bord d'une AMAP pendant une saison, dont la bande porte la saison et ses chiffres. Un écran de
	 * structure ou de groupe s'ouvre par sa tête (`getMasthead()`), autour de `getPageHeader()`, et les
	 * autres écrans d'un réseau ou d'une AMAP par la bande de celle-ci ramenée à la hauteur d'une tête
	 * (`getPageMasthead()`).
	 *
	 * La bande prend la largeur de l'écran et pose son contenu dans un `container`, sur deux colonnes.
	 * À gauche, le retour, la tuile d'icône et le surtitre sur une rangée, puis le titre, le chapô et
	 * la recherche. À droite, calé en bas, `$aside`, en général les chiffres de la page dans une
	 * `util-figures-line util-figures-line-card`. Sous 768 px, la droite passe sous la gauche.
	 *
	 * `$back` suit la convention de `getPageHeader()` : la chaîne vide n'en pose aucun, NULL revient
	 * dans l'historique. `$search` reçoit une omnibox rendue, avec `util-omnibox-hero`, et `$actions`
	 * les boutons rendus de la page, sous le chapô. Chaque boîte ne s'ouvre que si elle a du contenu,
	 * pour que la bande d'une page sans chiffre ni recherche ne garde pas leur place.
	 */
	public static function getPageHero(string $title, string $label = '', string $icon = '', ?string $back = '', string $lead = '', string $search = '', string $aside = '', string $actions = ''): string {

		$h = '<div class="util-page-hero">';
			$h .= '<div class="container util-page-hero-inner">';

				$h .= '<div>';

					if($back !== '' or $icon !== '' or $label !== '') {

						$h .= '<div class="util-page-hero-top">';

							$h .= self::getPageBack($back);

							if($icon !== '') {
								$h .= '<span class="util-icon util-icon-raised">'.\Asset::icon($icon).'</span>';
							}

							if($label !== '') {
								$h .= '<span class="util-label">'.$label.'</span>';
							}

						$h .= '</div>';

					}

					$h .= self::getHeading($title);

					if($lead !== '') {
						$h .= '<p class="util-page-hero-lead">'.$lead.'</p>';
					}

					$h .= $search;
					$h .= $actions;

				$h .= '</div>';

				if($aside !== '') {
					$h .= '<div>'.$aside.'</div>';
				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre d'une page d'impasse (403, 404, page absente de la démo), centré par la page et sans
	 * bande : aucune tête n'y a de place, la page n'a ni contexte, ni retour, ni geste à ranger. Il passe
	 * par ici pour que le rang du titre reste posé par le socle, comme celui de `getPageHeader()` et de
	 * `getPageHero()`, et que ces pages ne l'écrivent pas chacune.
	 */
	public static function getErrorTitle(string $title): string {

		return self::getHeading($title);

	}

	/**
	 * Le disque de retour d'une tête : celle d'un écran, celle d'une page publique, et la bande d'une
	 * fiche qui porte elle-même le nom. Vide, aucun retour ; NULL, le retour suit l'historique faute
	 * d'adresse connue. `$label` nomme l'écran où il mène, que seule une tête `util-masthead` montre
	 * (`getPageHeader()`) ; masqué à l'œil, il reste le nom que lit un lecteur d'écran, « Retour » quand il est vide.
	 * Une tête `util-masthead-back-plain` en fait une flèche nue.
	 *
	 * Sans adresse, le retour est un `button` et non un `a`, comme la roue (`getGear()`) : Tab n'atteint pas un lien sans
	 * `href`, et Entrée ou Espace ne s'y changent pas en clic.
	 */
	public static function getPageBack(?string $back, string $label = ''): string {

		if($back === '') {
			return '';
		}

		$h = ($back === NULL)
			? '<button type="button" onclick="history.back();" class="util-page-header-back">'
			: '<a href="'.$back.'" class="util-page-header-back">';
			$h .= \Asset::icon('arrow-left');

			if($label !== '') {
				$h .= '<span class="util-page-header-back-label">'.$label.'</span>';
			} else {
				$h .= '<span class="util-icon-name">'.s("Retour").'</span>';
			}

		$h .= ($back === NULL) ? '</button>' : '</a>';

		return $h;

	}

	/**
	 * La tête d'un écran de structure ou de groupe, que son gabarit rend sur le nœud qu'il vise
	 * (`StructureTemplate::getMainTitle()`) : un seul élément, `util-masthead`, sans la bande ni le fond
	 * des pages publiques. Ce n'est pas `GroupTemplate::getMasthead()`, qui rend la bande d'un réseau
	 * ou d'une AMAP (`getPageMasthead()`). `$header` est la tête de l'écran, rendue par
	 * `getPageHeader()` : le titre reste émis par elle, et une vue partagée avec une ferme pose la
	 * même tête sous les deux gabarits.
	 *
	 * `$figures` reçoit les chiffres de l'écran en `util-figures-line util-figures-line-card`, calés à
	 * droite, `$tabs` les `.tab-item` rendus d'un groupe et `$fold` le repli de leur rangée, comme dans
	 * `getPageMasthead()`. `$filter` est le filtre posé à droite des onglets, que seule la tête d'un
	 * écran de structure porte, un groupe pose le sien en tête de son corps (`MastheadTemplate::hasMastheadFilter()`).
	 * C'est un jeton déroulant sous son libellé, par `getFilter(…, inline: TRUE)`, ou un rail de
	 * `getFilterOptions()` quand ses choix et leurs compteurs doivent rester visibles. Une rangée qui ne tient pas à côté du filtre prend toute la ligne, quelle
	 * que soit la largeur. Au-dessus de 767 px, le filtre passe alors au-dessus d'elle, au bord droit,
	 * puisqu'elle ferme la tête, et sous 768 px dessous. Au-dessus de 767 px, une rangée à repli reste à
	 * côté du filtre et range dans son menu ce qui n'y tient pas. `$class` porte la classe du nœud
	 * et sa teinte (`util-masthead-production`, `util-masthead-community`…), avec `util-masthead-bordered`
	 * pour le filet qui la ferme quand elle porte des onglets, et `$style` l'attribut `style` du nœud,
	 * rendu, ou la chaîne vide (`getMastheadStyle()` d'un gabarit). Le disque du retour porte son nom
	 * en surtitre, à côté de lui, quand la tête le nomme (`$backLabel` de `getPageHeader()`), et la
	 * tête d'un groupe, en `util-masthead-back-plain`, le remplace par une flèche nue.
	 *
	 * `$withGestures` à TRUE sort les gestes de la tête : les outils et la roue se rangent en une barre,
	 * la création au bout. À FALSE, la tête les garde, où sa grille les pose : sur la ligne du titre, à
	 * droite, en boutons séparés. C'est la tête d'un écran de structure, qui garde la forme d'avant la bande (décidé le
	 * 2026-10-31) ; un groupe range les siens en barre.
	 */
	public static function getMasthead(string $header, string $tabs = '', string $filter = '', string $figures = '', bool $fold = FALSE, string $class = '', string $style = '', bool $withGestures = TRUE): string {

		$h = '<div class="util-masthead'.($class === '' ? '' : ' '.$class).'"'.$style.'>';
			$h .= self::getMastheadContent($header, '', $tabs, $filter, $figures, $fold, $withGestures, str_contains($class, 'util-masthead-back-plain'));
		$h .= '</div>';

		return $h;

	}

	/**
	 * La bande claire en tête d'un écran de réseau ou d'AMAP, sous son bandeau : celle de
	 * `getPageHero()`, dont elle garde le fond, sans ses disques, ramenée à la hauteur d'une tête d'écran.
	 * Un écran de structure ou de groupe a sa propre tête, `getMasthead()`. `$header` est la tête de
	 * l'écran, rendue par `getPageHeader()`.
	 *
	 * `$icon` est la vignette, l'icône de l'onglet ouvert, qui se tait quand la tête porte son propre
	 * logo. `$figures` reçoit les chiffres de l'écran en `util-figures-line util-figures-line-card`,
	 * calés à droite. Dans la bande, le retour est une flèche nue en surtitre, que le gabarit pose par
	 * `util-masthead-back-plain`, avec son nom quand la tête le nomme (`$backLabel`), et les outils et
	 * la roue se rangent en une barre, la création au bout.
	 *
	 * `$tabs` reçoit les `.tab-item` rendus, comme `getPageTabs()`. La bande ne porte pas de filtre : ses
	 * onglets mènent d'une page du collectif à l'autre, et le filtre de la page ouverte se pose en tête de
	 * son corps, dans `util-page-filter` (`MastheadTemplate::getMainFilter()`). Au-dessus de 767 px, une
	 * rangée à repli range dans son menu ce qui n'y tient pas. `$class` donne sa teinte à la bande
	 * d'un réseau (`util-masthead-network`) ou d'une AMAP (`util-masthead-amap`). La rangée n'est pas un
	 * `.tabs` : des onglets de `Lime.Tab` ont leurs panneaux dans le corps de l'écran, et c'est
	 * l'appelant qui pose autour de la bande et du corps le `.tabs` où `Lime.Tab` les cherche.
	 * `$fold` replie la rangée en un menu, comme dans `getPageTabs()`. Sous 768 px, la rangée ne se
	 * replie plus : le doigt atteint en la faisant défiler l'onglet que la largeur cache, sans passer par
	 * un menu.
	 */
	public static function getPageMasthead(string $header, string $icon = '', string $tabs = '', string $figures = '', bool $fold = FALSE, string $class = ''): string {

		$h = '<div class="util-page-hero util-masthead'.($class === '' ? '' : ' '.$class).'">';
			$h .= self::getMastheadContent($header, $icon, $tabs, '', $figures, $fold, TRUE, str_contains($class, 'util-masthead-back-plain'));
		$h .= '</div>';

		return $h;

	}

	/** Ce que la tête d'une structure ou d'un groupe et la bande d'un réseau ou d'une AMAP posent dans leur nœud. */
	private static function getMastheadContent(string $header, string $icon, string $tabs, string $filter, string $figures, bool $fold, bool $withGestures, bool $backPlain): string {

		[$header, $kicker] = self::getMastheadKicker($header, $backPlain);

		$h = '<div class="container">';

			$h .= $kicker;

			if($withGestures) {
				[$header, $gestures] = self::getMastheadGestures($header);
			} else {
				$gestures = '';
			}

			$h .= '<div class="'.self::getMastheadHeadClass($header, $gestures, $figures).'">';

				if($icon !== '') {
					$h .= '<div class="util-masthead-thumb">'.\Asset::icon($icon).'</div>';
				}

				$h .= $header;

				if($gestures !== '') {
					// La boîte garde la classe des gestes de la tête, qui dessine leurs boutons.
					$h .= '<div class="util-page-header-aside util-masthead-actions">'.$gestures.'</div>';
				}

				if($figures !== '') {
					$h .= '<div class="util-masthead-figures">'.$figures.'</div>';
				}

			$h .= '</div>';

			if($tabs !== '' or $filter !== '') {

				$h .= '<div class="util-masthead-foot">';

					if($tabs !== '') {
						$h .= '<div class="util-masthead-tabs'.($fold ? ' tabs-h-fold' : '').'">';
							$h .= '<div class="tabs-item">'.$tabs.'</div>';
						$h .= '</div>';
					}

					$h .= $filter;

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que porte la tête, dit par ses classes, que `component.css` lit sans chercher dans la tête : une règle dont le
	 * `:has()` fouillait la tête entière, avec un sujet qu'aucune classe ne filtrait, revoyait le style de toute la tête
	 * à chaque mutation de l'écran. Elles se lisent sur le rendu de `getPageHeader()`, comme `getMastheadKicker()`. Une
	 * tête redessinée (`isRedrawn()`) garde les classes de son premier rendu : son redessin ne change ni son retour, ni
	 * son logo, ni son contexte, et ses chiffres restent hors du bloc redessiné. Ses gestes restent dans le bloc, hors
	 * de util-masthead-actions : elle ne prend donc jamais util-masthead-head-actions.
	 */
	private static function getMastheadHeadClass(string $header, string $gestures, string $figures): string {

		$classes = ['util-masthead-head'];

		if(str_contains($header, 'util-page-header-identity')) {
			$classes[] = 'util-masthead-head-identity';
		}

		// Le retour posé dans la colonne du titre, et non dans la colonne du logo.
		if(str_contains($header, 'util-page-header-main-back')) {
			$classes[] = 'util-masthead-head-back';
		}

		// Le disque seul, sans titre à côté de lui : les gestes se centrent sur lui.
		if(str_contains($header, 'util-page-header-main-back-only')) {
			$classes[] = 'util-masthead-head-back-only';
		}

		if(str_contains($header, 'class="util-page-header-back-label"')) {
			$classes[] = 'util-masthead-head-back-label';
		}

		if(str_contains($header, 'class="util-page-header-context"')) {
			$classes[] = 'util-masthead-head-context';
		}

		if($gestures !== '') {
			$classes[] = 'util-masthead-head-actions';
		}

		if($figures !== '') {
			$classes[] = 'util-masthead-head-figures';
		}

		return implode(' ', $classes);

	}

	/**
	 * La ligne au-dessus du titre (`getPageHeader(kicker:)`) quitte la bande de la tête. Sous un retour
	 * qui forme sa propre rangée, nommé ou flèche nue d'un collectif, elle passe entre ce retour et le
	 * titre. Sinon, elle sort de la tête et se pose au-dessus de la vignette et des gestes, qui se calent
	 * en haut de la tête (`.util-masthead-actions`) et descendraient sinon sur elle. Une tête posée dans
	 * un bloc d'écran qu'une action redessine la garde, pour la même raison que ses gestes.
	 *
	 * @return array{string, string} la tête, puis la ligne à poser avant elle
	 */
	private static function getMastheadKicker(string $header, bool $backPlain): array {

		if(preg_match('#<!--util-page-header-kicker-->(.*?)<!--/util-page-header-kicker-->#s', $header, $match) !== 1) {
			return [$header, ''];
		}

		$kicker = $match[1];
		$headerWithout = str_replace($match[0], '', $header);

		// À côté d'un logo, la flèche nue d'un collectif se pose dans la colonne du logo, sur le rang du
		// titre (`getPageHeader()`), et ne forme plus de rangée : la ligne y couperait la flèche de son logo.
		if(
			str_contains($headerWithout, 'class="util-page-header-back-label"') or
			(
				$backPlain and
				str_contains($headerWithout, 'class="util-page-header-back"') and
				str_contains($headerWithout, 'util-page-header-identity') === FALSE
			)
		) {
			$headerMoved = preg_replace_callback('#<(a|button) [^>]*class="util-page-header-back">.*?</\1>#s', fn(array $back) => $back[0].$kicker, $headerWithout, 1);
			return [$headerMoved, ''];
		}

		if(self::isRedrawn($header)) {
			return [$header, ''];
		}

		return [$headerWithout, $kicker];

	}

	/**
	 * Une tête posée dans un bloc d'écran, dont l'identifiant sert à ce qu'une action le redessine
	 * (`#tasks-calendar-top`), garde ses gestes et sa ligne au-dessus du titre : sortis du bloc, ils s'y
	 * ajouteraient une seconde fois au premier redessin. L'identifiant se lit sur la balise ouvrante,
	 * quel que soit le rang de l'attribut.
	 */
	private static function isRedrawn(string $header): bool {
		return preg_match('#^<[a-z]+[^>]*\sid="#', $header) === 1;
	}

	/**
	 * Les gestes de la tête sortent de `getPageHeader()` pour se poser à côté d'elle, dans la tête d'un
	 * groupe ou la bande d'un réseau ou d'une AMAP : la tête du socle, sous 768 px, range ses gestes
	 * entre le titre et le contexte, alors que la tête d'un groupe et la bande gardent le titre et son
	 * contexte d'un bloc et posent les gestes après lui. Les outils et la roue passent dans une barre,
	 * le geste principal après elle, et l'aide en dernier. `getPageHeader()` borne chaque emplacement
	 * d'un commentaire, que seule cette méthode lit. La tête d'un écran de structure n'y passe pas
	 * (`$withGestures` de `getMasthead()`).
	 *
	 * @return array{string, string} la tête sans ses gestes, puis les gestes regroupés
	 */
	private static function getMastheadGestures(string $header): array {

		if(self::isRedrawn($header)) {
			return [$header, ''];
		}

		$gestures = '';

		$header = preg_replace_callback(
			'#<div class="util-page-header-aside"><!--util-page-header-tools-->(.*?)<!--/util-page-header-tools--><!--util-page-header-create-->(.*?)<!--/util-page-header-create--><!--util-page-header-settings-->(.*?)<!--/util-page-header-settings--><!--util-page-header-help-->(.*?)<!--/util-page-header-help--></div>#s',
			function(array $slots) use(&$gestures): string {

				[, $tools, $create, $settings, $help] = $slots;

				$bar = $tools.$settings;

				$gestures = ($bar === '' ? '' : '<div class="util-masthead-bar">'.$bar.'</div>').$create.$help;

				return '';

			},
			$header
		);

		return [$header, $gestures];

	}

	/**
	 * Retire des gestes de la tête la pastille d'aide, que `\learning\HelpUi::getButton()` rend en un
	 * `<a>` sans lien imbriqué, pour que `getPageHeader()` la pose en dernier. Les appelants la posent
	 * avec leurs outils, souvent dans une chaîne qu'ils partagent avec d'autres têtes
	 * (`\payment\WalletUi::getTools()`) : c'est au composant de la ranger, une fois.
	 *
	 * @return array{string, string, string, string} les trois emplacements sans la pastille, puis la pastille
	 */
	private static function extractHelp(string $tools, string $create, string $settings): array {

		$help = '';

		// Une fonction fléchée copierait `$help` : la pastille trouvée ne remonterait pas jusqu'ici
		$extract = function(string $slot) use(&$help): string {

			// L'enveloppe immédiate `hide-*` d'une aide cachée à une largeur la suit dans la tête. C'est la
			// seule reconnue : une enveloppe à d'autres classes, ou celle qui en entoure une autre, reste à sa place.
			return preg_replace_callback(
				'#(?:<(span|div) class="hide-[a-z]+-(?:up|down)">\s*)?<a [^>]*class="btn util-help[ "][^>]*>.*?</a>(?(1)\s*</\1>)#s',
				function(array $match) use(&$help): string {
					$help .= $match[0];
					return '';
				},
				$slot
			);

		};

		return [$extract($tools), $extract($create), $extract($settings), $help];

	}

	// Le titre de la page, que getPageHero() émet toujours en h1 et getPageHeader() au rang qu'on lui passe.
	// Une tête sans titre ne pose pas de balise vide : la page porte son titre ailleurs, comme la fiche d'une ferme
	// dans la communauté, dont le bandeau d'identité est le seul h1.
	private static function getHeading(string $title, int $level = 1): string {

		if($title === '') {
			return '';
		}

		$tag = match($level) {
			1 => 'h1',
			2 => 'h2',
		};

		return '<'.$tag.'>'.$title.'</'.$tag.'>';

	}

	public function getPages(array $pages, bool $html = FALSE): string {

		if($pages === []) {
			return '';
		}

		$h = '<a class="btn btn-only-icon btn-outline-primary" data-dropdown="bottom-start">'.\Asset::icon('chevron-down').'</a>';
		$h .= '<div class="dropdown-list">';

			foreach($pages as $page) {

				if($page === NULL) {
					$h .= '<div class="dropdown-divider"></div>';
				} else if(isset($page['title'])) {
					$h .= '<div class="dropdown-title">'.($html ? $page['title'] : encode($page['title'])).'</div>';
				} else if(isset($page['subtitle'])) {
					$h .= '<div class="dropdown-subtitle">'.($html ? $page['subtitle'] : encode($page['subtitle'])).'</div>';
				} else {
					$h .= '<a href="'.$page['url'].'" class="dropdown-item '.($page['selected'] ? 'selected' : '').'">'.($html ? $page['label'] : encode($page['label'])).'</a>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le jeton de saison, posé dans l'emplacement `$season` de `getPageHeader()` : il porte `$label`, le
	 * nom de la saison de l'écran, et ouvre la liste des autres. Une saison seule ne se choisit pas, et
	 * l'appelant la passe alors en texte, sans ce jeton.
	 *
	 * Le nom vient de l'appelant et ne se cherche pas dans la liste : la saison de l'écran peut ne pas
	 * y figurer, celle que le plan de culture retient pour un membre (`MemberLib::getDynamicSeason()`)
	 * survivant à une saison retirée de la configuration.
	 *
	 * `$seasons` a la forme des pages de `getPages()`, `url`, `label` et `selected`, la plus récente en
	 * tête : c'est l'ordre de tous les menus de saison, le plan de culture le premier, et la saison
	 * choisie se repère à sa place surlignée, pas à son rang. `$more` reçoit les gestes posés sous un
	 * séparateur, sous la forme des `$more` de `getChipDropdown()` : ceux qui ajoutent une saison portent
	 * un `data-ajax` et des `post-*`.
	 *
	 * `$title` nomme la liste quand ce qu'on choisit n'est pas une saison, un exercice comptable par
	 * exemple.
	 *
	 * `$search` reçoit un champ déjà rendu, qui cherche ce que la liste ne propose pas. Il se pose sous
	 * le titre, avant la liste, pour rester en vue à l'ouverture quand la liste est longue et défile.
	 */
	public function getSeason(string $label, array $seasons, array $more = [], string $title = '', string $search = ''): string {

		$options = array_map(fn(array $season) => [$season['url'], encode($season['label']), $season['selected']], $seasons);

		return self::getChipDropdown(encode($label), $options, title: ($title === '' ? s("Changer de saison") : encode($title)), more: $more, before: $search);

	}

	public function getPagesFromCategories(array $categories, \Closure $url, string $selected, bool $html = FALSE): string {

		$pages = [];

		foreach($categories as $key => $label) {

			if($label === NULL) {
				$pages[] = NULL;
			} else {
				$pages[] = [
					'url' => $url($key),
					'label' => $label,
					'selected' => ($key === $selected)
				];
			}

		}

		return $this->getPages($pages, $html);

	}

	/**
	 * Les onglets de tête d'un écran, ceux qui en ouvrent les vues : sur le gabarit d'une structure,
	 * au bureau, ils se posent dans la tête de l'écran quand ils en sont le premier contenu, et restent
	 * dans le contenu partout ailleurs (`tabs-page`, `component.css`). Sous 768 px, ils restent dans le
	 * contenu en pastilles sur une seule ligne qui défile au doigt jusqu'aux bords de l'écran, l'onglet
	 * ouvert en plein dans un anneau et amené en vue par `Lime.Tab.reveal()` (décidé le 2026-11-08).
	 * Une ombre marque le bord qui cache des onglets, et la souris a une barre fine (décidé le
	 * 2026-11-09).
	 *
	 * `$tabs` reçoit les `.tab-item` déjà rendus, comme toute rangée d'onglets du dépôt : un lien, un
	 * `onclick`, un `data-tab` de `Lime.Tab` ou un `data-dropdown` s'y écrivent de la même façon.
	 *
	 * `$tools` se pose à droite des onglets et reste dans le contenu : une recherche, le choix d'une
	 * parcelle, les gestes de l'écran. Chaque élément de premier niveau y est une colonne de la rangée,
	 * donc plusieurs gestes qui vont ensemble arrivent dans une seule boîte.
	 *
	 * `$panels` reçoit ce qui doit rester dans le `.tabs`, sous la rangée : les `.tab-panel` d'onglets
	 * qui basculent sans recharger, que `Lime.Tab` cherche là, ou les sous-onglets de l'onglet choisi.
	 *
	 * `$attributes` va sur le `.tabs` : l'`id` sous lequel `Lime.Tab` retient l'onglet choisi, un
	 * `onrender`, la classe par laquelle l'écran retrouve ses onglets.
	 *
	 * `$fold` replie les onglets en un menu quand ils ne tiennent pas dans la largeur (`tabs-h-fold`,
	 * `Lime.TabFold`). La classe va sur la rangée et non sur le `.tabs` : `Lime.TabFold` cherche les
	 * onglets parmi les enfants directs de l'élément qui la porte. Le repli vaut pour toute rangée qui peut
	 * dépasser la largeur de l'écran, et s'impose à celle dont la liste vient de la base, un onglet
	 * par catalogue, par catégorie ou par matériel, qui grandit sans borne. Sous 768 px, la rangée de
	 * tête ne se replie pas : elle défile (`--tabs-h-fold`).
	 */
	public static function getPageTabs(string $tabs, string $tools = '', string $panels = '', array $attributes = [], bool $fold = FALSE): string {

		$attributes['class'] = 'tabs tabs-lg tabs-page '.($attributes['class'] ?? '');

		$h = '<div '.attrs($attributes).'>';
			$h .= '<div class="tabs-page-head'.($fold ? ' tabs-h-fold' : '').'">';
				$h .= '<div class="tabs-item">'.$tabs.'</div>';
				$h .= $tools;
			$h .= '</div>';
			$h .= $panels;
		$h .= '</div>';

		return $h;

	}

	/**
	 * La ligne de gestes d'une tête de page : `$before`, puis la recherche `$search`, une omnibox rendue
	 * (`\main\OmniboxUi::get()`, util-omnibox-lg), qui prend la place libre, puis `$after`. La recherche et
	 * `$after` passent à la ligne ensemble : seul derrière les gestes, un geste d'après serait séparé de la
	 * recherche qu'il prolonge. Sous 768 px, les gestes de `$after` passent sous la recherche quand ils ne tiennent
	 * plus à sa droite. Sans recherche, la ligne range ses gestes au bord droit.
	 *
	 * `$start` cale ses gestes au bord gauche de la ligne, dans util-gestures-bar-start, quand les autres restent au
	 * bord droit : le geste que la ligne met en avant, comme « Assoler mes séries » de l'assolement. Sous 576 px, une
	 * telle ligne garde tous ses gestes sur la première rangée, `$after` compris, et la recherche passe seule dessous,
	 * sur toute la largeur. La ligne qui a des gestes de tête prend util-gestures-bar-lead, que la feuille lit sans
	 * chercher util-gestures-bar-start dans la ligne, nom déjà pris par la boîte de ces gestes.
	 *
	 * `$start` peut aussi être une phrase dont les menus sont des gestes, comme « Ce que les fermes … sur … » de la
	 * bibliothèque de cultures : `$startHeading` en donne alors la balise de titre (`'h3'`), qui garde au groupe sa
	 * place dans le plan de la page et l'habit de ce titre, ses menus gardant celui de la ligne. Le groupe passe à
	 * la ligne entre ses mots et ses menus quand la place manque.
	 *
	 * `$searchWithStart` garde au téléphone la recherche sur la rangée du groupe de tête, et passe dessous les gestes
	 * qui la suivent (util-gestures-bar-search-with-start) : pour un groupe de tête qui règle ce que la recherche
	 * parcourt, comme la période des Interventions du planning, sans lequel la recherche ne se lit pas.
	 * Sans `$start` ni `$search`, il ne change rien.
	 *
	 * Les gestes sont des util-chip, btn ou btn-outline-secondary rendus, que la ligne met à la hauteur, à
	 * l'arrondi et à l'habit du champ sans changer leur classe. Un libellé suit la règle des outils de
	 * `getPageHeader()` : `getGestureLabel()` quand l'icône ne suffit pas seule au téléphone.
	 */
	public static function getGesturesBar(string $before, string $search = '', string $after = '', string $start = '', string $startHeading = 'div', bool $searchWithStart = FALSE): string {

		$class = 'util-gestures-bar';

		if($start !== '') {
			$class .= $searchWithStart ? ' util-gestures-bar-lead util-gestures-bar-search-with-start' : ' util-gestures-bar-lead';
		}

		$h = '<div class="'.$class.'">';

			if($start !== '') {
				$h .= '<'.$startHeading.' class="util-gestures-bar-start">'.$start.'</'.$startHeading.'>';
			}

			$h .= $before;

			if($search === '') {
				$h .= $after;
			} else {
				$h .= '<div class="util-gestures-bar-search">'.$search.$after.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Pèse un geste avant qu'on le fasse : ce qu'il change, ce qui ne change pas, et s'il se défait.
	 * À réserver aux gestes dont les conséquences doivent être lues avant de cliquer ; sinon un
	 * `data-confirm` suffit, et pour une suppression la question est celle de `getDeletePanel()`.
	 * `$register` vaut `info` pour un geste qu'on explique, `warning` pour ce qui se reprend,
	 * `danger` pour ce qui détruit une saisie ou coupe quelqu'un d'un accès.
	 *
	 * Le titre est le geste suivi de son objet, avec le verbe du bouton (« Retirer Camille Martin du groupe »).
	 *
	 * Une conséquence est `['icon' => …, 'text' => …]`, et le texte une phrase entière, sujet puis
	 * verbe, **au futur** puisque c'est le geste qui la produit (« Les commandes passées seront
	 * figées ») : jamais « sujet : ce qui lui arrive ». Le sujet et les noms propres en gras.
	 * Chaque conséquence porte sa propre icône, c'est elle qui la fait reconnaître avant de la lire.
	 * Une conséquence qui ne vaut que pour l'un des choix du formulaire porte ses `attributes`, que le
	 * JS du formulaire lit pour la montrer ou la masquer sans attendre le serveur (`['class' => 'hide',
	 * 'data-…' => …]`) : le bloc garde ses lignes dans l'ordre de la planche, quel que soit le choix.
	 * Une conséquence qui porte un `title` se lit en une ligne courte, sa phrase repliée dessous
	 * (`util-weigh-fold`) : quand les conséquences sont nombreuses, la personne parcourt les têtes et
	 * déplie ce qu'elle veut lire. `open` la montre dépliée, pour un bloc court. Le titre est du HTML,
	 * comme le texte.
	 * `$rest` dit ce que le geste ne change pas, au présent, et suit les conséquences dans la même
	 * liste, sur un carré neutre.
	 *
	 * `$reversible` vaut TRUE quand un autre geste du produit défait celui-ci, qu'il écrive en base
	 * ou non. La marque qu'il rend se pose en haut à droite du bloc. NULL n'en rend aucune, pour un
	 * geste que la pastille ne décrirait pas : un paiement ne s'annule pas, et ne détruit rien.
	 *
	 * `$action` porte le bouton du geste, et ses voisins éventuels, quand rien ne s'intercale entre le
	 * bloc et lui : il se pose alors dans le bloc, sous les lignes, dans la colonne du texte. Un bouton
	 * posé sous le bloc, séparé de lui, laisse au lecteur le soin de relier deux choses que rien ne relie.
	 *
	 * ⚠️ **Le bloc ne porte jamais de champ.** Les champs qui décident du geste suivent le bloc dans le
	 * formulaire, et le bouton les suit dans le corps du panneau, jamais dans le bloc au-dessus des
	 * champs qu'il envoie. Il ne va au pied que si le panneau est long d'habitude.
	 *
	 * La page design system, section « Peser un geste » en `?agents`, porte le détail.
	 */
	public static function getWeigh(string $register, string $icon, ?string $title, ?string $intro, array $consequences, array $rest, ?bool $reversible, ?string $action = NULL): string {

		$class = match($register) {
			'info' => 'util-weigh',
			'warning' => 'util-weigh util-weigh-warning',
			'danger' => 'util-weigh util-weigh-danger'
		};

		$h = '<div class="'.$class.'">';

			$h .= '<span class="util-weigh-disc">'.\Asset::icon($icon).'</span>';

			if($title !== NULL or $intro !== NULL) {

				$h .= '<div class="util-weigh-head">';

					if($title !== NULL) {
						$h .= '<div class="util-weigh-title">'.$title.'</div>';
					}

					if($intro !== NULL) {
						$h .= '<p class="util-weigh-intro">'.$intro.'</p>';
					}

				$h .= '</div>';

			}

			if($reversible === TRUE) {
				$h .= '<span class="util-weigh-mark util-weigh-mark-back">'.\Asset::icon('arrow-counterclockwise').s("Annulable").'</span>';
			} else if($reversible === FALSE) {
				$h .= '<span class="util-weigh-mark util-weigh-mark-final">'.\Asset::icon('exclamation-octagon-fill').s("Définitif").'</span>';
			}

			$h .= '<ul class="util-weigh-lines">';

				foreach($consequences as $consequence) {

					$title = $consequence['title'] ?? NULL;

					$attributes = $consequence['attributes'] ?? [];
					$classes = array_filter([($consequence['alert'] ?? FALSE) ? 'util-weigh-alert' : NULL, ($title === NULL) ? NULL : 'util-weigh-fold', $attributes['class'] ?? NULL]);
					$attributes['class'] = ($classes === []) ? NULL : implode(' ', $classes);

					$h .= '<li '.attrs($attributes).'>';
						$h .= '<span class="util-weigh-glyph">'.\Asset::icon($consequence['icon']).'</span>';

						if($title === NULL) {
							$h .= '<span>'.$consequence['text'].'</span>';
						} else {
							$h .= '<div class="util-fold'.(($consequence['open'] ?? FALSE) ? ' util-fold-open' : '').'">';
								$h .= '<a class="util-fold-head" '.attr('onclick', 'this.closest(".util-fold").classList.toggle("util-fold-open")').'>';
									$h .= '<span>'.$title.'</span>';
									$h .= self::getFoldChevron();
								$h .= '</a>';
								$h .= '<div class="util-fold-content">'.$consequence['text'].'</div>';
							$h .= '</div>';
						}

					$h .= '</li>';

				}

				foreach($rest as $line) {

					$h .= '<li class="util-weigh-same">';
						$h .= '<span class="util-weigh-glyph">'.\Asset::icon('check-lg').'</span>';
						$h .= '<span>'.$line.'</span>';
					$h .= '</li>';

				}

			$h .= '</ul>';

			if($action !== NULL) {
				$h .= '<div class="util-weigh-action">'.$action.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau d'une perte que d'autres subissent, sans retour ou qu'un autre geste défait, rendu
	 * par `getWeigh()` au registre `danger`.
	 *
	 * ⚠️ **Une seule question décide : quelqu'un d'autre que celui qui clique perd-il quelque
	 * chose ?** Si non, un `data-confirm` suffit, quelle que soit l'ampleur technique du geste.
	 * Ni la cascade, ni le nombre de tables, ni l'irréversibilité ne tranchent : mesuré le
	 * 13/09/2026, **14 `delete()` de Lib touchent une autre table et aucun des 14 ne mérite ce
	 * panneau** — un rapprochement qui suit son règlement ou le contenu d'un PDF qui suit son PDF
	 * emporte des lignes, il ne coupe personne.
	 *
	 * Le produit compte 116 suppressions confirmées et 149 `delete()` : le poser sur toutes le
	 * viderait de son sens, parce qu'un écran qui déploie un inventaire pour effacer une ligne de
	 * vente apprend à le survoler, et le jour où il compte vraiment personne ne le lit.
	 *
	 * ⚠️ **Ce qui part et ce qui reste dans la même liste**, chiffrés partout où c'est possible.
	 * Une liste qui ne dirait que les pertes laisserait croire que tout est perdu, et c'est
	 * précisément ce qu'un utilisateur craint au moment où il hésite.
	 *
	 * ⚠️ **Chiffré, jamais approximé.** On chiffre ce que la page a déjà sous la main ; sinon on
	 * nomme au pluriel indéfini — « les membres de ce rôle », jamais « des membres ». Un chiffre
	 * approché détruirait la confiance dans les lignes qui, elles, sont justes. Une liste longue se
	 * **regroupe** par familles, trois lignes au plus, chacune avec son ordre de grandeur ; un
	 * plafond couperait la liste sans dire ce qu'il cache.
	 *
	 * ⚠️ **Un refus se dit avant le geste et non après** : proposer un bouton que l'action refusera
	 * ensuite fait porter à l'utilisateur la découverte d'une règle. Le panneau rend alors le refus
	 * seul, sans inventaire ni bouton : il n'y a rien à peser.
	 *
	 * `$reversible` est celui de `getWeigh()`. À TRUE, comme pour la réactivation d'un producteur
	 * sorti de l'AMAP, le disque montre aussi la sortie, une corbeille annonçant une perte que la
	 * pastille Annulable démentirait.
	 *
	 * `$fields` porte le formulaire des champs qui décident du geste, ouvert et fermé par l'appelant,
	 * sous la pesée. Le bouton y entre après les champs, et `$action` reste vide : le pied du panneau
	 * est hors du formulaire du corps, un bouton posé là n'enverrait pas les champs.
	 */
	public static function getDeletePanel(string $id, string $title, string $subTitle, array $goes, array $stays, string $note, string $action, string $refusal = '', string $fields = '', bool $reversible = FALSE): \Panel {

		if($refusal !== '') {
			return new \Panel(id: $id, title: $title, subTitle: $subTitle, body: '<div class="util-block-info"><p>'.$refusal.'</p></div>');
		}

		$consequences = array_map(fn(string $line) => ['icon' => 'x-lg', 'text' => $line], $goes);

		return new \Panel(
			id: $id,
			title: $title,
			subTitle: $subTitle,
			body: self::getWeigh('danger', $reversible ? 'box-arrow-right' : 'trash', NULL, $note, $consequences, $stays, $reversible).$fields,
			footer: $action
		);

	}

	/**
	 * Entre `data-confirm`, geste sans conséquence pour autrui, et `getDeletePanel()`, une perte au registre danger :
	 * un geste qui atteint d'autres personnes sans rien leur retirer. D'où ni liseré ni inventaire.
	 */
	public static function getConfirmPanel(string $id, string $title, string $subTitle, string $text, string $action): \Panel {

		$h = '<p>'.$text.'</p>';
		$h .= '<div class="flex-buttons">';
			$h .= $action;
			$h .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Annuler").'</a>';
		$h .= '</div>';

		return new \Panel(
			id: $id,
			title: $title,
			subTitle: $subTitle,
			body: $h
		);

	}

	/**
	 * Le bandeau qui accueille sur un écran qu'on découvre : un titre, puis un corps et des gestes à côté
	 * de la mascotte. Le titre est un enfant du bloc et non du texte, pour courir sur toute sa largeur,
	 * au-dessus de la mascotte. Tout est du HTML déjà rendu et encodé par l'appelant, qui écrit les <p>
	 * de son corps. Une partie vide ne rend rien. $class s'ajoute au bloc, pour sa marge ou pour
	 * util-welcome-neutral, le même accueil sans le vert. Un tableau de mascottes les range côte à
	 * côte en util-welcome-mascot-group. $heading est la balise du titre, h1 quand l'accueil porte le
	 * titre de la page.
	 */
	public static function getWelcome(string $title, string $text, string|array $mascot, string $buttons = '', string $class = '', string $heading = 'div'): string {

		$h = '<div class="util-welcome'.($class === '' ? '' : ' '.$class).'">';
			if($title !== '') {
				$h .= '<'.$heading.' class="util-welcome-title">'.$title.'</'.$heading.'>';
			}
			$h .= '<div class="util-welcome-text">';
				$h .= $text;
				if($buttons !== '') {
					$h .= '<div class="util-welcome-buttons">'.$buttons.'</div>';
				}
			$h .= '</div>';
			if(is_array($mascot)) {
				$h .= '<div class="util-welcome-mascot util-welcome-mascot-group">'.implode('', $mascot).'</div>';
			} else if($mascot !== '') {
				$h .= '<div class="util-welcome-mascot">'.$mascot.'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une section d'une page publique, sur toute la largeur, autour de son contenu déjà rendu. `$attributes`
	 * se posent sur la section, son id compris, `$before` dans la section avant le conteneur (le coup de
	 * pinceau d'une bande qui finit la page). `$container` est la classe du conteneur intérieur, ou ses
	 * attributs quand il en porte d'autres, une largeur de colonne ou un `onrender`.
	 */
	public static function getBand(string $content, string $class = '', string $before = '', string|array $container = 'container', array $attributes = []): string {

		$h = '<section class="util-band'.($class === '' ? '' : ' '.$class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>';
			$h .= $before;
			$h .= '<div '.attrs(is_string($container) ? ['class' => $container] : $container).'>';
				$h .= $content;
			$h .= '</div>';
		$h .= '</section>';

		return $h;

	}

	/**
	 * La tête d'une bande : son titre s'il y en a un, puis son chapô, un util-band-lead par entrée quand
	 * `$lead` en porte plusieurs. Une tête qui n'a rien sous elle perd sa marge basse (component.css).
	 * Titre et chapôs sont du HTML, déjà encodé par l'appelant.
	 */
	public static function getBandHead(string $title, string|array $lead = ''): string {

		$h = '<div class="util-band-head">';
			if($title !== '') {
				$h .= '<h2>'.$title.'</h2>';
			}
			foreach((array)$lead as $paragraph) {
				if($paragraph !== '') {
					$h .= '<p class="util-band-lead">'.$paragraph.'</p>';
				}
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un contenu et sa colonne de côté à droite (util-layout-aside), qui reste en vue au défilement. `$merge` dit où les
	 * deux colonnes se fondent en une, où chaque bloc prend son rang par `order` : 'md' sous 992 px, 'sm' sous 768 px,
	 * NULL jamais, la colonne passant alors sous le contenu. Il n'a pas de défaut : une fusion posée par défaut
	 * réordonnerait en silence les blocs d'un écran qui ne l'attend pas. `$optional` retire la colonne tant qu'elle est
	 * vide. `$content` et `$side` sont déjà rendus ; `$sideTag` et `$sideAttributes` balisent la colonne (un sommaire en
	 * nav, un crochet data-*, hide-md-down), `$attributes` la racine (sa marge, une classe du package) et
	 * `$contentAttributes` l'enveloppe du contenu, quand une feuille ou une vue la vise : les étapes de la date publique
	 * d'une formation, que learning.css range et que public.v.php remplace, et la carte de la communauté (forum-map-column).
	 */
	public static function getLayoutAside(string $content, string $side, ?string $merge, bool $optional = FALSE, string $sideTag = 'div', array $sideAttributes = [], array $attributes = [], array $contentAttributes = []): string {

		$class = 'util-layout-aside';

		$class .= match($merge) {
			'md' => ' util-layout-aside-merge-md-down',
			'sm' => ' util-layout-aside-merge-sm-down',
			NULL => '',
		};

		if($optional) {
			$class .= ' util-layout-aside-optional';
		}

		$h = '<div '.self::getDeckAttributes($class, $attributes).'>';
			$h .= '<div'.($contentAttributes === [] ? '' : ' '.attrs($contentAttributes)).'>'.$content.'</div>';
			$h .= self::getLayoutAsideSide($side, $sideTag, $sideAttributes);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La colonne de côté à gauche (util-layout-aside-start), qui introduit ou filtre ce qu'elle précède. `$width` est
	 * sa largeur, une valeur CSS, 23 rem sans elle.
	 */
	public static function getLayoutAsideStart(string $side, string $content, ?string $width = NULL, string $sideTag = 'div', array $sideAttributes = [], array $attributes = []): string {

		$h = '<div '.self::getDeckAttributes('util-layout-aside-start', self::getLayoutAsideWidth($width, $attributes)).'>';
			$h .= self::getLayoutAsideSide($side, $sideTag, $sideAttributes);
			$h .= '<div>'.$content.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le conteneur d'une bande dont la colonne de côté est à gauche, pour `getBand(container: …)` : la bande pose
	 * elle-même la colonne, par `getLayoutAsideSide()`, puis son contenu. `$class` est celle du conteneur, '' pour une
	 * bande qui porte elle-même la marge d'un container, comme les tutoriels de la construction.
	 */
	public static function getLayoutAsideContainer(?string $width = NULL, string $class = 'container'): array {

		$attributes = self::getLayoutAsideWidth($width, []);
		$attributes['class'] = ltrim($class.' util-layout-aside-start');

		return $attributes;

	}

	/**
	 * La colonne de côté seule, autour de son contenu déjà rendu, pour un écran qui la pose dans le conteneur d'une bande
	 * (`getLayoutAsideContainer()`) ou qui la remplace seule après un geste. Publique pour ces écrans : l'aide, ses
	 * articles, les tutoriels et la leçon de la formation, les tutoriels de la construction.
	 */
	public static function getLayoutAsideSide(string $side, string $tag = 'div', array $attributes = []): string {
		return '<'.$tag.' '.self::getDeckAttributes('util-layout-aside-side', $attributes).'>'.$side.'</'.$tag.'>';
	}

	private static function getLayoutAsideWidth(?string $width, array $attributes): array {

		if($width !== NULL) {
			$attributes['style'] = '--aside-width: '.$width.(isset($attributes['style']) ? '; '.$attributes['style'] : '');
		}

		return $attributes;

	}

	/**
	 * Le lien qui nomme sa destination, avec sa flèche dessinée. Rendu en span : il se pose dans le lien qui le porte, ou
	 * dans une carte que tout son contenu rend cliquable.
	 */
	public static function getLinkArrow(string $label): string {
		return '<span class="util-link-arrow">'.$label.' <span class="util-link-arrow-icon">'.\Asset::svg('main', 'svg/icon-link-left-arrow.svg').'</span></span>';
	}

	/**
	 * Le coup de pinceau qui ferme une util-brushed en haut ou en bas.
	 */
	public static function getBrushSeparator(string $position): string {

		$class = match($position) {
			'top' => 'util-separator-top',
			'bottom' => 'util-separator-bottom',
		};

		return '<div class="'.$class.'">'.\Asset::svg('main', 'svg/brush-separator.svg').'</div>';

	}

	/**
	 * Une bande fermée au pinceau en haut et en bas. `$bottom` à FALSE ne garde que le pinceau du haut, pour celle
	 * qui finit la page, dont le pied pose le sien, ou celle qui s'arrête sur la liste qui la suit (la mercuriale).
	 * `$class` porte une classe du package, jamais util-band ni util-brushed, que la bande pose, et `$container`
	 * la classe du conteneur intérieur.
	 */
	public static function getBrushedBand(string $content, string $class = '', bool $bottom = TRUE, string $container = 'container'): string {

		if(preg_match('/(?<![\w-])util-(band|brushed)(?![\w-])/', $class) === 1) {
			throw new \Exception('The band and its brush are set by getBrushedBand(), not by $class');
		}

		$h = '<section class="util-band util-brushed'.($class === '' ? '' : ' '.$class).'">';
			$h .= self::getBrushSeparator('top');
			$h .= '<div class="'.$container.'">';
				$h .= $content;
			$h .= '</div>';
			if($bottom) {
				$h .= self::getBrushSeparator('bottom');
			}
		$h .= '</section>';

		return $h;

	}

	public function getStart(string $icon, string $title, string $content, ?string $image = NULL, ?string $buttons = NULL, ?string $upcoming = NULL): string {

		$h = '<div class="util-start util-brushed'.($upcoming === NULL ? '' : ' util-start-upcoming').'">';
			$h .= self::getBrushSeparator('top');
			if($upcoming !== NULL) {
				$h .= '<div class="util-start-stamp">';
					$h .= $upcoming;
				$h .= '</div>';
			}
			if($image) {
				$h .= '<div class="util-start-image">';
					$h .= $image;
				$h .= '</div>';
			}
			$h .= '<h2 class="util-start-title">';
				$h .= '<span class="util-start-icon">';
					$h .= $icon;
				$h .= '</span>';
				$h .= $title;
			$h .= '</h2>';
			$h .= '<div class="util-start-content">';
				$h .= $content;
			$h .= '</div>';
			if($buttons !== NULL) {
				$h .= '<div class="util-start-button">';
					$h .= $buttons;
				$h .= '</div>';
			}
			$h .= self::getBrushSeparator('bottom');
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les gains d'une fonctionnalité jamais nourrie, à concaténer à la phrase dans l'argument `content`
	 * de `getStart()` : ce que l'écran montrera une fois rempli, une tuile par gain, chacun
	 * `[pictogramme, titre, précision]`. Deux ou trois gains, les colonnes étant égales : un seul
	 * s'étire sur toute la bande, quatre passent sous la largeur lisible d'une tuile.
	 */
	public static function getStartGains(array $gains): string {

		$h = '<div class="util-block-title">'.s("Ce que vous y trouverez").'</div>';
		$h .= '<div class="util-start-gains">';

			foreach($gains as [$icon, $title, $text]) {

				$h .= '<div class="util-start-gain">';
					$h .= '<div class="util-icon util-icon-round util-start-gain-icon">'.\Asset::icon($icon).'</div>';
					$h .= '<div>';
						$h .= '<div class="util-start-gain-title">'.$title.'</div>';
						$h .= '<div class="util-start-gain-text">'.$text.'</div>';
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'affiche qui ouvre un écran sur une fonctionnalité, et dont chaque pièce est facultative sauf le titre. Tous les
	 * textes sont du HTML déjà encodé par l'appelant, qui ne pose aucune classe : la méthode décide seule de la forme.
	 *
	 * - `$word` : le mot du titre écrit en couleur, qui doit s'y trouver tel quel, ou une liste de mots, chacun écrit
	 *   en couleur à sa première occurrence dans le titre.
	 * - `$upcoming` : le contenu du cachet posé au-dessus du titre, un `<b>` et un `<small>` comme pour `getStart()`.
	 * - `$content` et `$buttons` : le texte, puis les gestes de l'écran.
	 * - `$friend` et `$companion` : des amis de main/main/static/image/friends, nommés par leur fichier. Le premier se pose
	 *   en grand, et tous deux en petit parmi les pétales semés autour. `$slate` prend leur place quand il est posé :
	 *   l'ardoise sombre, `['title' => …, 'subtitle' => …, 'rows' => [[libellé, valeur], …]]`.
	 * - `$pills` : des pastilles sous le contenu et le geste, chacune de la forme d'un outil de `$tools`, dont la phrase
	 *   n'est pas rendue. Elles se posent quel que soit `$toolsLayout` : au-dessus du socle de cartes avec `cards`,
	 *   suivies des pastilles de `$tools` dans le même groupe avec `pills`.
	 * - `$tools` : les outils que la fonctionnalité réunit, chacun `[pictogramme, titre, phrase, univers]`, le
	 *   pictogramme étant le nom d'une icône Bootstrap, sauf avec l'univers `partner`, où c'est le logo déjà rendu d'un
	 *   partenaire dans une pastille verte qui garde sa couleur, l'univers celui de sa pastille, sauf sur une page de structure sans univers, où toutes les pastilles prennent la
	 *   marque de l'affiche (`component.css`, util-start-home). `$toolsLayout` choisit leur forme, `pills` pour
	 *   leurs titres seuls sous le geste, `cards` pour le socle de cartes au bas de l'affiche, avec leur phrase. Le
	 *   socle ne porte que deux cartes au plus : au-delà, les outils passent en pastilles et leur phrase n'est pas rendue.
	 *   Une cinquième case facultative, l'URL, fait de la pastille un lien (`getStartPills()`), et de la carte un lien
	 *   entier, souvent vers une ancre de la page qui détaille l'outil.
	 * - `$pillsArrow` : à `FALSE`, les pastilles en lien ne portent pas leur flèche (`getStartPills()`).
	 * - `$offer` : le pied de l'offre qui ouvre la fonctionnalité, rendu sous un trait pointillé, avec ses six valeurs :
	 *   `['friend' => …, 'title' => …, 'text' => …, 'costs' => [offre => coût], 'url' => …, 'button' => …]`. Son ami
	 *   arrive en svg déjà rendu et non par son nom, parce que c'est le code qui connaît les offres qui le choisit. Le bouton du pied passe en contour quand l'écran a ses propres gestes. Sans eux, il reste
	 *   plein, et le pied monte sous le titre quand l'affiche est étroite. Un titre vide n'est pas rendu, la phrase
	 *   reste alors seule à côté de l'ami. Sans titre ni phrase, le pied n'a pas de tête quand l'ami est devant le nom.
	 *   Une septième valeur facultative, `'second' => ['url' => …, 'button' => …]`, pose un second geste à droite du
	 *   bouton, à sa taille, en contour. Avec `'primary' => TRUE` dans `second`, c'est lui qui est plein quand le pied
	 *   porte le seul geste de l'écran, et le bouton passe en contour : le pied ne porte jamais qu'un bouton plein, et
	 *   l'ordre ne change pas.
	 * - `$offerLast` : le pied reste au bas de l'affiche étroite même quand il porte le seul geste de l'écran.
	 * - `$offerFriendBesideName` : l'ami du pied quitte la phrase pour se poser devant le nom de l'offre, sur la
	 *   première ligne de coût.
	 * - `$offerSecondary` : le bouton du pied passe en contour même sans bouton propre à l'affiche, quand l'écran qui
	 *   la reçoit porte son geste principal ailleurs, comme un panneau dont la demande est au-dessus d'elle.
	 * - `$bounded` : l'affiche s'arrête à --start-poster-wide-width et se centre dans sa colonne, pour qu'un écran large
	 *   n'écarte pas le nom d'une offre de son prix. Elle s'arrête à --start-poster-preview-width quand `$below` porte un
	 *   exemple en deux moitiés côte à côte (util-offer-preview, à partir de 768 px).
	 * - `$friendAbove` : sur l'affiche étroite, l'ami passe au-dessus du titre, centré et en grand comme la tête d'un
	 *   sachet, au lieu de monter dans le coin, et le titre et le texte se centrent sous lui. Sans effet sur l'ardoise.
	 * - `$columns` : des offres côte à côte au pied de l'affiche, qui partagent leurs rangées. Chacune est
	 *   `['friend' => svg, 'name' => …, 'price' => …, 'chosen' => bool, 'action' => …, 'buttons' => …, 'text' => …,
	 *   'tools' => […], 'perch' => ami, 'ground' => ami]` : chaque offre est une carte, le prix en onglet sur son bord
	 *   haut, plein sur l'offre choisie, que cerne la teinte, et ni onglet ni `perch` quand le prix est vide ; `action`
	 *   le geste à droite du nom, qui passe dessous quand la place manque ; les boutons puis le texte sous le nom, chacun
	 *   facultatif ; les outils en cartes, comme `$tools` ; `perch` un ami posé à droite de l'onglet, `ground` un ami au
	 *   pied de la colonne, tous deux présents et vides quand la colonne n'en a pas.
	 * - `$flyer` : un ami qui vole à gauche de `$friend`, retiré de l'affiche étroite.
	 * - `$celebrate` : les graines `util-celebrate-bit` sortent une fois autour de `$friend`, pour un moment qui
	 *   n'arrive qu'une fois (un paiement confirmé).
	 * - `$art` : une illustration déjà rendue par l'appelant, comme le ticket figuré de l'import de ventes, posée à la
	 *   place de l'ami et de l'ardoise, qu'elle remplace tous deux.
	 *
	 * Un outil dont l'univers est `friend` porte un ami en svg déjà rendu à la place du pictogramme, et sa phrase peut
	 * être un tableau de paragraphes.
	 *
	 * - `$bare` : l'affiche sans son fond ni son titre, posée sur la page, pour un écran qui la reçoit en contenu
	 *   principal et dont la tête de page porte déjà le titre (`util-start-poster-bare`).
	 * - `$below` : une phrase d'appel courte au bas de l'affiche, en texte courant à l'encre atténuée
	 *   (`util-start-below`). Elle ferme le socle quand les outils sont en cartes, et se pose sinon sous le texte,
	 *   et sous l'ardoise ou l'illustration quand l'affiche est étroite. Rien n'est rendu quand elle est vide.
	 */
	public static function getStartPoster(
		string $title,
		string|array $word = '',
		string $content = '',
		string $buttons = '',
		string $upcoming = '',
		string $friend = '',
		string $companion = '',
		array $slate = [],
		string $art = '',
		array $pills = [],
		array $tools = [],
		string $toolsLayout = 'pills',
		array $offer = [],
		bool $bounded = FALSE,
		array $columns = [],
		string $flyer = '',
		bool $celebrate = FALSE,
		bool $offerLast = FALSE,
		bool $offerFriendBesideName = FALSE,
		bool $offerSecondary = FALSE,
		bool $friendAbove = FALSE,
		bool $bare = FALSE,
		string $below = '',
		bool $pillsArrow = TRUE
	): string {

		$offerFirst = ($offer !== [] and $buttons === '' and $offerLast === FALSE);
		$friendAbove = ($friendAbove and $slate === [] and $art === '' and $friend !== '');

		// Le socle ne pose jamais plus de deux cartes, et une troisième ne passe pas non plus au rang suivant (décidé le
		// 2026-11-16) : la pastille, qui s'écoule comme un mot, est la seule forme qui tient plus de deux outils.
		if(count($tools) > 2) {
			$toolsLayout = 'pills';
		}

		[$pills, $cards] = match($toolsLayout) {
			'pills' => [[...$pills, ...$tools], ''],
			'cards' => [$pills, self::getStartPosterCards($tools, $below)],
		};

		$h = '<div class="util-start-stage'.($bounded ? ' util-start-stage-bounded' : '').'">';
		$h .= '<div class="util-start-poster'.($offerFirst ? ' util-start-offer-first' : '').($friendAbove ? ' util-start-friend-above' : '').($bare ? ' util-start-poster-bare' : '').'">';

			if($bare === FALSE) {
				$h .= '<div class="util-start-head">';
					if($upcoming !== '') {
						$h .= '<div class="util-start-stamp">'.$upcoming.'</div>';
					}
					$h .= '<h2 class="util-start-title">'.self::getStartPosterTitle($title, $word).'</h2>';
				$h .= '</div>';
			}

			if($content !== '' or $buttons !== '' or $pills !== []) {

				$h .= '<div class="util-start-text">';
					if($content !== '') {
						$h .= '<div class="util-start-content">'.$content.'</div>';
					}
					if($buttons !== '') {
						$h .= '<div class="util-start-button">'.$buttons.'</div>';
					}
					$h .= self::getStartPills($pills, $pillsArrow);
				$h .= '</div>';

			}

			if($art !== '') {
				$h .= '<div class="util-start-art">'.$art.'</div>';
			} else if($slate !== []) {
				$h .= '<div class="util-start-art">'.self::getStartPosterSlate($slate).'</div>';
			} else if($friend !== '') {
				$h .= '<div class="util-start-art">'.self::getStartPosterFriend($friend, $companion).self::getStartPosterFlyer($flyer).($celebrate ? self::getCelebrateBits(6) : '').'</div>';
			}

			$h .= $cards;

			// La phrase d'appel ferme le socle des cartes quand il y en a un, et suit sinon le texte et l'ami ou l'ardoise.
			if($cards === '') {
				$h .= self::getStartPosterBelow($below);
			}

			if($offer !== []) {
				$h .= self::getStartPosterOffer($offer, ($buttons === '' and $offerSecondary === FALSE), $offerFriendBesideName);
			}

			if($columns !== []) {
				$h .= self::getStartPosterColumns($columns);
			}

		$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	private static function getStartPosterTitle(string $title, string|array $word): string {

		$words = array_filter((array)$word, fn(string $word): bool => $word !== '');

		// Les positions se lisent toutes sur le titre d'origine, pour qu'un mot ne se trouve jamais dans le balisage
		// posé autour d'un autre, puis le titre se réécrit de la fin vers le début, ce qui garde valables les
		// positions qui précèdent.
		$positions = [];

		foreach($words as $word) {

			$position = strpos($title, $word);

			if($position === FALSE) {
				throw new \Exception('Word "'.$word.'" missing from the title "'.$title.'"');
			}

			$positions[$position] = $word;

		}

		krsort($positions);

		foreach($positions as $position => $word) {
			$title = substr_replace($title, '<em class="util-start-word">'.$word.'</em>', $position, strlen($word));
		}

		return $title;

	}

	/**
	 * Les six pétales gardent leur ordre : chacun a sa place dans la feuille, par son rang. Les amis viennent après eux,
	 * le petit `$friend` septième et `$companion` huitième, puis `$friend` en grand.
	 */
	private static function getStartPosterFriend(string $friend, string $companion): string {

		$seeds = ['petale-lavande', 'feuille-vert-clair', 'petale-corail', 'graine-corail', 'petale-lavande-2', 'feuille-vert-clair-2', $friend];

		if($companion !== '') {
			$seeds[] = $companion;
		}

		$h = '';

		foreach($seeds as $seed) {
			$h .= \Asset::image('main', 'friends/'.$seed.'.svg', ['class' => 'util-start-seed', 'alt' => '']);
		}

		$h .= \Asset::image('main', 'friends/'.$friend.'.svg', ['class' => 'util-start-friend', 'alt' => '']);

		return $h;

	}

	// Le volant suit l'ami : les pétales se placent par leur rang (`.util-start-seed:nth-child()`), qu'un élément posé avant eux décalerait.
	private static function getStartPosterFlyer(string $flyer): string {

		if($flyer === '') {
			return '';
		}

		return \Asset::image('main', 'friends/'.$flyer.'.svg', ['class' => 'util-start-flyer', 'alt' => '']);

	}

	private static function getStartPosterSlate(array $slate): string {

		$rows = '';
		foreach($slate['rows'] as [$label, $value]) {
			$rows .= self::getRow('div', '<span>'.$label.'</span><span>'.$value.'</span>');
		}

		$h = '<div class="util-start-slate">';
			$h .= '<div class="util-start-slate-title">'.$slate['title'].'</div>';
			$h .= '<div class="util-start-slate-sub">'.$slate['subtitle'].'</div>';
			$h .= self::getRows($rows);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les pastilles de l'affiche, posées ailleurs qu'en affiche. `getStartPoster()` l'appelle aussi, pour que leur
	 * balisage n'ait qu'une source. Chaque pastille s'écrit comme un outil de l'affiche,
	 * `[pictogramme, titre, phrase, univers]`, et sa phrase n'est pas rendue. Une cinquième case facultative, l'URL,
	 * fait de la pastille un lien, que sa flèche annonce au repos. `$arrow` à `FALSE` la retire de toutes les pastilles
	 * de la rangée. La rangée ne pose aucune marge autour d'elle, c'est l'écran qui la place.
	 */
	public static function getStartPills(array $pills, bool $arrow = TRUE): string {

		if($pills === []) {
			return '';
		}

		$pills = array_map(fn(array $pill) => $pill + [4 => NULL], $pills);

		$h = '<div class="util-start-pills">';
			foreach($pills as [$icon, $title, , $domain, $url]) {
				if($url === NULL) {
					$h .= '<span class="util-start-pill">'.self::getStartPosterIcon($icon, $domain).$title.'</span>';
				} else {
					$h .= '<a '.attr('href', $url).' class="util-start-pill">'.self::getStartPosterIcon($icon, $domain).$title.($arrow ? '<span class="util-start-pill-arrow">'.\Asset::icon('arrow-right').'</span>' : '').'</a>';
				}
			}
		$h .= '</div>';

		return $h;

	}

	private static function getStartPosterCards(array $tools, string $below = ''): string {

		if($tools === []) {
			return '';
		}

		$h = '<div class="util-start-cards">';
			foreach(array_map(fn(array $tool) => $tool + [4 => NULL], $tools) as [$icon, $title, $text, $domain, $url]) {
				$h .= ($url === NULL) ? '<div class="util-start-card">' : '<a '.self::getStartCardLink($url).' class="util-start-card">';
					$h .= self::getStartPosterIcon($icon, $domain);
					$h .= '<div>';
						$h .= '<div class="util-start-card-title">'.$title.'</div>';
						foreach((array)$text as $paragraph) {
							$h .= '<p>'.$paragraph.'</p>';
						}
					$h .= '</div>';
				$h .= ($url === NULL) ? '</div>' : '</a>';
			}
			$h .= self::getStartPosterBelow($below);
		$h .= '</div>';

		return $h;

	}

	// Une ancre de la page défile jusqu'à son bloc : le `<base href>` des pages la ferait sinon partir vers l'accueil. Dans un attribut onclick, `qs()` seul serait celui du lien, qui ne cherche qu'en lui.
	private static function getStartCardLink(string $url): string {

		if(str_starts_with($url, '#')) {
			return attr('href', $url).' '.attr('onclick', 'event.preventDefault(); document.qs('.json_encode($url).', node => node.scrollIntoView({behavior: "smooth", block: "start"}))');
		}

		return attr('href', $url);

	}

	private static function getStartPosterBelow(string $below): string {

		if($below === '') {
			return '';
		}

		return '<div class="util-start-below">'.$below.'</div>';

	}

	/**
	 * Chaque colonne garde ses rangées dans le même ordre, pour que la grille les partage : l'onglet, le nom et son
	 * geste, les boutons et le texte, les cartes.
	 */
	private static function getStartPosterColumns(array $columns): string {

		$h = '<div class="util-start-columns">';

			foreach($columns as $column) {

				$classes = ['util-start-column'];

				if($column['chosen']) {
					$classes[] = 'util-start-column-chosen';
				}

				$h .= '<div class="'.implode(' ', $classes).'">';

					// La rangée reste même vide : la grille aligne les rangées des colonnes entre elles.
					$h .= '<div class="util-start-column-price">';
						if($column['price'] !== '') {
							$h .= '<span class="util-start-tab">'.$column['price'].self::getStartPosterPerch($column['perch']).'</span>';
						}
					$h .= '</div>';

					$h .= '<div class="util-start-column-head">';
						$h .= '<h3><span class="util-friend-inline">'.$column['friend'].'</span>'.$column['name'].'</h3>';
						$h .= $column['action'];
					$h .= '</div>';

					$h .= '<div class="util-start-column-actions">';
						if($column['buttons'] !== '') {
							$h .= '<div class="util-start-button">'.$column['buttons'].'</div>';
						}
						$h .= $column['text'];
					$h .= '</div>';

					$h .= self::getStartPosterCards($column['tools']);

					if($column['ground'] !== '') {
						$h .= \Asset::image('main', 'friends/'.$column['ground'].'.svg', ['class' => 'util-start-ground', 'alt' => '']);
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	private static function getStartPosterPerch(string $perch): string {

		if($perch === '') {
			return '';
		}

		return \Asset::image('main', 'friends/'.$perch.'.svg', ['class' => 'util-start-perch', 'alt' => '']);

	}

	private static function getStartPosterIcon(string $icon, string $domain): string {

		if($domain === 'friend') {
			return '<span class="util-icon util-icon-round util-start-card-friend">'.$icon.'</span>';
		}

		$class = match($domain) {
			'production' => 'util-icon-production',
			'commercialisation' => 'util-icon-commercialisation',
			'accounting' => 'util-icon-accounting',
			'proof' => 'util-icon-proof',
			'settings' => 'util-icon-settings',
			'amap' => 'util-icon-amap',
			'partner' => 'util-icon-partner',
		};

		// Bootstrap n'a pas les logos des partenaires : celui-là arrive déjà rendu.
		return '<span class="util-icon util-icon-round '.$class.'">'.($domain === 'partner' ? $icon : \Asset::icon($icon)).'</span>';

	}

	private static function getStartPosterOffer(array $offer, bool $alone, bool $friendBesideName): string {

		$offer += ['second' => NULL];

		$h = '<div class="util-start-offer">';
			// Une tête vide prendrait sa rangée et son écart dans la grille du pied.
			if($friendBesideName === FALSE or $offer['title'] !== '' or $offer['text'] !== '') {
				$h .= '<div class="util-start-offer-head">';
					if($friendBesideName === FALSE) {
						$h .= $offer['friend'];
					}
					$h .= '<div>';
						if($offer['title'] !== '') {
							$h .= '<div class="util-seed-name">'.$offer['title'].'</div>';
						}
						if($offer['text'] !== '') {
							$h .= '<p>'.$offer['text'].'</p>';
						}
					$h .= '</div>';
				$h .= '</div>';
			}
			$h .= '<div class="util-start-offer-costs">'.self::getOfferCosts($offer['costs'], $friendBesideName ? $offer['friend'] : '').'</div>';
			if($offer['second'] === NULL) {
				$h .= '<a '.attr('href', $offer['url']).' class="'.($alone ? 'btn btn-primary btn-lg' : 'btn btn-outline-primary').'">'.$offer['button'].'</a>';
			} else {
				// Un seul bouton plein, et seulement quand le pied porte le seul geste de l'écran : le second qui le prend laisse le premier en contour.
				$offer['second'] += ['primary' => FALSE];
				$size = ($alone ? ' btn-lg' : '');
				$h .= '<div class="util-start-offer-buttons">';
					$h .= '<a '.attr('href', $offer['url']).' class="btn '.(($alone and $offer['second']['primary'] === FALSE) ? 'btn-primary' : 'btn-outline-primary').$size.'">'.$offer['button'].'</a>';
					$h .= '<a '.attr('href', $offer['second']['url']).' class="btn '.(($alone and $offer['second']['primary']) ? 'btn-primary' : 'btn-outline-primary').$size.'">'.$offer['second']['button'].'</a>';
				$h .= '</div>';
			}
		$h .= '</div>';

		return $h;

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			default => NULL

		};


	}

}
?>
