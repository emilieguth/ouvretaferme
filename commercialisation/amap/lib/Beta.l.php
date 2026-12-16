<?php
namespace amap;

class BetaLib {

	/**
	 * Les comptes que l'essai ouvre en production, actifs, avec le nom d'AMAP de leur candidature
	 * (`amapName`, nul pour un compte ouvert sans candidature). La liste est lue sur la production
	 * quel que soit l'environnement : en dev, `getUsers()` ne rend personne, tout le monde y étant ouvert.
	 */
	public static function getOpeningRecipients(int $after = 0): \Collection {

		$cUser = \user\User::model()
			->select('id', 'firstName', 'lastName', 'email')
			->whereId('IN', AmapSetting::getUsers(ENV_PROD))
			->whereId('>', $after)
			->whereStatus(\user\User::ACTIVE)
			->sort('id')
			->getCollection();

		if($cUser->empty()) {
			return $cUser;
		}

		$cBetaAmap = \structure\BetaAmap::model()
			->select('user', 'amapName')
			->whereUser('IN', $cUser)
			->getCollection(NULL, NULL, 'user');

		foreach($cUser as $eUser) {
			$eUser['amapName'] = $cBetaAmap->offsetExists($eUser['id']) ? $cBetaAmap[$eUser['id']]['amapName'] : NULL;
		}

		return $cUser;

	}

}
?>
