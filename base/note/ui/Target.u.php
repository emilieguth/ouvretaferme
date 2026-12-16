<?php
namespace note;

/**
 * Ce qu'une note montre d'un objet auquel elle est rattachée. Chaque package qui apporte un type en
 * écrit la fille, `<package>\NoteTargetUi`, à côté de son `NoteTargetLib` (`NoteTargetSentinel`).
 *
 * Les méthodes reçoivent un `\Element` et non l'élément du package : une fille ne peut pas restreindre
 * le type d'un paramètre qu'elle redéfinit.
 */
abstract class TargetUi {

	/**
	 * La fille qui décrit un type. Le package des notes ne la nomme jamais : il l'appelle par cette
	 * classe, qui garantit les méthodes appelées.
	 *
	 * @return class-string<TargetUi>
	 */
	public static function getClass(string $targetType): string {
		return NoteSetting::resolve($targetType, 'NoteTargetUi');
	}

	/**
	 * La page du premier rattachement qui en a une, où la note se lit après son enregistrement.
	 */
	public static function getUrlByTargets(\Collection $cTarget): ?string {

		foreach($cTarget as $eTarget) {

			$url = self::getClass($eTarget['targetType'])::getUrl($eTarget['eElement']);

			if($url !== NULL) {
				return $url;
			}

		}

		return NULL;

	}

	/**
	 * Le nom de la famille dans l'omnibox, au singulier.
	 */
	abstract public static function getGroup(): string;

	abstract public static function getLabel(\Element $eElement): string;

	/**
	 * La vignette de l'objet, quand il en a une.
	 */
	public static function getIcon(\Element $eElement): ?string {
		return NULL;
	}

	/**
	 * Ce qui départage deux objets de même libellé dans l'omnibox.
	 */
	public static function getDetail(\Element $eElement): ?string {
		return NULL;
	}

	/**
	 * La page où se lit l'objet et ses notes, quand il en a une.
	 */
	public static function getUrl(\Element $eElement): ?string {
		return NULL;
	}

}
?>
