<aside class="main-sidebar">
  <section class="sidebar">
    <div class="user-panel">
      <div class="pull-left image">
        <img src="<?= versionarRecurso($_SESSION["foto"] ?? "") ?>" class="img-circle" alt="User Image">
      </div>
      <div class="pull-left info">
        <p><?= htmlspecialchars($_SESSION["nombre"]) ?></p>
        <a href="principal"><i class="fa fa-circle text-success"></i> En línea</a>
      </div>
    </div>

    <ul class="sidebar-menu" data-widget="tree">
      <?php
      $perfil = $_SESSION["perfil"] ?? "";
      $esAcceso = function ($roles) use ($perfil) {
        return in_array($perfil, $roles, true);
      };

      $menu = [
        ["label" => "PRINCIPAL"],
        ["url" => "principal", "icon" => "fa-home", "text" => "Inicio", "roles" => ["*"]],

        ["label" => "CATÁLOGO"],
        ["url" => "productos", "icon" => "fa-th", "text" => "Productos", "roles" => ["SuperAdministrador", "Administrador", "Almacen"]],
        ["url" => "importar_productos", "icon" => "fa-upload", "text" => "Importar productos",
         "roles" => ["SuperAdministrador", "Administrador", "Almacen"]],
        ["url" => "categorias", "icon" => "fa-sort", "text" => "Categorías", "roles" => ["SuperAdministrador", "Administrador"]],

        ["label" => "COMERCIAL"],
        ["url" => "clientes", "icon" => "fa-users", "text" => "Clientes", "roles" => ["SuperAdministrador", "Administrador", "Ventas", "Caja"]],
        ["url" => "proveedores", "icon" => "fa-truck", "text" => "Proveedores", "roles" => ["SuperAdministrador", "Administrador", "Almacen"]],

        ["label" => "VENTAS"],
        ["url" => "pos", "icon" => "fa-shopping-cart", "text" => "Punto de venta",
         "roles" => ["SuperAdministrador", "Administrador", "Ventas", "Caja"]],
        ["url" => "historial_ventas", "icon" => "fa-history", "text" => "Historial de ventas",
         "roles" => ["SuperAdministrador", "Administrador", "Ventas", "Caja"]],
        ["url" => "comprobantes", "icon" => "fa-file-text-o", "text" => "Comprobantes",
         "roles" => ["SuperAdministrador", "Administrador", "Caja", "Ventas"]],

        ["label" => "INVENTARIO"],
        ["url" => "compras", "icon" => "fa-shopping-basket", "text" => "Compras", "roles" => ["SuperAdministrador", "Administrador", "Almacen"]],
        ["url" => "inventario", "icon" => "fa-cubes", "text" => "Kardex", "roles" => ["SuperAdministrador", "Administrador", "Almacen"]],

        ["label" => "CAJA"],
        ["url" => "caja", "icon" => "fa-money", "text" => "Caja", "roles" => ["SuperAdministrador", "Administrador", "Caja"]],

        ["label" => "SISTEMA"],
        ["url" => "configuracion", "icon" => "fa-cog", "text" => "Configuración",
         "roles" => ["SuperAdministrador", "Administrador"]],
        ["url" => "metodos_pago", "icon" => "fa-money", "text" => "Métodos de pago",
         "roles" => ["SuperAdministrador"]],
        ["url" => "usuarios", "icon" => "fa-user-secret", "text" => "Usuarios",
         "roles" => ["SuperAdministrador"]],
        ["url" => "auditoria", "icon" => "fa-shield", "text" => "Auditoría",
         "roles" => ["SuperAdministrador"]],
        ["url" => "reportes", "icon" => "fa-bar-chart", "text" => "Reportes",
         "roles" => ["SuperAdministrador", "Administrador", "Almacen", "Caja"]],
      ];

      foreach ($menu as $item):
        if (isset($item["label"]) && !isset($item["url"])):
      ?>
        <li class="header"><?= $item["label"] ?></li>
      <?php
          continue;
        endif;

        if ($item["roles"] !== ["*"] && !$esAcceso($item["roles"])):
          continue;
        endif;

        $hasChildren = isset($item["children"]);
        $target = $item["target"] ?? "";
        $targetAttr = $target ? ' target="' . $target . '"' : "";
      ?>

      <?php if ($hasChildren): ?>
      <li class="treeview">
        <a href="#">
          <i class="fa <?= $item["icon"] ?>"></i> <span><?= $item["text"] ?></span>
          <span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span>
        </a>
        <ul class="treeview-menu">
          <?php foreach ($item["children"] as $child): ?>
          <li><a href="<?= $child["url"] ?>"><i class="fa fa-circle-o"></i> <?= $child["text"] ?></a></li>
          <?php endforeach; ?>
        </ul>
      </li>
      <?php else:
        $badge = $item["badge"] ?? null;
        $badgeHtml = $badge ? '<small class="label pull-right bg-' . $badge[1] . '">' . $badge[0] . '</small>' : "";
      ?>
      <li>
        <a href="<?= $item["url"] ?>"<?= $targetAttr ?>>
          <i class="fa <?= $item["icon"] ?>"></i> <span><?= $item["text"] ?></span>
          <span class="pull-right-container"><?= $badgeHtml ?></span>
        </a>
      </li>
      <?php endif; ?>
      <?php endforeach; ?>
    </ul>
  </section>
</aside>
