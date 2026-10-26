          <div class="scada-canvas">
            <svg class="pipes" viewBox="0 0 974 760" preserveAspectRatio="none" aria-hidden="true">
              <defs>
                <filter id="pipeShadow" x="-15%" y="-15%" width="130%" height="130%">
                  <feDropShadow dx="0" dy="1.4" stdDeviation="1.05" flood-color="#18324f" flood-opacity=".25"/>
                </filter>
              </defs>

              <!-- circuito NFT / retorno -->
              <path class="pipe-outline" d="M414 235 H387 C378 235 371 242 371 251 V406 C371 414 377 419 385 419 H566 C575 419 580 425 580 433 V486"/>
              <path class="pipe-water" data-actuator-visual="water_pump" d="M414 235 H387 C378 235 371 242 371 251 V406 C371 414 377 419 385 419 H566 C575 419 580 425 580 433 V486"/>

              <path class="pipe-outline" d="M835 235 H849 C858 235 865 242 865 251 V405 C865 414 859 419 849 419 H659 C650 419 644 425 644 434 V486"/>
              <path class="pipe-water" data-actuator-visual="water_pump" d="M835 235 H849 C858 235 865 242 865 251 V405 C865 414 859 419 849 419 H659 C650 419 644 425 644 434 V486"/>


              <!-- flechas de flujo, integradas sobre la tubería -->
              <path class="flow" d="M355 282 l-6 12 h4 v18 h4 v-18 h4z"/>
              <path class="flow" d="M869 282 l-6 12 h4 v18 h4 v-18 h4z"/>

            </svg>

            <!--
              Cableado de control: todos los puntos se calculan a partir de las
              posiciones reales de cada componente (app.js). No hay caminos con
              coordenadas rígidas que se desajusten al cambiar de resolución.
            -->
            <svg class="control-pipes" viewBox="0 0 1200 760" preserveAspectRatio="none" aria-hidden="true">
              <defs>
                <filter id="controlShadow" x="-15%" y="-15%" width="130%" height="130%">
                  <feDropShadow dx="0" dy="1.4" stdDeviation="1.05" flood-color="#18324f" flood-opacity=".25"/>
                </filter>
              </defs>
              <path class="ctrl-line red" data-wire="fan"/>
              <path class="ctrl-line brown" data-wire="lamp"/>
              <path class="ctrl-line cyan" data-wire="camera"/>
              <path class="ctrl-line slate" data-wire="jetson"/>
              <path class="ctrl-line green" data-wire="fg-in"/>
              <path class="ctrl-line green" data-wire="fg"/>
              <path class="ctrl-line pink" data-wire="fb-in"/>
              <path class="ctrl-line pink" data-wire="fb"/>
              <path class="ctrl-line purple" data-wire="fm-in"/>
              <path class="ctrl-line purple" data-wire="fm"/>
            </svg>

            <img class="asset fan" data-actuator-visual="fan" src="{{ asset('images/scada-modern/fan.svg') }}" alt="Ventilador">
            <img class="asset lamp" data-actuator-visual="{{ $lampKey }}" src="{{ asset('images/scada-modern/lamp.svg') }}" alt="Lámpara de cultivo">
            <img class="asset camera" src="{{ asset('images/scada-modern/camera-real.png') }}" alt="Cámara Logitech">
            <img class="asset jetson" src="{{ asset('images/scada-modern/jetson-nano.png') }}" alt="Jetson · Edge">
            <img class="asset arduino" src="{{ asset('images/scada-modern/arduino-nano-real.png') }}" alt="Arduino · I/O">
            <img class="asset rack" src="{{ asset('images/scada-modern/nft-rack.svg') }}" alt="Estructura NFT">
            <img class="asset reservoir" src="{{ asset('images/scada-modern/reservoir.svg') }}" alt="Tanque de solución">

            <img class="asset tank tank-fg" src="{{ asset('images/scada-modern/tank-fg.svg') }}" alt="FloraGro">
            <img class="asset tank tank-fb" src="{{ asset('images/scada-modern/tank-fb.svg') }}" alt="FloraBloom">
            <img class="asset tank tank-fm" src="{{ asset('images/scada-modern/tank-fm.svg') }}" alt="FloraMicro">
            <img class="asset peri peri-fg" data-actuator-visual="flora_grow_pump" src="{{ asset('images/scada-modern/peristaltic-fg.svg') }}" alt="Bomba dosificadora BD3">
            <img class="asset peri peri-fb" data-actuator-visual="flora_bloom_pump" src="{{ asset('images/scada-modern/peristaltic-fb.svg') }}" alt="Bomba dosificadora BD2">
            <img class="asset peri peri-fm" data-actuator-visual="flora_micro_pump" src="{{ asset('images/scada-modern/peristaltic-fm.svg') }}" alt="Bomba dosificadora BD1">

            <button type="button" class="tag fan-tag" data-scada-target="fanToggle" data-diagram-actuator="fan" data-diagram-label="FAN"><i></i><span>FAN: Sin dato</span></button>
            <button type="button" class="tag lamp-tag" data-scada-target="lampToggle" data-diagram-actuator="{{ $lampKey }}" data-diagram-label="Lámpara"><i></i><span>Lámpara: Sin dato</span></button>
            <button type="button" class="tag camera-tag" data-open-camera><i></i><span data-camera-diagram>Cámara: Off</span></button>
            <button type="button" class="tag pump-tag" data-scada-target="baToggle" data-diagram-actuator="water_pump" data-diagram-label="BA"><i></i><span>BA: Sin dato</span></button>
            <button type="button" class="tag bd3-tag" data-scada-target="bd3Toggle" data-diagram-actuator="flora_grow_pump" data-diagram-label="BD3"><i></i><span>BD3: Sin dato</span></button>
            <button type="button" class="tag bd2-tag" data-scada-target="bd2Toggle" data-diagram-actuator="flora_bloom_pump" data-diagram-label="BD2"><i></i><span>BD2: Sin dato</span></button>
            <button type="button" class="tag bd1-tag" data-scada-target="bd1Toggle" data-diagram-actuator="flora_micro_pump" data-diagram-label="BD1"><i></i><span>BD1: Sin dato</span></button>

            <div class="tag sensor-tag amb" data-scada-sensor="temp_ambiente">Sin datos</div>
            <div class="tag sensor-tag hum" data-scada-sensor="humedad">Sin datos</div>
            <div class="device-pill jetson-pill">Jetson · Edge</div>
            <div class="device-pill arduino-pill">Arduino · I/O</div>

            <div class="sensor-wire wire-temp"></div>
            <div class="sensor-wire wire-ph"></div>
            <div class="sensor-wire wire-orp"></div>
            <div class="sensor-wire wire-level"></div>
            <div class="tag water-tag temp" data-scada-sensor="temp_agua">Sin datos</div>
            <div class="tag water-tag ph" data-scada-sensor="ph">Sin datos</div>
            <div class="tag water-tag orp" data-scada-sensor="orp">Sin datos</div>
            <div class="tag water-tag level" data-scada-sensor="ultrasonico">Sin datos</div>

<div id="lighting" class="scada-lamp-glow hidden" data-actuator-visual="{{ $lampKey }}"></div>
<button type="button" class="scada-hit fan" data-scada-target="fanToggle" aria-label="Ventilador"></button>
<button type="button" class="scada-hit lamp" data-scada-target="lampToggle" aria-label="Lámpara"></button>
<button type="button" class="scada-hit reservoir" data-scada-target="baToggle" aria-label="Bomba de agua"></button>
<button type="button" class="scada-hit peri-fm" data-scada-target="bd1Toggle" aria-label="Dosificar FloraMicro"></button>
<button type="button" class="scada-hit peri-fb" data-scada-target="bd2Toggle" aria-label="Dosificar FloraBloom"></button>
<button type="button" class="scada-hit peri-fg" data-scada-target="bd3Toggle" aria-label="Dosificar FloraGrow"></button>
<button type="button" class="scada-hit camera" data-open-camera aria-label="Ver cámara"></button>
</div>
