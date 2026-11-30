    </main>
</div>

<div id="overlay" class="fixed inset-0 bg-black/20 backdrop-blur-sm z-30 hidden lg:hidden" onclick="document.getElementById('sidebar').classList.add('-translate-x-full'); this.classList.add('hidden')"></div>

<script>
document.getElementById('sidebarToggle')?.addEventListener('click', function() {
    document.getElementById('overlay').classList.toggle('hidden');
});
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
