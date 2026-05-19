-- ============================================================
--  SISTEMA DE GESTIÓN DE BIBLIOTECA
--  Base de datos: biblioteca_db  |  Versión 2
--  30 libros con portadas de OpenLibrary
-- ============================================================

CREATE DATABASE IF NOT EXISTS biblioteca_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE biblioteca_db;

-- ------------------------------------------------------------
-- TABLAS
-- ------------------------------------------------------------
CREATE TABLE usuarios (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(100)  NOT NULL,
    apellido    VARCHAR(100)  NOT NULL,
    email       VARCHAR(150)  NOT NULL UNIQUE,
    password    VARCHAR(255)  NOT NULL,
    rol         ENUM('admin', 'lector') NOT NULL DEFAULT 'lector',
    activo      TINYINT(1)    NOT NULL DEFAULT 1,
    created_at  TIMESTAMP     DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE generos (
    id     INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE
);

CREATE TABLE libros (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    titulo           VARCHAR(255) NOT NULL,
    autor            VARCHAR(150) NOT NULL,
    isbn             VARCHAR(20)  UNIQUE,
    genero_id        INT          NOT NULL,
    anio_publicacion YEAR,
    editorial        VARCHAR(120),
    descripcion      TEXT,
    stock_total      INT          NOT NULL DEFAULT 1,
    stock_disponible INT          NOT NULL DEFAULT 1,
    imagen_portada   VARCHAR(500),   -- URL externa (OpenLibrary) o ruta local subida por admin
    created_at       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_libro_genero
        FOREIGN KEY (genero_id) REFERENCES generos(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE prestamos (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id       INT  NOT NULL,
    libro_id         INT  NOT NULL,
    fecha_solicitud  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    fecha_aprobacion TIMESTAMP    NULL,
    fecha_devolucion DATE         NULL,
    fecha_devuelto   TIMESTAMP    NULL,
    estado           ENUM('pendiente','aprobado','devuelto','vencido') NOT NULL DEFAULT 'pendiente',
    observaciones    TEXT,
    CONSTRAINT fk_prestamo_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_prestamo_libro   FOREIGN KEY (libro_id)   REFERENCES libros(id)   ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE multas (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    prestamo_id  INT          NOT NULL UNIQUE,
    usuario_id   INT          NOT NULL,
    monto        DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    dias_retraso INT          NOT NULL DEFAULT 0,
    pagada       TINYINT(1)   NOT NULL DEFAULT 0,
    fecha_multa  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    fecha_pago   TIMESTAMP    NULL,
    CONSTRAINT fk_multa_prestamo FOREIGN KEY (prestamo_id) REFERENCES prestamos(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_multa_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)  ON UPDATE CASCADE ON DELETE RESTRICT
);

-- ------------------------------------------------------------
-- DATOS INICIALES
-- ------------------------------------------------------------

INSERT INTO generos (nombre) VALUES
    ('Ficción'),           -- id 1
    ('No ficción'),        -- id 2
    ('Ciencia ficción'),   -- id 3
    ('Fantasía'),          -- id 4
    ('Misterio / Thriller'),-- id 5
    ('Historia'),          -- id 6
    ('Biografía'),         -- id 7
    ('Tecnología'),        -- id 8
    ('Autoayuda'),         -- id 9
    ('Literatura clásica');-- id 10

-- Admin por defecto: admin@biblioteca.com / Admin1234
INSERT INTO usuarios (nombre, apellido, email, password, rol) VALUES
    ('Super', 'Admin', 'admin@biblioteca.com',
     '$2y$10$RCHbhU/Juhq6avSttfNsFOZOgqWi0OWGPjhFQ5Fjqht4TEBsc4qjy',
     'admin');

-- ============================================================
-- 30 LIBROS CON PORTADAS
-- Portadas obtenidas de: https://covers.openlibrary.org
-- Formato URL: https://covers.openlibrary.org/b/isbn/ISBN13-L.jpg
-- ============================================================

INSERT INTO libros (titulo, autor, isbn, genero_id, anio_publicacion, editorial, descripcion, stock_total, stock_disponible, imagen_portada) VALUES

-- ── FICCIÓN (6 libros) ──────────────────────────────────────
('Cien años de soledad',
 'Gabriel García Márquez',
 '9780307474728', 1, 1967, 'Sudamericana',
 'La saga de la familia Buendía en el mítico pueblo de Macondo. Obra cumbre del realismo mágico latinoamericano y ganadora del Premio Nobel de Literatura.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9780307474728-L.jpg'),

('El amor en los tiempos del cólera',
 'Gabriel García Márquez',
 '9780307389732', 1, 1985, 'Oveja Negra',
 'Una historia de amor que se extiende más de cincuenta años, ambientada en una ciudad caribeña. Un himno a la perseverancia del amor verdadero.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780307389732-L.jpg'),

('La sombra del viento',
 'Carlos Ruiz Zafón',
 '9788408043645', 1, 2001, 'Planeta',
 'Un joven descubre un misterioso libro en el Cementerio de los Libros Olvidados de la Barcelona de posguerra e intenta encontrar a su autor.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9788408043645-L.jpg'),

('El alquimista',
 'Paulo Coelho',
 '9780062315007', 1, 1988, 'HarperOne',
 'Santiago, un joven pastor andaluz, viaja desde España hasta Egipto siguiendo un sueño recurrente en busca de un tesoro y su leyenda personal.',
 4, 4,
 'https://covers.openlibrary.org/b/isbn/9780062315007-L.jpg'),

('Ficciones',
 'Jorge Luis Borges',
 '9780802130303', 1, 1944, 'Sur',
 'Colección de cuentos que exploran laberintos, espejos, bibliotecas infinitas y realidades alternativas. Obra fundamental de la literatura universal.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780802130303-L.jpg'),

('Rayuela',
 'Julio Cortázar',
 '9788437604572', 1, 1963, 'Sudamericana',
 'La novela más innovadora de Cortázar puede leerse en dos órdenes distintos. Un juego literario entre Horacio Oliveira y su búsqueda existencial en París y Buenos Aires.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9788437604572-L.jpg'),

-- ── CIENCIA FICCIÓN (5 libros) ──────────────────────────────
('1984',
 'George Orwell',
 '9780451524935', 3, 1949, 'Secker & Warburg',
 'En un futuro totalitario, Winston Smith trabaja para el Partido reescribiendo la historia. Una novela profética sobre el control, la vigilancia y la represión.',
 4, 4,
 'https://covers.openlibrary.org/b/isbn/9780451524935-L.jpg'),

('Dune',
 'Frank Herbert',
 '9780441013593', 3, 1965, 'Chilton Books',
 'En el planeta desértico Arrakis, el joven Paul Atreides descubre su destino entre guerras interestelares, religión y la misteriosa especia melange.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780441013593-L.jpg'),

('Fahrenheit 451',
 'Ray Bradbury',
 '9781451673319', 3, 1953, 'Ballantine Books',
 'En un futuro donde los libros están prohibidos y los bomberos los queman, Guy Montag empieza a cuestionar la sociedad en la que vive.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9781451673319-L.jpg'),

('Un mundo feliz',
 'Aldous Huxley',
 '9780060850524', 3, 1932, 'Chatto & Windus',
 'Una distopía donde la sociedad es controlada mediante el condicionamiento genético, las drogas y el placer. Clásico imprescindible del género.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9780060850524-L.jpg'),

('El marciano',
 'Andy Weir',
 '9780804139021', 3, 2011, 'Crown Publishers',
 'Un astronauta queda atrapado solo en Marte y debe usar toda su ingeniosidad científica para sobrevivir y lograr ser rescatado.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780804139021-L.jpg'),

-- ── FANTASÍA (4 libros) ─────────────────────────────────────
('El señor de los anillos: La comunidad del anillo',
 'J.R.R. Tolkien',
 '9780618346257', 4, 1954, 'Allen & Unwin',
 'El hobbit Frodo Bolsón hereda un anillo mágico y debe emprender un peligroso viaje para destruirlo en el Monte del Destino antes de que caiga en manos de Sauron.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9780618346257-L.jpg'),

('Harry Potter y la piedra filosofal',
 'J.K. Rowling',
 '9780439708180', 4, 1997, 'Bloomsbury',
 'Un niño huérfano descubre que es mago y comienza su educación en Hogwarts. El inicio de la saga mágica más vendida de la historia.',
 5, 5,
 'https://covers.openlibrary.org/b/isbn/9780439708180-L.jpg'),

('El nombre del viento',
 'Patrick Rothfuss',
 '9780756404741', 4, 2007, 'DAW Books',
 'Kvothe, el mago más famoso de su era, narra su propia vida desde sus humildes orígenes hasta convertirse en una leyenda viviente.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780756404741-L.jpg'),

('El principito',
 'Antoine de Saint-Exupéry',
 '9780156012195', 4, 1943, 'Reynal & Hitchcock',
 'Un aviador conoce a un pequeño príncipe venido de otro planeta. Un relato poético sobre la amistad, el amor y la pérdida de la inocencia adulta.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780156012195-L.jpg'),

-- ── MISTERIO / THRILLER (3 libros) ──────────────────────────
('El código Da Vinci',
 'Dan Brown',
 '9780307474278', 5, 2003, 'Doubleday',
 'El profesor Robert Langdon investiga un asesinato en el Louvre que lo lleva a descubrir un secreto milenario que podría sacudir los cimientos del cristianismo.',
 4, 4,
 'https://covers.openlibrary.org/b/isbn/9780307474278-L.jpg'),

('Asesinato en el Orient Express',
 'Agatha Christie',
 '9780062693662', 5, 1934, 'Collins Crime Club',
 'Hercule Poirot investiga un asesinato a bordo del famoso tren mientras todos los pasajeros resultan sospechosos. El mejor misterio de Christie.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9780062693662-L.jpg'),

('La chica del tren',
 'Paula Hawkins',
 '9781594634024', 5, 2015, 'Riverhead Books',
 'Rachel observa cada día desde el tren a una pareja aparentemente perfecta. Un día ve algo que no debería y todo cambia en este thriller psicológico.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9781594634024-L.jpg'),

-- ── HISTORIA (4 libros) ─────────────────────────────────────
('Sapiens: De animales a dioses',
 'Yuval Noah Harari',
 '9780062316097', 6, 2011, 'Harvill Secker',
 'Un recorrido fascinante por la historia de la humanidad, desde la prehistoria hasta el presente, explicando cómo el Homo sapiens dominó el planeta.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9780062316097-L.jpg'),

('Homo Deus: Breve historia del mañana',
 'Yuval Noah Harari',
 '9780062464316', 6, 2015, 'Harvill Secker',
 'Harari explora el futuro de la humanidad y se pregunta qué ocurrirá cuando los algoritmos nos conozcan mejor de lo que nos conocemos a nosotros mismos.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780062464316-L.jpg'),

('El mundo de ayer',
 'Stefan Zweig',
 '9780803258600', 6, 1942, 'Bermann-Fischer',
 'Las memorias de Zweig narran el esplendor de la Europa de principios del siglo XX y su destrucción total por las dos guerras mundiales.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780803258600-L.jpg'),

('Guns, Germs, and Steel',
 'Jared Diamond',
 '9780393317558', 6, 1997, 'W. W. Norton',
 'Por qué algunas civilizaciones dominaron a otras. Un análisis geográfico, biológico e histórico de las desigualdades del mundo moderno. Premio Pulitzer.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780393317558-L.jpg'),

-- ── BIOGRAFÍA (3 libros) ────────────────────────────────────
('Steve Jobs',
 'Walter Isaacson',
 '9781451648539', 7, 2011, 'Simon & Schuster',
 'La biografía autorizada del cofundador de Apple, basada en más de cuarenta entrevistas con Jobs y cien personas de su entorno personal y profesional.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9781451648539-L.jpg'),

('El diario de Ana Frank',
 'Ana Frank',
 '9780553296983', 7, 1947, 'Contact Publishing',
 'El diario que Ana Frank escribió mientras se escondía con su familia en Ámsterdam durante la ocupación nazi. Uno de los documentos más conmovedores del siglo XX.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9780553296983-L.jpg'),

('Long Walk to Freedom',
 'Nelson Mandela',
 '9780316548182', 7, 1994, 'Little, Brown',
 'La autobiografía de Nelson Mandela narra su lucha contra el apartheid en Sudáfrica y sus 27 años de prisión en la isla Robben.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780316548182-L.jpg'),

-- ── TECNOLOGÍA (3 libros) ───────────────────────────────────
('Clean Code',
 'Robert C. Martin',
 '9780132350884', 8, 2008, 'Prentice Hall',
 'Una guía para escribir código limpio, legible y mantenible. Principios, patrones y prácticas para cualquier programador profesional. Lectura obligatoria.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9780132350884-L.jpg'),

('The Pragmatic Programmer',
 'David Thomas & Andrew Hunt',
 '9780135957059', 8, 1999, 'Addison-Wesley',
 'Consejos prácticos y filosóficos para convertirse en un programador más efectivo. Desde el diseño de software hasta la gestión de proyectos.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780135957059-L.jpg'),

('Inteligencia artificial: Una guía moderna',
 'Stuart Russell & Peter Norvig',
 '9780136042594', 8, 2009, 'Prentice Hall',
 'El libro de texto de referencia en IA a nivel universitario. Cubre algoritmos de búsqueda, lógica, aprendizaje automático, visión artificial y robótica.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780136042594-L.jpg'),

-- ── AUTOAYUDA (3 libros) ────────────────────────────────────
('Los 7 hábitos de la gente altamente efectiva',
 'Stephen R. Covey',
 '9780743269513', 9, 1989, 'Free Press',
 'Un enfoque basado en principios para resolver problemas personales y profesionales. Más de 40 millones de copias vendidas en todo el mundo.',
 4, 4,
 'https://covers.openlibrary.org/b/isbn/9780743269513-L.jpg'),

('Hábitos atómicos',
 'James Clear',
 '9780735211292', 9, 2018, 'Avery',
 'Cómo pequeños cambios de comportamiento producen resultados extraordinarios. Un sistema probado para construir buenos hábitos y eliminar los malos.',
 4, 4,
 'https://covers.openlibrary.org/b/isbn/9780735211292-L.jpg'),

-- ── LITERATURA CLÁSICA (2 libros) ───────────────────────────
('Don Quijote de la Mancha',
 'Miguel de Cervantes',
 '9780060934347', 10, 1605, 'Francisco de Robles',
 'Alonso Quijano enloquece leyendo libros de caballería y decide convertirse en caballero andante. Considerada la primera novela moderna y la obra cumbre de la lengua española.',
 3, 3,
 'https://covers.openlibrary.org/b/isbn/9780060934347-L.jpg'),

('Crimen y castigo',
 'Fiódor Dostoyevski',
 '9780486415871', 10, 1866, 'The Russian Messenger',
 'Un estudiante ruso comete un asesinato convencido de estar por encima de la moral. Un profundo análisis psicológico de la culpa, la redención y el sufrimiento humano.',
 2, 2,
 'https://covers.openlibrary.org/b/isbn/9780486415871-L.jpg');
