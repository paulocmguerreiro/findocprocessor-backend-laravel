<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Catálogo de permissões do sistema.
 *
 * É a fonte única: uma permissão que não exista aqui não existe no sistema, porque
 * são as policies — em código — que verificam slugs concretos. Uma permissão que
 * nenhuma policy verifica não faz nada.
 *
 * As permissões semeadas na base de dados e os cases deste enum têm de coincidir
 * exatamente, nos dois sentidos (ver `tests/Feature/Autorizacao/CatalogoPermissoesTest.php`).
 *
 * Não existe enum equivalente para os papéis: são criados em runtime com nome livre
 * (`POST /roles`), logo o conjunto é aberto e não é um catálogo.
 */
enum Permissao: string
{
    case CategoriasDocumentoVer = 'categorias-documento.ver';
    case CategoriasDocumentoCriar = 'categorias-documento.criar';
    case CategoriasDocumentoAtualizar = 'categorias-documento.actualizar';
    case CategoriasDocumentoEliminar = 'categorias-documento.eliminar';

    case DocumentosVer = 'documentos.ver';
    case DocumentosCriar = 'documentos.criar';
    case DocumentosAtualizar = 'documentos.actualizar';
    case DocumentosEliminar = 'documentos.eliminar';

    case EntidadesVer = 'entidades.ver';
    case EntidadesCriar = 'entidades.criar';
    case EntidadesAtualizar = 'entidades.actualizar';
    case EntidadesEliminar = 'entidades.eliminar';
    case EntidadesAgrupar = 'entidades.agrupar';

    case RolesVer = 'roles.ver';
    case RolesCriar = 'roles.criar';
    case RolesAtualizar = 'roles.actualizar';
    case RolesEliminar = 'roles.eliminar';

    case TiposDocumentoVer = 'tipos-documento.ver';
    case TiposDocumentoCriar = 'tipos-documento.criar';
    case TiposDocumentoAtualizar = 'tipos-documento.actualizar';
    case TiposDocumentoEliminar = 'tipos-documento.eliminar';

    case UtilizadoresVer = 'utilizadores.ver';
    case UtilizadoresCriar = 'utilizadores.criar';
    case UtilizadoresAtualizar = 'utilizadores.actualizar';
    case UtilizadoresEliminar = 'utilizadores.eliminar';
    case UtilizadoresAnonimizar = 'utilizadores.anonimizar';
    case UtilizadoresAtribuirRole = 'utilizadores.atribuir-role';
}
