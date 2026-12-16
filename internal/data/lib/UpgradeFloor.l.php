<?php
namespace data;

/**
 * Le témoin du plancher : un script qui ne s'installe pas. Les scripts retirés de `migration/` ne se
 * rejouent plus, si bien qu'une base plus ancienne qu'eux passerait la suite en silence, sans ce qu'ils
 * posaient. Son `check()` lit la dernière chose qu'ils ont posée : FALSE veut dire que la base est sous
 * le plancher, et `data/upgrade` s'arrête là, à blanc comme en jeu.
 */
abstract class UpgradeFloorLib extends UpgradeLib {

	const MESSAGE = 'base sous le plancher des scripts de migration : la base commune se recharge depuis le dump publié, la démonstration se reconstruit par structure/cron/demo';

	final public function run(): void {
		throw new \Exception(self::MESSAGE);
	}

}
?>
