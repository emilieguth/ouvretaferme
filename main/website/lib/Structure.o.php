<?php
namespace website;

class StructureObserverLib {

	public static function closeStructure(\structure\Structure $eStructure) {

		// Une AMAP fermée garde sa boutique et ce qui court (`shop\StructureObserverLib`) : son site garde
		// son domaine, où le widget dit qu'elle est fermée, jusqu'à sa fin (`amap\CloseLib::finish()`).
		if($eStructure->isAmap()) {
			return;
		}

		WebsiteLib::deleteDomainByStructure($eStructure);

	}

}
?>
