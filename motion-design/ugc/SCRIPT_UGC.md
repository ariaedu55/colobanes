# Pub UGC Colobanes — « Le mini ventilateur à 5 000 F »

**Format** : 9:16, environ 32 s, style vidéo réaction TikTok / Reels
**Présentatrice** : personnage créé par IA (`presentatrice.png`)
**Produit** : Mini ventilateur, 5 000 FCFA, vu dans les Nouveautés de l'appli (`produit-mini-ventilateur.png`, `ecran-nouveautes.png`)

> **Transparence** : la présentatrice est un personnage fictif. La vidéo affiche en permanence
> « Publicité · personnage créé par IA », et la publication doit être marquée comme partenariat ou contenu sponsorisé.
> Le texte ne décrit que ce que l'appli permet vraiment : ajouter au panier, choisir la livraison ou le retrait,
> discuter avec le vendeur, négocier sur les articles négociables.

---

## Plans, texte et voix

| # | Durée | Ce qu'on voit | Voix FR | Voix wolof |
|---|-------|---------------|---------|------------|
| 1 | 0–3 s | **Accroche, réaction.** Elle regarde son téléphone, ouvre grand les yeux, se tourne vers la caméra. Texte à l'écran : **5 000 F ?!** | « Attendez… cinq mille francs ?! Je vous montre. » | « Xaaral… juróomi junni rekk ?! Ma won leen. » |
| 2 | 3–8 s | Elle tourne l'écran vers la caméra → **capture de l'appli** (Nouveautés, zoom sur le mini ventilateur). | « J'étais sur Colobanes, le marché en ligne, et je tombe sur ce mini ventilateur. » | « Damaa nekkoon ci Colobanes, marché en ligne bi, ma gis mini ventilateur bii. » |
| 3 | 8–14 s | Elle ouvre le carton Colobanes et **sort le ventilateur violet**. | « J'ai cliqué sur Ajouter, j'ai choisi la livraison… et voilà, il est arrivé chez moi. » | « Ma bës ci Ajouter, tànn livraison… te mu agsi ba ci sama kër. » |
| 4 | 14–20 s | Elle **allume le ventilateur** près de son visage, ses tresses bougent, elle rit. | « Avec la chaleur qu'il fait… franchement, ça change tout ! » | « Ak tàngoor bi… dëgg-dëgg, dafa soppi lépp ! » |
| 5 | 20–26 s | **Captures** : finaliser la commande (retrait ou livraison), puis négociation (« Faire une offre »). | « Et le mieux : on discute avec le vendeur, et sur certains articles, on peut même négocier le prix. » | « Li gën : mën nga waxtaan ak jaaykat bi, te ci yenn produit yi, mën nga waxaale njëg ji. » |
| 6 | 26–32 s | **Appel à l'action** face caméra, ventilateur en main. Fin : logo, App Store, Google Play, colobanes.com. | « Téléchargez Colobanes sur l'App Store ou Google Play. Le lien est en bio ! » | « Yebbil Colobanes ci App Store walla Google Play. Lien bi mu ngi ci bio bi ! » |

**Voix** : voix féminine jeune, chaleureuse et spontanée (ton « je raconte à mes copines »), débit naturel avec de petites hésitations.
**Le wolof doit être relu par une personne qui le parle avant diffusion.**

---

## Prompts pour le générateur vidéo (image → vidéo)

Image de départ pour chaque plan : `presentatrice.png`. Référence produit : `produit-mini-ventilateur.png`.
Style commun à ajouter à chaque prompt :
`vertical 9:16, handheld smartphone selfie footage, natural indoor daylight, cozy living room, authentic UGC TikTok style, slight camera shake, same woman, same yellow shirt, same braids, photorealistic`

1. **Réaction** — `The woman sitting on the floor looks at her phone, her eyes widen in happy surprise, she gasps and turns her face toward the camera, excited expression, speaking to the camera.`
2. **Montre l'écran** — `She turns her smartphone screen toward the camera to show it, smiling and talking, pointing at the screen with her finger.`
3. **Déballage** — `She reaches into the cardboard box next to her and pulls out a small purple handheld USB fan (see reference image), holds it up to the camera proudly, smiling.`
4. **Ventilateur allumé** — `She switches on the small purple handheld fan and holds it close to her face, the breeze moves her braids, she closes her eyes, laughs with relief.`
5. *(pas de génération : captures de l'appli montées par-dessus, voix off)*
6. **Appel à l'action** — `Holding the purple fan, she looks straight into the camera, smiles and talks enthusiastically, then points down toward the bottom of the screen.`

Pour les plans 1, 2, 3 et 6, elle parle face caméra : il faut un modèle qui **synchronise les lèvres** sur la voix (avatar parlant / lip-sync), sinon garder la voix en off pendant qu'elle réagit.

---

## Montage (déjà prêt dans `motion-design/pub-video`, composition `UgcFR` / `UgcWO`)

- Coupes sèches façon UGC, léger zoom à chaque coupe.
- Sous-titres gros, blancs, contour noir, mot clé en orange.
- Captures de l'appli en incrustation (carte arrondie qui « pop »).
- Bandeau permanent en haut : **Publicité · personnage créé par IA**.
- Fin : logo Colobanes, App Store, Google Play, colobanes.com.
- Les plans vidéo se déposent dans `pub-video/public/ugc/plan1.mp4` … `plan6.mp4`. Tant qu'un plan manque, la photo est utilisée avec un mouvement de caméra.
