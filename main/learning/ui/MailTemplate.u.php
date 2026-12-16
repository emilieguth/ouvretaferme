<?php
namespace learning;

/**
 * Le titre et le texte qu'un réseau ou un groupe écrit pour un e-mail de formation (`base/mail`), mis
 * en forme sur les valeurs que l'e-mail déclare : chaque `@nom` remplacé par sa valeur, déjà encodée
 * pour le HTML. Le package qui porte la personnalisation est fermé ; la mise en forme, elle, part avec
 * l'e-mail, dans la version publique comme ailleurs.
 */
class MailTemplateUi {

	use \Notifiable;

	/**
	 * Ce qui suit le bouton d'un geste qui envoie un e-mail (`$mail`, le titre et le HTML de celui
	 * qui partira, vide quand le geste n'écrit à personne) : un titre, « Personnaliser l'e-mail »
	 * (`getCustomizeButton()`) et « Envoyer un e-mail de test » (`getTestButton()`), puis l'e-mail,
	 * précédé de `$note` quand un autre e-mail peut partir à sa place. `$title` remplace « L'e-mail
	 * envoyé » là où le panneau n'envoie pas encore : celui de l'annonce d'un réseau.
	 *
	 * L'aperçu vient de `base/mail`, par l'observateur `getMailExample` : sans lui, la version
	 * publique envoie l'e-mail du code et n'en montre rien, et le test se range à côté du bouton du
	 * geste (`hasPreview()`), seule façon d'y voir l'e-mail avant l'envoi.
	 */
	public static function getSend(string $customize, string $test, array $mail, string $note = '', ?string $title = NULL): string {

		if(self::hasPreview($mail) === FALSE) {
			return '';
		}

		[$title, , $html] = $mail;

		$h = \main\DesignUi::getTitle('h3', ($title ?? s("L'e-mail envoyé")), '<div>'.$customize.$test.'</div>', 'mt-3');
		$h .= $note;
		$h .= self::notify('getMailExample', $title, $html)[0];

		return $h;

	}

	public static function hasPreview(array $mail): bool {

		return (
			$mail !== [] and
			\structure\StructureSetting::hasMailPackage()
		);

	}

	/**
	 * Le lien du panneau de personnalisation, que `base/mail` rend, sur l'élément d'où l'on vient
	 * (`$example`). Personnaliser un e-mail est un geste des gérants (`Structure::canManage()`), que
	 * le panneau de `base/mail` exige aussi ; l'aperçu et le test sont à toute l'équipe.
	 */
	public static function getCustomizeButton(\structure\Structure $eStructure, string $type, int $example): string {

		if(
			\structure\StructureSetting::hasMailPackage() === FALSE or
			$eStructure->canManage() === FALSE or
			$eStructure->isCommunity() === FALSE
		) {
			return '';
		}

		$url = self::notify('getCustomizeUrl', $eStructure, $type, $example)[0];

		return '<a href="'.$url.'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Personnaliser l'e-mail").'</a> ';

	}

	/**
	 * L'e-mail de test part à qui le demande, jamais à une adresse postée : la route ne lit que
	 * l'élément et le type d'e-mail (`$post`).
	 */
	public static function getTestButton(string $url, array $post): string {

		$h = '<a data-ajax="'.$url.'"';

		foreach($post as $name => $value) {
			$h .= ' '.attr('post-'.$name, (string)$value);
		}

		$h .= ' class="btn btn-outline-primary" data-waiter>'.\Asset::icon('envelope').' '.s("Envoyer un e-mail de test").'</a>';

		return $h;

	}

	/**
	 * Le titre et le texte que le réseau écrit sur un e-mail dont le code garde le reste : le texte
	 * passe sous le haut de l'e-mail, avant ce que le code y écrit (`$content`), et un titre qui cite
	 * une valeur vide laisse celui du code (`$title`).
	 *
	 * @return array{0: string, 1: string} le titre et le contenu
	 */
	public static function applyTemplate(array $values, ?string $subject, string $template, string $title, string $content): array {

		if($subject !== NULL) {
			$title = self::getSubject($subject, $values, $title);
		}

		$paragraphs = implode('', array_map(fn(string $paragraph) => '<p>'.$paragraph.'</p>', self::getParagraphs($template, $values)));

		return [$title, $paragraphs.$content];

	}

	/**
	 * Un titre ne se retire pas comme un paragraphe : s'il cite une valeur vide, le titre du code le remplace.
	 */
	public static function getSubject(string $subject, array $values, string $titleDefault): string {

		[$content, $hasEmpty] = self::convertVariables(encode($subject), $values);

		if($hasEmpty) {
			return $titleDefault;
		}

		$title = \main\MailStructureUi::toText($content);

		// Un en-tête de courriel tient sur une ligne, et une valeur peut en porter plusieurs.
		return trim(preg_replace('/\s*\R\s*/u', ' ', $title));

	}

	/**
	 * Les paragraphes du texte, séparés par une ligne vide. Un paragraphe qui cite une valeur vide ne
	 * part pas : « @dossier porte le programme » se lirait amputé sur une date sans dossier.
	 */
	public static function getParagraphs(?string $template, array $values): array {

		if($template === NULL) {
			return [];
		}

		$paragraphs = [];

		foreach(preg_split('/\R\s*\R/u', trim(encode($template))) as $paragraph) {

			[$content, $hasEmpty] = self::convertVariables($paragraph, $values);

			if($hasEmpty === FALSE and $content !== '') {
				$paragraphs[] = preg_replace('/\R/u', '<br/>', $content);
			}

		}

		return $paragraphs;

	}

	/**
	 * En un seul passage, sur le modèle encodé : une valeur posée ne se relit pas, et `@fin` qu'une valeur
	 * contient reste écrit. Le @ d'une adresse e-mail n'est pas une variable, d'où le refus de ce qui peut
	 * le précéder, et une adresse web devient un lien. L'alternative de droite passe la première sur une
	 * adresse, dont le @ n'est donc jamais lu. Elle s'arrête aux guillemets et chevrons encodés, sans quoi
	 * ils entreraient dans le lien, et rend hors du lien la ponctuation qui la suit dans la phrase.
	 *
	 * @return array{0: string, 1: bool} le contenu, et si une variable citée est vide
	 */
	public static function convertVariables(string $encoded, array $values): array {

		$hasEmpty = FALSE;

		$content = preg_replace_callback(
			'/(?<![\p{L}\p{N}._+\-])@(\p{L}+)(?![\p{L}\p{N}])|https?:\/\/(?:[^\s&]++|&(?!(?:quot|lt|gt|#0?39);))++/iu',
			function(array $match) use($values, &$hasEmpty): string {

				if(array_key_exists(1, $match) === FALSE) {

					$url = rtrim(decode($match[0]), '.,;:!?)');
					$tail = substr(decode($match[0]), strlen($url));

					return \main\MailSoftwareUi::linkTag($url).encode($url).'</a>'.encode($tail);

				}

				$name = mb_strtolower($match[1]);

				if(array_key_exists($name, $values) === FALSE) {
					return $match[0];
				}

				if($values[$name] === '') {
					$hasEmpty = TRUE;
				}

				return $values[$name];

			},
			$encoded
		);

		return [$content, $hasEmpty];

	}

}
?>
