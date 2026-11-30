<section class="scada-camera-shell" id="cameraToggle" aria-label="Cámara del cultivo">
    <div class="scada-camera-header"><h3>Cámara del cultivo</h3><span id="cameraLiveBadge" class="hidden scada-camera-live">LIVE</span></div>
    <div id="cameraFrame" class="camera-frame">
        <video id="cameraStream" aria-label="Cámara HydroBox" autoplay muted playsinline hidden></video>
        <div id="cameraEmptyState" class="camera-empty-state">
            <i class="ri-camera-line" aria-hidden="true"></i>
            <span id="cameraEmptyText">{{ $canViewCamera ? 'Cámara lista para conectar' : 'Cámara no disponible' }}</span>
            @if($canViewCamera)
                <button id="cameraConnect" type="button" class="camera-connect-button">Conectar</button>
            @endif
        </div>
    </div>
    <span id="cameraStatus" class="scada-device-status"><i id="cameraDot"></i><span id="cameraText">Cámara apagada</span></span>
</section>
