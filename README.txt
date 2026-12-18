lilURL 0.2.0

http://github.com/thunderrabbit/lilurl

lilURL is a simple PHP/MySQL app that works basically like tinyurl.com,
allowing you to create shortcuts on your own server.

Copied from original lilURL 0.1.1 http://lilurl.sourceforge.net

Thanks to http://github.com/gbremer for importing into github  http://github.com/gbremer/lilurl

-----------------------------------------------------------------------

Needs PHP 8.3 or later, with its mysqli extension.

To install:
0. $ git clone https://github.com/thunderrabbit/lilurl.git [site_dir_name]
   For me, that is $ git clone https://github.com/thunderrabbit/lilurl.git ~/art.robnugen.com

1. Point the web server at the wwwroot/ directory inside it, not at the
   directory itself.  wwwroot/ holds the only two files visitors need.
   Everything else, the database password included, stays out of their reach.

      (( on DreamHost: the site's Settings tab -> Directories, and set the
         web directory to [site_dir_name]/wwwroot ))

2. Create a MySQL database and user for lilURL.

3. Import the lilurl.sql file:

      (( like so:

         mysql -u [lilurl_user] -p [lilurl_db] < lilurl.sql

      ))

4. in the includes/ directory: $  cp conf.php-sample conf.php; cp mysql.php-sample mysql.php
   Edit the configuration files mysql.php and conf.php to suit your needs.
   conf.php is also where the password for making new lil' URLs is set:
   it explains how.

5. mod_rewrite is set up by wwwroot/.htaccess.  To do without it, delete that
   file and set REWRITE to false in conf.php.
