# shop

Complète le `CLAUDE.md` racine pour ce package. Claude Code ne le charge que lorsqu'une session lit
un fichier d'ici : il ne coûte rien aux sessions qui travaillent ailleurs.

## Le panier vit dans le navigateur

**L'étape panier (`/{fqn}/{date}/panier`) lit le stockage local, pas la vente en base.** Sans
`products=` dans l'adresse, `BasketLib::getProductsFromQuery()` (`lib/Basket.l.php:9`) rend `NULL`,
`BasketManage.loadSummary()` (`static/js/basket.js:21`) relit le stockage, et une référence de vente
présente d'un seul côté, adresse ou stockage, vide le panier. Seule la page de la date ouverte avec
`?reference=` l'amorce depuis la vente (`page/public.p.php:381`). `SaleLib::createForShop()` finit
sur l'adresse du paiement quand la boutique en a un (`lib/Sale.l.php:465`) : une vente restée en
`basket` se reprend sur `/paiement`, jamais sur `/panier`.

## Les thèmes

**Une classe d'état de `.shop-product*` se vérifie sur chaque feuille `static/css/design-*.css`.** Un
thème écrit `body[data-template~="shop-<thème>"] .shop-product-image`, plus spécifique que la règle
du composant (`commercialisation/catalog/static/css/offer.css`), et peut peindre ailleurs que sur
l'image (`.shop-product-decor`, `static/css/design-halo.css:259`). La correction se fait dans la
feuille du thème (`static/css/design-vintage.css:268`), sans `!important` ni `filter` sur
`.shop-product`, qui enfermerait le déroulant des ingrédients dans son contexte d'empilement. Le banc
d'audit (`page/audit.p.php`) ne le voit pas, il saute tout élément d'opacité inférieure à 0,5
(`static/js/audit.js:396`) : comparer `getComputedStyle()` de la carte et de sa voisine, thème par
thème.

**Aucune règle bornée au gabarit d'une boutique n'habille la barre d'une boutique servie sous un
autre hôte.** Elle est alors celle de l'hôte, rendue par lui (`ShopUi::getHostNav()`), et
`ShopTemplate::getTemplate()` pose `shop-hosted` sur le gabarit. Dans toute feuille du dépôt, une
règle bornée par `data-template~="shop…"`, à tout rang et imbriquée ou non, qui vise la barre
(`#root-nav`, `.root-nav-*`, `.nav-user`, `.nav-item`, `.nav-account`, `.base-nav-link`) l'écarte
par `:not([data-template~="shop-hosted"])` sur le body. Une règle de composant qui l'atteint sans la
nommer (`.btn-primary`) se borne sur l'élément visé par
`:where(:not(#root-nav *, .root-nav-dropdown, .root-nav-dropdown *))`, qui écarte aussi le menu du
compte ouvert. Le menu de la boutique se colle sous cette barre : tout bord haut qui le tient à
l'écran (`top`, `inset`, `inset-block`, `inset-block-start`) lit `--nav-main-sticked` (shop.css),
qui en porte la hauteur. Contrôle : `test/HostedNavSentinel.t.php`.
