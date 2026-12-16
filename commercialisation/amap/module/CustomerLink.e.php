<?php
namespace amap;

class CustomerLink extends CustomerLinkElement {

	/**
	 * La ligne relie un adhérent à sa fiche d'origine chez un producteur. Seul le bureau de l'AMAP la
	 * pose, depuis la liste des adhérents, et elle ne se lit que pour lui.
	 */
	public function canRead(): bool {

		$this->expects(['customer' => ['structure']]);
		return $this['customer']['structure']->canManage();

	}

}
?>
