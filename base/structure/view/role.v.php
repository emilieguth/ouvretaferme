<?php
new AdaptativeView('/ferme/{id}/roles', function($data, StructureTemplate $t) {

	$t->title = s("Rôles");
	$t->canonical = \structure\StructureUi::urlRole($data->eStructure);
	$t->homeNav = 'team';

	$t->mainTitle = \structure\HeaderUi::getTeam($data->eStructure, \structure\Member::ROLE);
	$t->package('main')->updateNavTeam($t->canonical);

	echo \structure\HeaderUi::getTeamTabs($data->eStructure, \structure\Member::ROLE);
	echo new \structure\RoleUi()->getManage($data->eStructure, $data->cRole, $data->rights);

});

new AdaptativeView('show', function($data, StructureTemplate $t) {

	$t->title = $data->eRole['name'];
	$t->homeNav = 'team';

	$t->mainTitle = new \structure\RoleUi()->getRoleTitle($data->eRole, $data->cMember);

	echo new \structure\RoleUi()->getRole($data->eRole, $data->rights);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \structure\RoleUi()->create($data->e, $data->rights);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \structure\RoleUi()->update($data->e, $data->rights);
});
?>
