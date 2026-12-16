<?php
namespace toolbox;

/**
 * Les outils de la Boite, qui ne sont pas un module : un outil est une valeur de
 * `ToolboxSetting::TOOLS`, et son usage une entrée de `Feature.hasToolbox`.
 */
class ToolLib {

	/**
	 * Les outils que la personne connectée a épinglés à son menu, dans l'ordre où elle les a épinglés :
	 * c'est celui du sous-menu. Ils se lisent sur sa ligne de membre, que chaque page charge déjà
	 * (`MemberLib::getOnline()`) : le menu n'ouvre aucune base pour eux.
	 *
	 * Un outil fermé depuis (`ToolboxSetting::isOpen()`) reste sur la ligne et ne se lit plus : il reviendra
	 * au menu si l'outil se rouvre.
	 *
	 * @return string[]
	 */
	public static function getFavorites(\structure\Structure $eStructure): array {

		return array_values(array_filter(
			$eStructure->getView('viewToolboxFavorites') ?? [],
			fn(string $tool) => ToolboxSetting::isOpen($eStructure, $tool)
		));

	}

	/**
	 * L'étoile d'un outil sur une liste d'outils épinglés : elle l'en retire s'il y était, et l'ajoute
	 * à la fin sinon.
	 *
	 * @param string[] $tools
	 * @return string[]
	 */
	public static function applyFavorite(array $tools, string $tool): array {

		if(in_array($tool, $tools, TRUE)) {
			return array_values(array_diff($tools, [$tool]));
		} else {
			return array_merge($tools, [$tool]);
		}

	}

	/**
	 * « Ne plus utiliser cet outil » (retour du 28/09) : l'outil retourne parmi ceux à
	 * essayer, gris, et ce qu'on y a saisi reste en base. Les favoris de chacun partent avec lui, sans
	 * quoi l'étoile, que `ToolUi::getStar()` garde à un favori, resterait sur un outil gris. Le
	 * prochain premier geste l'inscrit de nouveau.
	 *
	 * Les paniers font exception (01/10) : les quitter efface leur plan, c'est-à-dire leurs
	 * tailles, leurs semaines, leurs lignes et les réglages de chaque espèce, et c'est le moyen de
	 * repartir de zéro. Les produits composés déjà créés dans Vente restent : ils appartiennent aux
	 * ventes, et la référence que l'espèce portait vers un produit part avec l'espèce.
	 *
	 * Le carnet d'entretien et la consommation d'eau retirent leurs échéances du planning, et leurs
	 * rappels cessent : les crons ne parcourent que les structures qui ont inscrit l'outil.
	 */
	public static function forget(\structure\Structure $eStructure, string $tool): void {

		\structure\Member::model()->beginTransaction();

			\structure\FeatureLib::removeToolbox($eStructure, $tool);

			$field = \structure\Member::model()->field('viewToolboxFavorites');
			$value = \structure\Member::model()->format($tool);

			$cMember = \structure\Member::model()
				->select(['id', 'viewToolboxFavorites'])
				->whereStructure($eStructure)
				->where('JSON_CONTAINS('.$field.', JSON_QUOTE('.$value.')) = 1')
				->option('for-update')
				->getCollection();

			foreach($cMember as $eMember) {

				$eMember['viewToolboxFavorites'] = array_values(array_diff($eMember['viewToolboxFavorites'], [$tool]));

				\structure\MemberLib::update($eMember, ['viewToolboxFavorites']);

			}

			if($tool === ToolboxSetting::TOOL_BASKET) {

				$eCompositionPlan = CompositionPlanLib::getByStructure($eStructure);

				if($eCompositionPlan->notEmpty()) {
					CompositionPlanLib::delete($eCompositionPlan);
				}

			}

		\structure\Member::model()->commit();

		// Les échéances d'un outil oublié quittent le planning (`PlanningObserverLib::getDue()`)
		if(in_array($tool, [ToolboxSetting::TOOL_MAINTENANCE, ToolboxSetting::TOOL_WATER], TRUE)) {
			\planning\DueLib::refresh($eStructure, 'toolbox');
		}

		// La ligne de la personne connectée est gardée en mémoire par `MemberLib::getOnline()` pour toute
		// la requête : sans cela, le menu rendu après le retrait porterait encore l'outil.
		\structure\MemberLib::clearCache();

	}

}
?>
