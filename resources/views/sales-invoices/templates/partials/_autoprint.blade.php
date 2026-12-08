@if(request()->boolean('autoprint'))
    <script>
        window.addEventListener('load', function () { window.print(); });
    </script>
@endif
