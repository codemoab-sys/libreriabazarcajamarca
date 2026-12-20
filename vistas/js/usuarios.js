/*=============================================
MODULO: USUARIOS Y ACCESO
==============================================*/
(function () {
  'use strict';

  var $formUsuario = $('#formUsuario');
  var $formPassword = $('#formPassword');

  if (!$formUsuario.length && !$formPassword.length) return;

  function respuesta(xhr) {
    var r = (xhr && xhr.responseJSON) || {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/usuarios.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  function esc(t) {
    return String(t === null || t === undefined ? '' : t)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  /*---------- MI CUENTA: CAMBIAR CONTRASENA ----------*/

  if ($formPassword.length) {
    // Mostrar/ocultar contraseña
    $formPassword.on('click', '.js-ver-password', function () {
      var $input = $($(this).data('target'));
      var visible = $input.attr('type') === 'text';
      $input.attr('type', visible ? 'password' : 'text');
      $(this).attr('aria-label', visible ? 'Mostrar contraseña' : 'Ocultar contraseña')
        .find('i').toggleClass('fa-eye', visible).toggleClass('fa-eye-slash', !visible);
    });

    // Indicador de fortaleza (orientativo; la validación real es del servidor)
    $('#passwordNueva').on('input', function () {
      var v = $(this).val();
      var puntos = 0;
      if (v.length >= 8) puntos++;
      if (v.length >= 12) puntos++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) puntos++;
      if (/\d/.test(v)) puntos++;
      if (/[^A-Za-z0-9]/.test(v)) puntos++;
      if (!v) puntos = 0;
      var niveles = [
        { t: '', c: '', w: 0 },
        { t: 'Débil', c: 'progress-bar-danger', w: 25 },
        { t: 'Débil', c: 'progress-bar-danger', w: 25 },
        { t: 'Aceptable', c: 'progress-bar-warning', w: 50 },
        { t: 'Buena', c: 'progress-bar-info', w: 75 },
        { t: 'Fuerte', c: 'progress-bar-success', w: 100 }
      ];
      var n = niveles[puntos];
      $('#barraFuerza').removeClass('progress-bar-danger progress-bar-warning progress-bar-info progress-bar-success')
        .addClass(n.c).css('width', n.w + '%');
      $('#textoFuerza').text(n.t ? 'Seguridad: ' + n.t : '');
    });

    // Validación en vivo de coincidencia
    $('#passwordRepetir, #passwordNueva').on('input', function () {
      var repetir = $('#passwordRepetir').val();
      $('#errorPasswordRepetir').text(
        repetir && repetir !== $('#passwordNueva').val() ? 'Las contraseñas no coinciden.' : ''
      );
    });

    $formPassword.on('submit', function (e) {
      e.preventDefault();

      $('#errorPasswordActual').text('');
      $('#errorPasswordNueva').text('');
      $('#errorPasswordRepetir').text('');

      var actual = $('#passwordActual').val();
      var nueva = $('#passwordNueva').val();
      var repetir = $('#passwordRepetir').val();

      if (!actual) {
        $('#errorPasswordActual').text('Ingresa tu contrasena actual.');
        return;
      }
      if (!nueva || nueva.length < 8) {
        $('#errorPasswordNueva').text('La nueva contrasena debe tener al menos 8 caracteres.');
        return;
      }
      if (nueva !== repetir) {
        $('#errorPasswordRepetir').text('Las contrasenas no coinciden.');
        return;
      }

      var $btn = $('#btnCambiarPassword').prop('disabled', true);

      post({ accion: 'cambiarPassword', password_actual: actual, password_nueva: nueva })
        .done(function (r) {
          if (r && r.ok) {
            $formPassword[0].reset();
            $('#passwordNueva').trigger('input');
            alertaExito(r.msg || 'Contrasena actualizada.', 1600);
          } else {
            alertaError((r && r.msg) || 'No se pudo actualizar la contrasena.');
          }
        })
        .fail(function (xhr) {
          var r = respuesta(xhr);
          alertaError(r.msg || 'Error de conexion con el servidor.');
        })
        .always(function () {
          $btn.prop('disabled', false);
        });
    });
  }

  /*---------- ADMINISTRACION DE USUARIOS ----------*/

  if (!$formUsuario.length) return;

  function limpiarErrores() {
    $('#errorUsuarioNombre').text('');
    $('#errorUsuarioUsuario').text('');
    $('#errorUsuarioPassword').text('');
    $('#errorUsuarioPerfil').text('');
    $('#formUsuario').find('.form-group').removeClass('has-error');
  }

  function marcarError(campo, mensaje) {
    var mapa = {
      nombre: '#errorUsuarioNombre',
      usuario: '#errorUsuarioUsuario',
      password: '#errorUsuarioPassword',
      perfil: '#errorUsuarioPerfil'
    };
    var $destino = $(mapa[campo] || '');
    $destino.text(mensaje);
    $destino.closest('.form-group').addClass('has-error');
  }

  function pintarErrores(errores) {
    if (!errores) return;
    Object.keys(errores).forEach(function (campo) {
      marcarError(campo, errores[campo]);
    });
  }

  $('#btnNuevoUsuario').on('click', function () {
    limpiarErrores();
    $formUsuario[0].reset();
    $('#usuarioAccion').val('crear');
    $('#usuarioId').val('');
    $('#usuarioPassword').attr('required', 'required');
    $('#labelPasswordUsuario').text('Contraseña');
    $('#ayudaPasswordUsuario').text('Minimo 8 caracteres.');
    $('#tituloUsuario').text('Nuevo usuario');
    $('#modalUsuario').modal('show');
  });

  $(document).on('click', '.btnEditarUsuario', function () {
    var id = $(this).data('id');
    limpiarErrores();

    post({ accion: 'obtener', id: id })
      .done(function (r) {
        if (!r || !r.ok || !r.usuario) {
          alertaError((r && r.msg) || 'No se pudo cargar el usuario.');
          return;
        }
        var u = r.usuario;
        $formUsuario[0].reset();
        $('#usuarioAccion').val('editar');
        $('#usuarioId').val(u.id);
        $('#usuarioNombre').val(u.nombre);
        $('#usuarioLogin').val(u.usuario);
        $('#usuarioPerfil').val(u.perfil);
        $('#usuarioPassword').val('');
        $('#usuarioPassword').attr('required', 'required');
        $('#labelPasswordUsuario').text('Contraseña');
        $('#ayudaPasswordUsuario').text('Minimo 8 caracteres. Dejalo vacio para mantener la actual.');
        $('#tituloUsuario').text('Editar usuario');
        $('#modalUsuario').modal('show');
      })
      .fail(function (xhr) {
        alertaError(respuesta(xhr).msg || 'Error de conexion.');
      });
  });

  $(document).on('click', '.btnEstadoUsuario', function () {
    var id = $(this).data('id');
    var nombre = $(this).data('nombre');
    var estado = parseInt($(this).data('estado'), 10);
    var nuevo = estado === 1 ? 0 : 1;

    alertaConfirmar(
      nuevo === 1 ? '¿Activar usuario?' : '¿Desactivar usuario?',
      'Se actualizará el estado de "' + nombre + '".',
      function () {
        post({ accion: 'cambiarEstado', id: id, estado: nuevo })
          .done(function (r) {
            if (r && r.ok) {
              alertaExito(r.msg || 'Usuario actualizado.', 1200).then(function () { location.reload(); });
            } else {
              alertaError((r && r.msg) || 'No se pudo actualizar el usuario.');
            }
          })
          .fail(function (xhr) {
            alertaError(respuesta(xhr).msg || 'Error de conexion.');
          });
      }
    );
  });

  $formUsuario.on('submit', function (e) {
    e.preventDefault();
    limpiarErrores();

    var accion = $('#usuarioAccion').val();
    var password = $('#usuarioPassword').val();
    if (accion === 'editar' && password === '') {
      $('#usuarioPassword').removeAttr('required');
    }

    var $btn = $('#btnGuardarUsuario').prop('disabled', true).text('Guardando...');

    post($formUsuario.serialize())
      .done(function (r) {
        if (r && r.ok) {
          $('#modalUsuario').modal('hide');
          alertaExito(r.msg || 'Usuario guardado.', 1200).then(function () { location.reload(); });
        } else {
          pintarErrores((r && r.errores) || {});
          alertaError((r && r.msg) || 'Revisa los campos marcados.');
        }
      })
      .fail(function (xhr) {
        var r = respuesta(xhr);
        pintarErrores(r.errores);
        alertaError(r.msg || 'Error de conexion con el servidor.');
      })
      .always(function () {
        $btn.prop('disabled', false).text('Guardar');
      });
  });

  /*---------- BUSQUEDA Y FILTROS ----------*/

  var temporizador = null;

  function cargarUsuarios() {
    if (!$('#tablaUsuarios').length) return;

    post({
      accion: 'listar',
      busqueda: $('#buscarUsuario').val(),
      perfil: $('#filtroPerfil').val(),
      estado: $('#filtroEstado').val(),
      pagina: 1,
      porPagina: 25
    }).done(function (r) {
      if (!r || !r.ok || !r.datos) return;
      var html = '';
      for (var i = 0; i < r.datos.length; i++) {
        var u = r.datos[i];
        html += '<tr data-id="' + u.id + '">'
          + '<td>' + (i + 1) + '</td>'
          + '<td>' + esc(u.nombre) + '</td>'
          + '<td>' + esc(u.usuario) + '</td>'
          + '<td><span class="label label-info">' + esc(u.perfil) + '</span></td>'
          + '<td>' + (parseInt(u.estado, 10) === 1
            ? '<span class="label label-success">Activo</span>'
            : '<span class="label label-default">Inactivo</span>') + '</td>'
          + '<td><div class="btn-group">'
          + '<button class="btn btn-primary btnEditarUsuario" data-id="' + u.id + '" title="Editar">'
          + '<i class="fa fa-pencil"></i></button>'
          + '<button class="btn btn-warning btnEstadoUsuario" data-id="' + u.id + '" data-estado="' + u.estado
          + '" data-nombre="' + esc(u.nombre) + '" title="Activar / Desactivar">'
          + '<i class="fa fa-power-off"></i></button>'
          + '</div></td></tr>';
      }
      if (!r.datos.length) {
        html = '<tr><td colspan="6" class="text-center text-muted">No se encontraron usuarios.</td></tr>';
      }
      $('#tbodyUsuarios').html(html);
    });
  }

  $('#buscarUsuario').on('input', function () {
    if (temporizador) clearTimeout(temporizador);
    temporizador = setTimeout(cargarUsuarios, 350);
  });
  $('#filtroPerfil, #filtroEstado').on('change', cargarUsuarios);
})();
