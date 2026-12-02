<details>
    <summary class="definition-action definition-danger cursor-pointer"><i class="ri-delete-bin-line" aria-hidden="true"></i> Eliminar</summary>
    <form class="mt-2" method="post" action="{{ route($destroyRoute, $rule['rule_uuid']) }}">
        @csrf @method('DELETE')
        <input type="hidden" name="version" value="{{ $rule['version'] }}">
        <button class="definition-action definition-danger">Confirmar eliminación</button>
    </form>
</details>
