<?php
// Footer format required by the assignment:
// © First Last, Program, Semester, ID, Year
$footer_details = [
    "GROUP D",
    "Arthakusie Ramadan Bangura 905005138",
    "Mohaamed L. Shaw 905004655",
    "BSc Information Technology",
    "Semester 5",
    date("Y")
];
?>
</main>

<footer class="site-footer">
    <p>&copy; <?php echo e(implode(", ", $footer_details)); ?></p>
</footer>

</body>
</html>