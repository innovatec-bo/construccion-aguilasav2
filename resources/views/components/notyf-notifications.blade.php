<script type="module">
    @if(session('success'))
        notyf.success("{{ session('success') }}");
    @endif

    @if(session('error'))
        notyf.error("{{ session('error') }}");
    @endif

    @if(session('warning'))
        notyf.open({
            type: 'warning',
            message: "{{ session('warning') }}"
        });
    @endif

    @if(session('info'))
        notyf.open({
            type: 'info',
            message: "{{ session('info') }}"
        });
    @endif
    // Livewire events
    document.addEventListener("livewire:init", () => {
        Livewire.on("notify", ({ type, message }) => {
            switch(type) {
                case "success": notyf.success(message); break;
                case "error": notyf.error(message); break;
                case "warning": notyf.open({ type: "warning", message }); break;
                case "info": notyf.open({ type: "info", message }); break;
                default: notyf.open({ message }); break;
            }
        });
    });
</script>