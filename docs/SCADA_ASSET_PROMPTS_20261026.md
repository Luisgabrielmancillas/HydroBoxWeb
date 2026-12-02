# Recursos transparentes del SCADA — 26 de octubre de 2026

Se regeneraron once componentes con la herramienta integrada imagegen y `transparent_background=true`. Se utilizaron los recortes originales como referencia, salvo el depósito, creado de nuevo a partir de su descripción. Los tres PNG de cámara, Jetson y Arduino se conservaron.

Los PNG RGBA generados se empaquetaron como WebP dentro de los SVG existentes, conservando sus viewBox y rutas. La codificación mantiene exactamente el canal alfa del PNG generado; no se aplicaron máscaras ni eliminación manual de fondo. Son ilustraciones de interfaz, no planos de fabricación ni evidencia de hardware conectado.

Los originales y la verificación de alfa quedan en el artefacto local privado `.artifacts/scada-cleanup-20261026/`. Las imágenes publicadas están en las rutas indicadas debajo. Los prompts reproducen las instrucciones finales enviadas al generador; el servicio puede producir variaciones.

## fan

**Archivo:** `public/images/scada-modern/fan.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction. Edit target: the attached small black and metallic square ventilation fan used as an engineering SCADA component icon. Remove ALL white background and white fringe/halo, including the corners outside the square housing and gaps around blades. Reconstruct clean precise antialiased edges where the old white removal damaged them. Preserve exactly the front-facing square fan housing, seven blades and central hub, orientation, proportions and recognizable metallic highlights. Keep legitimate silver/white metal blade highlights, do not erase the blades. Output one centered isolated fan, tightly framed with a small transparent margin, crisp realistic product rendering suitable for a dark navy AND a white interface. TRUE alpha transparency, no floor, no backdrop, no checkerboard painted into pixels, no cast shadow, no glow, no white matte, no added text. The image is a production website asset, not a scene.
```

## lamp

**Archivo:** `public/images/scada-modern/lamp.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction / precise-object-edit. Edit target is the attached SCADA component. Rebuild a clean, high-quality realistic engineering product cutout of a horizontal suspended horticultural LED lamp, seen from the same slightly low front angle, dark gray metal body, suspension wires and restrained pink LED emitters. Preserve its long horizontal silhouette and cable attachment positions. Remove the reference's pale grid, stray UI fragments and partial labels below the lamp. No light cone or background glow outside the lamp. Preserve identity, colors, relative proportions and orientation so it fits the existing system diagram. It must fill the image with a very small transparent margin, no clipped parts. TRUE alpha background transparency including internal empty gaps. Remove all old white/light-gray matte, soft white halo, stray white lines, background grid and scene remnants; do not remove legitimate white or silver object surfaces. No checkerboard, no text added, no caption, no cast shadow, no white outline, no glow along the outline. Suitable for both a dark navy and a white interface. One isolated component only.
```

## nft-rack

**Archivo:** `public/images/scada-modern/nft-rack.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction / precise-object-edit. Edit target is the attached SCADA component. Rebuild a clean, high-quality realistic engineering product cutout of the complete NFT hydroponic growing rack with six parallel white channels, green lettuce plants, gray metal stand and legs, and blue water inlet/outlet pipes at its left and right sides. Preserve exactly this front three-quarter perspective, overall proportions, plant arrangement and connection locations. Do not add a tank or any other equipment. Keep the full legs and all white channel surfaces; remove only the background and dirty fringe between/under/around the rack, including the gaps between legs. Preserve identity, colors, relative proportions and orientation so it fits the existing system diagram. It must fill the image with a very small transparent margin, no clipped parts. TRUE alpha background transparency including internal empty gaps. Remove all old white/light-gray matte, soft white halo, stray white lines, background grid and scene remnants; do not remove legitimate white or silver object surfaces. No checkerboard, no text added, no caption, no cast shadow, no white outline, no glow along the outline. Suitable for both a dark navy and a white interface. One isolated component only.
```

## reservoir

**Archivo:** `public/images/scada-modern/reservoir.svg`

**Modo:** generación nueva; fondo transparente.

```text
Use case: product-mockup. Generate a BRAND NEW clean 3D engineering SCADA component icon, not a photograph or a white-background extraction. Subject: a front-facing rectangular hydroponic reservoir with rounded corners, a brushed silver gray rim at the top and thin gray support posts at the sides. Clear tinted acrylic tank, half full of smooth translucent light-blue water. A compact dark-blue water pump with a black front sits at the bottom center; one gray vertical outlet tube rises from its top. A narrow blue tube and black/yellow float level sensor hang at the right. Two pipe connections project just above the lid at about 65% and 85% width. The background must be TRUE ALPHA TRANSPARENCY. The clear empty upper interior of the tank must also be smoothly uniformly transparent so a navy background shows through it, with only restrained glass edge highlights. Use crisp precise smooth object contours and simple clean materials, no grain, no cloudy white areas, no fog or white matte, no glows, no neon colors, no specks, no holes with rough edges. No floor, no cast shadow, no backdrop, no text. Complete reservoir centered, generous width to height around 1.45:1, minimal transparent margin. Realistic yet clean technical 3D render suitable for small dashboard use. Keep the blue water a coherent semitransparent volume without irregular transparency patches.
```

## peristaltic-fg

