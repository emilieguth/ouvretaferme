<?php
namespace learning;

/**
 * Les deux types que la leçon porte elle-même, que le moteur des blocs ne connaît que par leur nom
 * (`\block\BlockSetting::resolve()`).
 *
 * Le sommaire est une option de la page plutôt qu'un bloc du menu : l'éditeur le pose par un bouton,
 * une fois par leçon, au premier niveau (`BlockOwnerLib::getTypesPlaced()`), et l'auteur le place
 * ensuite où il veut, d'ordinaire après l'introduction. Il n'écrit dans `settings` que son chapô, sous
 * `lead`, facultatif, du texte simple sur un paragraphe, lu en tête de la bande, et sous `sections` s'il
 * montre la liste des Sections qui le suivent, calculée à la lecture (`LessonLib::fillReader()`), oui par
 * défaut. Ses blocs, des contenus, forment la colonne posée à côté. Le retirer emporte ses blocs, comme
 * tout conteneur.
 *
 * La vidéo à venir n'existe que dans le sommaire (`getChildrenExtra()`) : la place d'une vidéo que
 * l'équipe n'a pas encore tournée, son numéro dans `title` (« Vidéo 3.1 »), sa durée prévue dans
 * `settings`, sous `minutes`. Le bloc Vidéo ne la remplace pas : il exige une adresse. Quand la vidéo
 * existe, l'auteur pose un bloc Vidéo à sa place.
 */
class BlockTypeLib {

	const SUMMARY = 'learning-summary';
	const VIDEO_SOON = 'learning-video-soon';

	// La durée prévue d'une vidéo à venir, en minutes : au-delà de trois heures, ce ne peut être qu'une
	// faute de saisie pour la vidéo d'une partie de formation.
	const VIDEO_SOON_MINUTES_MAX = 180;

	// Le chapô du sommaire : un paragraphe qui présente la partie, pas un texte de leçon.
	const SUMMARY_LEAD_LIMIT = 400;

	public static function getProperties(string $type): array {

		return match($type) {
			self::SUMMARY => ['settings'],
			self::VIDEO_SOON => ['title', 'settings'],
		};

	}

	public static function getPropertiesCreate(string $type): array {
		return self::getProperties($type);
	}

	public static function getPropertiesRequired(string $type): array {

		return match($type) {
			self::SUMMARY => [],
			self::VIDEO_SOON => ['title'],
		};

	}

	public static function getChildren(string $type): array {

		return match($type) {
			self::SUMMARY, self::VIDEO_SOON => [],
		};

	}

	public static function getChildrenMax(string $type): ?int {

		return match($type) {
			self::SUMMARY, self::VIDEO_SOON => NULL,
		};

	}

	public static function isContainer(string $type): bool {

		return match($type) {
			self::SUMMARY => TRUE,
			self::VIDEO_SOON => FALSE,
		};

	}

	public static function getChildrenScope(string $type): ?string {

		return match($type) {
			self::SUMMARY => \block\BlockTypeLib::CONTENTS,
			self::VIDEO_SOON => NULL,
		};

	}

	public static function getChildrenExtra(string $type): array {

		return match($type) {
			self::SUMMARY => [self::VIDEO_SOON],
			self::VIDEO_SOON => [],
		};

	}

	public static function getVariants(string $type): array {

		return match($type) {
			self::SUMMARY, self::VIDEO_SOON => [],
		};

	}

	public static function isVariantFixed(string $type): bool {

		return match($type) {
			self::SUMMARY, self::VIDEO_SOON => FALSE,
		};

	}

	public static function getVariantUnique(string $type): ?string {

		return match($type) {
			self::SUMMARY, self::VIDEO_SOON => NULL,
		};

	}

	public static function getDefaultSettings(string $type, ?string $variant = NULL): array {

		return match($type) {
			self::SUMMARY => ['lead' => NULL, 'sections' => TRUE],
			self::VIDEO_SOON => ['minutes' => NULL],
		};

	}

	/**
	 * Ni l'un ni l'autre n'a de texte : aucune figure n'y entre.
	 */
	public static function getEditorOptions(string $type, string $owner): array {

		return match($type) {
			self::SUMMARY, self::VIDEO_SOON => ['acceptFigure' => FALSE],
		};

	}

