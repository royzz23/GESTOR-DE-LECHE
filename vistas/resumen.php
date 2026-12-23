<table><thead><tr><th>Lote</th><th>Cajas</th><th>Asignaciones</th></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr>
<?php foreach($row as $v): ?><td><?=htmlspecialchars((string)$v)?></td><?php endforeach ?>
</tr><?php endforeach ?>
</tbody></table>
