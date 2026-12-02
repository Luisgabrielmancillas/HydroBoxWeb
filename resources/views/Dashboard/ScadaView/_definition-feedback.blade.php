@if (session('definition_status'))
    <p role="status" class="mb-4 rounded-xl bg-emerald-100 p-3 text-emerald-900 dark:bg-emerald-900 dark:text-emerald-100">{{ session('definition_status') }}</p>
@endif
@if ($errors->any())
    <ul role="alert" class="mb-4 list-inside list-disc rounded-xl bg-rose-100 p-3 text-rose-900 dark:bg-rose-900 dark:text-rose-100">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