**Archivo:** `public/images/scada-modern/peristaltic-fg.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction. Edit target: the attached small peristaltic dosing pump. Reconstruct one crisp realistic SCADA equipment cutout: compact silver motor/body, transparent round front dosing head with blue/cyan rotor/cover, short tubing ports extending left and right. Preserve the front-facing orientation, silhouette and the height of the side tubing ports from the reference so existing diagram tubes can connect. Remove all remnants of the pale grid/white background, especially the detached horizontal white bars above and below, and all white fringe. Keep real silver fasteners and white/silver body surfaces. The complete single pump should fill the frame with just a tiny transparent margin, no cropped parts, no separate objects. TRUE alpha transparency outside and in empty gaps; no checkerboard, no background panel, no floor, no shadow, no text or labels, no white matte or glow. Professional product icon usable on both dark navy and white backgrounds.
```

## peristaltic-fb

**Archivo:** `public/images/scada-modern/peristaltic-fb.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction. Edit target: the attached small peristaltic dosing pump. Reconstruct one crisp realistic SCADA equipment cutout: compact silver motor/body, transparent round front dosing head with coral red/pink rotor/cover, short tubing ports extending left and right. Preserve the front-facing orientation, silhouette and the height of the side tubing ports from the reference so existing diagram tubes can connect. Remove all remnants of the pale grid/white background, especially the detached horizontal white bars above and below, and all white fringe. Keep real silver fasteners and white/silver body surfaces. The complete single pump should fill the frame with just a tiny transparent margin, no cropped parts, no separate objects. TRUE alpha transparency outside and in empty gaps; no checkerboard, no background panel, no floor, no shadow, no text or labels, no white matte or glow. Professional product icon usable on both dark navy and white backgrounds.
```

## peristaltic-fm

**Archivo:** `public/images/scada-modern/peristaltic-fm.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction. Edit target: the attached small peristaltic dosing pump. Reconstruct one crisp realistic SCADA equipment cutout: compact silver motor/body, transparent round front dosing head with purple/violet rotor/cover, short tubing ports extending left and right. Preserve the front-facing orientation, silhouette and the height of the side tubing ports from the reference so existing diagram tubes can connect. Remove all remnants of the pale grid/white background, especially the detached horizontal white bars above and below, and all white fringe. Keep real silver fasteners and white/silver body surfaces. The complete single pump should fill the frame with just a tiny transparent margin, no cropped parts, no separate objects. TRUE alpha transparency outside and in empty gaps; no checkerboard, no background panel, no floor, no shadow, no text or labels, no white matte or glow. Professional product icon usable on both dark navy and white backgrounds.
```

## tank-fg

**Archivo:** `public/images/scada-modern/tank-fg.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction. Edit target: the attached SCADA equipment image. Produce one cleaned realistic product cutout of a small upright cylindrical nutrient container with a light silver/white screw cap and rim, translucent light green body, and the exact black front letters "FG". Preserve the original front or front-three-quarter perspective, colors, silhouette and proportions, filling the frame with a very small transparent margin. Rebuild smooth precise edges and remove all old white/pale-gray/blue background and fuzzy white halo. Keep legitimate white/silver surfaces on the object. TRUE alpha background transparency, no painted checkerboard, no floor, no cast shadow, no extra object, no caption, no added labels other than the exact letters requested. Crisp edges suitable on dark navy and white dashboard backgrounds.
```

## tank-fb

**Archivo:** `public/images/scada-modern/tank-fb.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction. Edit target: the attached SCADA equipment image. Produce one cleaned realistic product cutout of a small upright cylindrical nutrient container with a light silver/white screw cap and rim, translucent pink/coral body, and the exact black front letters "FB". Preserve the original front or front-three-quarter perspective, colors, silhouette and proportions, filling the frame with a very small transparent margin. Rebuild smooth precise edges and remove all old white/pale-gray/blue background and fuzzy white halo. Keep legitimate white/silver surfaces on the object. TRUE alpha background transparency, no painted checkerboard, no floor, no cast shadow, no extra object, no caption, no added labels other than the exact letters requested. Crisp edges suitable on dark navy and white dashboard backgrounds.
```

## tank-fm

**Archivo:** `public/images/scada-modern/tank-fm.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction. Edit target: the attached SCADA equipment image. Produce one cleaned realistic product cutout of a small upright cylindrical nutrient container with a light silver/white screw cap and rim, translucent lavender/purple body, and the exact black front letters "FM". Preserve the original front or front-three-quarter perspective, colors, silhouette and proportions, filling the frame with a very small transparent margin. Rebuild smooth precise edges and remove all old white/pale-gray/blue background and fuzzy white halo. Keep legitimate white/silver surfaces on the object. TRUE alpha background transparency, no painted checkerboard, no floor, no cast shadow, no extra object, no caption, no added labels other than the exact letters requested. Crisp edges suitable on dark navy and white dashboard backgrounds.
```

## water-pump

**Archivo:** `public/images/scada-modern/water-pump.svg`

**Modo:** edición de imagen de referencia; fondo transparente.

```text
Use case: background-extraction. Edit target: the attached SCADA equipment image. Produce one cleaned realistic product cutout of a compact horizontal blue and black water pump, with blue cylindrical motor, black inlet head, top vertical outlet tube and small mounting base. No blue floor or surrounding tank. Preserve the original front or front-three-quarter perspective, colors, silhouette and proportions, filling the frame with a very small transparent margin. Rebuild smooth precise edges and remove all old white/pale-gray/blue background and fuzzy white halo. Keep legitimate white/silver surfaces on the object. TRUE alpha background transparency, no painted checkerboard, no floor, no cast shadow, no extra object, no caption, no added labels other than the exact letters requested. Crisp edges suitable on dark navy and white dashboard backgrounds.
```
