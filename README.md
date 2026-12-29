# Apex CMS PHP SDK

Official PHP client for [Apex CMS](https://github.com/lerryleer33/Modern-headless-CMS/blob/main/docs/README.md) (Modern Headless CMS).
Zero dependencies (cURL), PHP 8.0+.

```bash
composer require apex-cms/sdk
```

```php
<?php
require __DIR__ . '/vendor/autoload.php';

$cms = new \ApexCms\Client('https://apexcms.id', 'cms_...'); // key optional for public reads

$posts = $cms->content('posts')->list(['limit' => 10, 'populate' => ['author']]);
$post = $cms->content('posts')->get('hello-world');
$draft = $cms->content('posts')->create(['title' => 'Halo', 'body' => '...']);
$cms->content('posts')->publish($draft['id']);

$cover = $cms->media->transformUrl($post['data']['cover_id'], ['w' => 800]);
$cms->submitForm('kontak', ['nama' => 'Budi', 'pesan' => 'Halo']);
$cms->trackView('/blog/hello-world', ['collectionSlug' => 'posts', 'itemSlug' => 'hello-world']);
```

Full API mirrors the TypeScript SDK: collections, content CRUD + publish,
media list/import/transform, GraphQL, forms, comments, analytics, AI translate.
Errors throw `\ApexCms\ApexError` with `->status`.
