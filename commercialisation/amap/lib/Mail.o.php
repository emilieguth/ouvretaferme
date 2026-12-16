<?php
namespace amap;

class MailObserverLib {

	public static function getCustomizeTypes(): array {
		return MembershipLib::getCustomizeTypes() + RemindLib::getCustomizeTypes();
	}

}
?>