	/**
	 * Le chapô du sommaire arrive du champ `settings[lead]`, une chaîne, vide quand l'auteur n'en donne
	 * pas, ou absent du réglage posté par l'API et du sommaire que l'éditeur pose : du texte sur un
	 * paragraphe, de `SUMMARY_LEAD_LIMIT` caractères au plus, ou rien. Le choix de montrer la liste des
	 * sections arrive du champ `settings[sections]`, `1` ou `0`, ou de l'API, un booléen ou absent. La durée d'une vidéo à venir arrive
	 * du champ `settings[minutes]`, une chaîne, vide quand l'auteur n'en donne pas, ou absent du réglage
	 * posté par l'API : un nombre entier de minutes, de 1 à `VIDEO_SOON_MINUTES_MAX`, ou rien. Rien
	 * d'autre de ce qui est posté n'est gardé.
	 */
	public static function castSettings(\block\Block $eBlock, mixed &$settings, string $wrapper): bool {

		return match($eBlock['type']) {
			self::SUMMARY => self::castSummary($settings),
			self::VIDEO_SOON => self::castVideoSoon($settings),
		};

	}

	private static function castSummary(mixed &$settings): bool {

		if(is_array($settings) === FALSE) {
			return FALSE;
		}

		// Un client de l'API qui ne donne pas de chapô n'envoie pas la clé : c'est l'absence de chapô.
		$lead = $settings['lead'] ?? NULL;

		if($lead !== NULL and is_string($lead) === FALSE) {
			return FALSE;
		}

		if($lead !== NULL) {

			$lead = preg_replace('/\s+/u', ' ', $lead);

			// Une chaîne qui n'est pas de l'UTF-8 ne se lit pas : refusée, plutôt qu'effacée sans le dire.
			if($lead === NULL) {
				return FALSE;
			}

			$lead = trim($lead);

		}

		if($lead === '') {
			$lead = NULL;
		}

		if($lead !== NULL and mb_strlen($lead) > self::SUMMARY_LEAD_LIMIT) {
			return FALSE;
		}

		// La case de l'éditeur poste `1`, et le champ caché qui la précède `0` quand elle n'est pas cochée.
		// Sans la clé, celle d'un sommaire que pose l'éditeur ou qu'un client de l'API crée sans la donner, la
		// liste se montre ; une modification par l'API qui ne la donne pas garde celle de la base
		// (`Block_0_1beta::convertProperties()`). `null` n'est pas un choix : refusé, comme toute autre valeur.
		$sections = match(array_key_exists('sections', $settings) ? $settings['sections'] : TRUE) {
			TRUE, 1, '1' => TRUE,
			FALSE, 0, '0' => FALSE,
			default => NULL
		};

		if($sections === NULL) {
			return FALSE;
		}

		$settings = ['lead' => $lead, 'sections' => $sections];

		return TRUE;

	}

	private static function castVideoSoon(mixed &$settings): bool {

		if(is_array($settings) === FALSE) {
			return FALSE;
		}

		// Un client de l'API qui ne donne pas de durée n'envoie pas la clé : c'est l'absence de durée.
		$minutes = $settings['minutes'] ?? NULL;

		if($minutes === NULL or $minutes === '') {
			$settings = ['minutes' => NULL];
			return TRUE;
		}

		if(is_int($minutes)) {
			$minutes = (string)$minutes;
		}

		if(
			is_string($minutes) === FALSE or
			preg_match('/^[0-9]{1,3}$/', $minutes) !== 1 or
			(int)$minutes < 1 or
			(int)$minutes > self::VIDEO_SOON_MINUTES_MAX
		) {
			return FALSE;
		}

		$settings = ['minutes' => (int)$minutes];

		return TRUE;

	}

	/**
	 * Le sommaire a toujours quelque chose à montrer, la liste des sections qui le suivent ; la vidéo à
	 * venir, son numéro, qu'elle exige.
	 */
	public static function isEmpty(\block\Block $eBlock): bool {

		return match($eBlock['type']) {
			self::SUMMARY => FALSE,
			self::VIDEO_SOON => ($eBlock['title'] === NULL),
		};

	}

}
?>
